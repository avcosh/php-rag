<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor;

use App\Src\Domain\Service\DocumentParserInterface;
use App\Src\Domain\Exception\DocumentParseException;

/**
 * Инфраструктурный сервис автоматического извлечения текста.
 * Реализует паттерны Реестр (Registry) и Стратегия (Strategy).
 */
final class ChainDocumentParser implements DocumentParserInterface
{
    /**
     * Карта зарегистрированных драйверов, где ключ — расширение файла.
     * 
     * @var array<string, DriverInterface>
     */
    private array $drivers = [];

    /**
     * Конструктор принимает массив стратегий (драйверов) для парсинга.
     *
     * @param array<int, DriverInterface> $drivers List of file parsers
     */
    public function __construct(array $drivers)
    {
        foreach ($drivers as $driver) {
            // Регистрируем драйвер, приводя расширение к нижнему регистру
            $extension = strtolower($driver->getSupportExtension());
            $this->drivers[$extension] = $driver;
        }
    }

    /**
     * Главный метод оркестрации парсинга.
     * 
     * @throws DocumentParseException
     */
    public function parse(string $filePath): string
    {
        if (!file_exists($filePath)) {
            throw new DocumentParseException("Критическая ошибка: файл не найден по пути: {$filePath}");
        }

        if (!is_readable($filePath)) {
            throw new DocumentParseException("Ошибка доступа: файл запрещен для чтения: {$filePath}");
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        // Проверяем, есть ли в нашем реестре драйвер для такого расширения
        if (!isset($this->drivers[$extension])) {
            throw new DocumentParseException("Формат файла '.{$extension}' в данный момент не поддерживается системой.");
        }

        try {
            // Делегируем работу выбранной стратегии
            return $this->drivers[$extension]->parse($filePath);
        } catch (\Throwable $e) {
            // Техническое исключение библиотеки оборачиваем в наше доменное исключение
            throw new DocumentParseException(
                "Сбой парсера на файле [{$extension}]: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }
}
