<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

/**
 * Контракт для извлечения сырого текста из файлов различных форматов.
 * Позволяет скрыть конкретные библиотеки (типа Smalot/PdfParser или PhpSpreadsheet) 
 * за единым абстрактным фасадом.
 */
interface DocumentParserInterface
{
    /**
     * Извлекает текстовое содержимое из файла.
     *
     * @param string $filePath Абсолютный путь к файлу на сервере
     * @return string Извлеченный очищенный текст
     * @throws \RuntimeException Если формат не поддерживается или файл поврежден
     */
    public function parse(string $filePath): string;
}
