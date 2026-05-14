<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

use App\Src\Infrastructure\Client\Extractor\ChainDocumentParser;
use App\Src\Domain\Service\TokenTextSplitter;
use App\Src\Domain\Service\UuidGenerator;
use App\Src\Domain\Service\EmbeddingServiceInterface;
use App\Src\Domain\Service\VectorSearchInterface;
use App\Src\Domain\Exception\DocumentParseException;
use App\Src\Domain\Exception\EmbeddingApiException;
use App\Src\Domain\Exception\VectorStorageException;
use Throwable;

/**
 * Продакшен-сервис для сквозного импорта документов в векторную базу данных Qdrant.
 * Полностью изолирован от контроллеров и глобальных функций фреймворка.
 */
final readonly class IngestionPipelineService
{
    /**
     * Конструктор принимает все необходимые зависимости через интерфейсы.
     */
    public function __construct(
        private ChainDocumentParser $parser,
        private TokenTextSplitter $splitter,
        private EmbeddingServiceInterface $embeddingService,
        private VectorSearchInterface $qdrantService
    ) {}

    /**
     * Сканирует директорию, обрабатывает файлы и загружает векторы в Qdrant.
     * Возвращает структурированный массив с результатами работы.
     *
     * @param string $directory Физический путь к папке с файлами
     * @return array{processed_files: int, total_chunks: int, errors: array<string>}
     */
    public function run(string $directory): array
    {
        $report = [
            'processed_files' => 0,
            'total_chunks' => 0,
            'errors' => []
        ];

        if (!is_dir($directory)) {
            $report['errors'][] = "Директория не найдена: {$directory}";
            return $report;
        }

        // Сканируем папку, исключая системные точки Linux/Windows
        $files = array_diff(scandir($directory), ['.', '..']);
        if (empty($files)) {
            return $report;
        }

        foreach ($files as $fileName) {
            $filePath = $directory . $fileName;

            if (is_dir($filePath)) {
                continue;
            }

            try {
                // ШАГ 1: Динамический парсинг текста драйверами форматов
                $text = $this->parser->parse($filePath);
                $charCount = mb_strlen($text);
                
                if ($charCount === 0) {
                    $report['errors'][] = "Файл {$fileName} пуст после извлечения текста.";
                    continue;
                }

                // ШАГ 2: Сегментация текста на чанки (размер 500 токенов, overlap 100)
                $chunks = $this->splitter->getChunks($text, 500, 100);
                $fileChunksCount = count($chunks);

                if ($fileChunksCount === 0) {
                    continue;
                }

                // ШАГ 3: Генерация эмбеддингов единым батчем через ProxyAPI за один сетевой запрос
                $vectorsMatrix = $this->embeddingService->getEmbeddingsBatch($chunks);

                // ШАГ 4: Подготовка точек и массовая запись в Qdrant
                $points = [];
                foreach ($chunks as $index => $chunkText) {
                    // Генерируем детерминированный UUID на базе MD5 для защиты от дубликатов
                    $pointId = UuidGenerator::generateFromString($chunkText . $fileName . $index);

                    $points[] = [
                        'id'      => $pointId,
                        'vector'  => $vectorsMatrix[$index],
                        'payload' => [
                            'text' => $chunkText,
                            'file' => $fileName,
                        ]
                    ];
                }

                // Массовый апсерт в Qdrant REST API через нативный cURL
                $this->qdrantService->upsertPoints($points);

                $report['processed_files']++;
                $report['total_chunks'] += $fileChunksCount;

                log_message('info', "Ingestion: Файл {$fileName} успешно импортирован. Чанков: {$fileChunksCount}");

            } catch (DocumentParseException $e) {
                // Ошибка парсинга конкретного файла не ломает весь цикл импорта остальных документов!
                $report['errors'][] = "Ошибка парсинга {$fileName}: " . $e->getMessage();
                log_message('error', "Ingestion [DocumentParseException] {$fileName}: " . $e->getMessage());
            } catch (EmbeddingApiException $e) {
                $report['errors'][] = "Ошибка API векторов на файле {$fileName}: " . $e->getMessage();
                log_message('error', "Ingestion [EmbeddingApiException] {$fileName}: " . $e->getMessage());
            } catch (VectorStorageException $e) {
                // Ошибки БД Qdrant считаются критическими — останавливаем пайплайн, чтобы не тратить лимиты зря
                $report['errors'][] = "Критическая ошибка Qdrant на файле {$fileName}: " . $e->getMessage();
                log_message('critical', "Ingestion [VectorStorageException]: " . $e->getMessage());
                break;
            } catch (Throwable $e) {
                $report['errors'][] = "Системный сбой на файле {$fileName}: " . $e->getMessage();
                log_message('error', "Ingestion [System Error] {$fileName}: " . $e->getMessage());
            }
        }

        return $report;
    }
}
