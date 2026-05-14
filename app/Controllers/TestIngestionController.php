<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Src\Infrastructure\Client\Extractor\ChainDocumentParser;
use App\Src\Infrastructure\Client\Extractor\Driver\PdfDriver;
use App\Src\Infrastructure\Client\Extractor\Driver\TxtDriver;
use App\Src\Infrastructure\Client\Extractor\Driver\DocxDriver;
use App\Src\Infrastructure\Client\Extractor\Driver\XlsxDriver;
use App\Src\Domain\Service\TokenTextSplitter;
use App\Src\Domain\Service\UuidGenerator;
use App\Src\Infrastructure\Client\Ai\OpenAiEmbeddingService;
use App\Src\Infrastructure\Client\Storage\QdrantVectorSearchService;
use App\Src\Domain\Exception\DocumentParseException;
use App\Src\Domain\Exception\EmbeddingApiException;
use App\Src\Domain\Exception\VectorStorageException;

/**
 * Комплексный контроллер для массового импорта разноформатных документов в Qdrant.
 */
final class TestIngestionController extends BaseController
{
    /**
     * Сканирует папку uploads, парсит все поддерживаемые типы файлов, 
     * векторизует чанки и загружает их в векторную базу данных.
     * 
     * Маршрут: http://localhost/testingestioncontroller/index
     */
    public function index(): string
    {
        $directory = WRITEPATH . 'uploads/';

        if (!is_dir($directory)) {
            return "<h3>Критическая ошибка: Директория не найдена по пути: <br><small>{$directory}</small></h3>";
        }

        // Считываем конфигурацию из .env
        $proxyUrl   = env('openai.baseUrl');
        $openAiKey  = env('openai.key');
        $qdrantUrl  = env('qdrant.baseUrl');
        $qdrantKey  = env('qdrant.key');
        $collection = env('qdrant.collection');

        if (empty($proxyUrl) || empty($openAiKey) || empty($qdrantUrl) || empty($qdrantKey) || empty($collection)) {
            return "<h3>Ошибка конфигурации: Проверьте переменные окружения в файле .env</h3>";
        }

        // Ручная сборка реестра стратегий парсинга (Dependency Injection вручную)
        $drivers = [
            new PdfDriver(),
            new TxtDriver(),
            new DocxDriver(),
            new XlsxDriver(),
           
        ];
        
        $parser           = new ChainDocumentParser($drivers);
        $splitter         = new TokenTextSplitter('text-embedding-3-small');
        $embeddingService = new OpenAiEmbeddingService(baseUrl: $proxyUrl, apiKey: $openAiKey);
        $qdrantService    = new QdrantVectorSearchService(baseUrl: $qdrantUrl, apiKey: $qdrantKey, collectionName: $collection);

        // Получаем список всех файлов в папке, исключая системные точки Линкукса/Виндовса (. и ..)
        /** @var array<int, string> $files */
        $files = array_diff(scandir($directory), ['.', '..']);

        if (empty($files)) {
            return "<h3>Папка <tt>writable/uploads/</tt> пуста. Загрузите туда файлы (.doc, .docx, .txt, .xlsx, .pdf) для теста!</h3>";
        }

        echo "<h2>--- Запуск массового сквозного RAG-пайплайна ---</h2>";
        echo "Найдено файлов для обработки: <b>" . count($files) . "</b><br><hr><br>";

        $processedFilesCount = 0;
        $totalChunksCount = 0;

        foreach ($files as $fileName) {
            $filePath = $directory . $fileName;

            // Пропускаем папки, если они случайно оказались внутри uploads
            if (is_dir($filePath)) {
                continue;
            }

            echo "<div style='background: #f9f9f9; border-left: 5px solid #4a90e2; padding: 10px; margin-bottom: 20px;'>";
            echo "Файл: <b>{$fileName}</b>... <br>";

            try {
                // --- ЭТАП 1: ДИНАМИЧЕСКИЙ ПАРСИНГ ---
                $text = $parser->parse($filePath);
                $charCount = mb_strlen($text);
                
                if ($charCount === 0) {
                    echo "<span style='color:orange;'>Предупреждение: Файл пуст после извлечения текста. Пропуск.</span><br></div>";
                    continue;
                }
                echo "1. Извлечен текст. Всего символов: {$charCount}<br>";

                // --- ЭТАП 2: СЕГМЕНТАЦИЯ НА ЧАНКИ ---
                $chunks = $splitter->getChunks($text, 500, 100);
                $fileChunksCount = count($chunks);
                echo "2. Текст успешно сегментирован на чанки. Получено: <b>{$fileChunksCount}</b> чанков.<br>";

                if ($fileChunksCount === 0) {
                    echo "</div>";
                    continue;
                }

                // --- ЭТАП 3: ВЕКТОРИЗАЦИЯ (БАТЧИНГ) ---
                echo "3. Генерация эмбеддингов батчем через ProxyAPI... ";
                $batchStart = microtime(true);
                
                // Шлем все чанки текущего файла одним запросом
                $vectorsMatrix = $embeddingService->getEmbeddingsBatch($chunks);
                
                $batchTime = round(microtime(true) - $batchStart, 3);
                echo "Готово за {$batchTime} сек.<br>";

                // --- ЭТАП 4: ПОДГОТОВКА ТОЧЕК И ЗАПИСЬ В QDRANT ---
                echo "4. Экспорт векторов в Qdrant REST API... ";
                $qdrantStart = microtime(true);
                
                $points = [];
                foreach ($chunks as $index => $chunkText) {
                    // Генерируем уникальный детерминированный UUIDv4 на основе имени файла, индекса и контента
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

                // Массовый апсерт в Qdrant
                $qdrantService->upsertPoints($points);
                
                $qdrantTime = round(microtime(true) - $qdrantStart, 3);
                echo "Успешно записано точек: <b>{$fileChunksCount}</b> за {$qdrantTime} сек.<br>";
                echo "<span style='color:green;'>✔ Файл успешно обработан и интегрирован в базу знаний.</span><br>";

                $processedFilesCount++;
                $totalChunksCount += $fileChunksCount;

            } catch (DocumentParseException $e) {
                // Ошибка парсинга конкретного файла не должна ронять весь цикл импорта остальных документов!
                echo "<span style='color:red;'>[Ошибка парсинга] Файл пропущен: " . htmlspecialchars($e->getMessage()) . "</span><br>";
            } catch (EmbeddingApiException $e) {
                echo "<span style='color:orange;'>[Ошибка ИИ-шлюза ProxyAPI] Файл пропущен: " . htmlspecialchars($e->getMessage()) . "</span><br>";
            } catch (VectorStorageException $e) {
                echo "<span style='color:purple;'>[Ошибка базы Qdrant] Операция прервана: " . htmlspecialchars($e->getMessage()) . "</span><br>";
            } catch (\Throwable $e) {
                echo "<span style='color:darkred;'>[Критический системный сбой] Файл пропущен: " . htmlspecialchars($e->getMessage()) . "</span><br>";
            }

            echo "</div>";
        }

        return "<br><b style='color:green; font-size:1.2em;'>Пайплайн завершен! Успешно обработано файлов: {$processedFilesCount}. Всего обновлено точек в Qdrant: {$totalChunksCount}.</b>";
    }
}
