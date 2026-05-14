<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor;

/**
 * Контракт для конкретных парсеров отдельных расширений файлов.
 */
interface DriverInterface
{
    /**
     * Извлекает текст из конкретного формата файла.
     *
     * @param string $filePath Абсолютный путь к файлу
     * @return string Очищенный извлеченный текст
     * @throws \App\Src\Domain\Exception\DocumentParseException Если файл поврежден или защищен.
     */
    public function parse(string $filePath): string;

    /**
     * Возвращает расширение файла, которое поддерживает данный драйвер (например, 'pdf', 'txt').
     */
    public function getSupportExtension(): string;
}
