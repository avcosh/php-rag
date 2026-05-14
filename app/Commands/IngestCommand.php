<?php
declare(strict_types=1);
namespace App\Commands;

// Подключаем базовый класс консольных команд строго по документации CodeIgniter 4
use CodeIgniter\CLI\BaseCommand;
// Подключаем встроенную утилиту фреймворка для красивого вывода в консоль Git Bash
use CodeIgniter\CLI\CLI;

// Подключаем инфраструктуру парсинга
use App\Src\Infrastructure\Client\Extractor\ChainDocumentParser;
use App\Src\Infrastructure\Client\Extractor\Driver\PdfDriver;
use App\Src\Infrastructure\Client\Extractor\Driver\TxtDriver;
use App\Src\Infrastructure\Client\Extractor\Driver\DocxDriver;
use App\Src\Infrastructure\Client\Extractor\Driver\XlsxDriver;

// Подключаем доменные сервисы
use App\Src\Domain\Service\TokenTextSplitter;
use App\Src\Infrastructure\Client\Ai\OpenAiEmbeddingService;
use App\Src\Infrastructure\Client\Storage\QdrantVectorSearchService;
use App\Src\Domain\Service\IngestionPipelineService;

/**
 * Консольная команда (Spark-команда) для фонового импорта документов.
 * Запускается через консоль 
 * php spark rag:ingest
 */
final class IngestCommand extends BaseCommand
{
    /**
     * Группа, в которой команда отображается в общем списке
     */
    public $group = 'RAG';

    /**
     * Точное имя команды для вызова в терминале Git Bash 
     */
    public $name = 'rag:ingest';

    /**
     * Краткое описание функционала команды 
     */
    public $description = 'Запускает массовый сквозной продакшен-пайплайн импорта документов в Qdrant';

    /**
     * Описание синтаксиса использования команды 
     */
    public $usage = 'rag:ingest';

    /**
     * Описание входящих аргументов 
     */
    public $arguments = [];

    /**
     * Описание доступных флагов/опций 
     */
    public $options = [];

    /**
     * Метод выполняет роль входной точки (CLI-контроллера).
     * Считывает окружение, собирает зависимости и запускает продакшен-сервис.
     *
     * @param array $params Входящие аргументы из консоли
     */
    public function run(array $params): void
    {
        // Выводим стартовый заголовок в Git Bash (желтым цветом для scannability)
        CLI::write('=== Запуск массового фонового RAG-пайплайна импорта ===', 'yellow');
        CLI::write('Сканирование директории uploads...', 'white');

        $directory = WRITEPATH . 'uploads/';

        // Считываем конфигурацию из .env  через хелпер фреймворка env()
        $proxyUrl   = (string) env('openai.baseUrl');
        $openAiKey  = (string) env('openai.key');
        $qdrantUrl  = (string) env('qdrant.baseUrl');
        $qdrantKey  = (string) env('qdrant.key');
        $collection = (string) env('qdrant.collection');

        // Валидация настроек окружения
        if (empty($proxyUrl) || empty($openAiKey) || empty($qdrantUrl) || empty($qdrantKey) || empty($collection)) {
            CLI::error('Критическая ошибка конфигурации: Проверьте переменные окружения в файле .env!');
            return;
        }

        // Ручная сборка реестра стратегий парсинга (Manual Dependency Injection)
        $drivers = [
            new PdfDriver(),
            new TxtDriver(),
            new DocxDriver(),
            new XlsxDriver(),
        ];

        // Инициализируем компоненты инфраструктуры
        $parser           = new ChainDocumentParser($drivers);
        $splitter         = new TokenTextSplitter('text-embedding-3-small');
        $embeddingService = new OpenAiEmbeddingService($proxyUrl, $openAiKey);
        $qdrantService    = new QdrantVectorSearchService($qdrantUrl, $qdrantKey, $collection);

        // Инициализируем наш доменный продакшен-сервис бизнес-логики
        $pipeline = new IngestionPipelineService($parser, $splitter, $embeddingService, $qdrantService);

        CLI::write('Обработка файлов запущена, пожалуйста подождите...', 'cyan');

        // Передаем управление сервису бизнес-логики
        $resultData = $pipeline->run($directory);

        CLI::write("\n=== Пайплайн успешно завершен ===", 'green');
        
        // Выводим итоговую статистику в Git Bash
        CLI::write("Успешно обработано файлов: " . $resultData['processed_files'], 'green');
        CLI::write("Всего обновлено точек в Qdrant: " . $resultData['total_chunks'], 'green');

        // Если во время импорта возникли ошибки по отдельным файлам — выводим их списком в терминал
        if (!empty($resultData['errors'])) {
            CLI::write("\nВнимание! Во время работы возникли следующие предупреждения/ошибки:", 'red');
            foreach ($resultData['errors'] as $error) {
                CLI::write("- " . $error, 'light_red');
            }
        }
    }
}
