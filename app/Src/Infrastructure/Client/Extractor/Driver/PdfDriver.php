<?php

declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor\Driver;

use App\Src\Infrastructure\Client\Extractor\DriverInterface;
use App\Src\Domain\Exception\DocumentParseException;
use Smalot\PdfParser\Parser;

/**
 * Стратегия извлечения текста из документов формата PDF.
 * Использует внешнюю библиотеку Smalot PDF Parser.
 */
final readonly class PdfDriver implements DriverInterface
{
    /**
     * Возвращает расширение файла, за которое отвечает этот драйвер.
     */
    public function getSupportExtension(): string
    {
        return 'pdf';
    }

    /**
     * Извлекает текст из PDF-файла и очищает его от системного мусора.
     * 
     * @param string $filePath Абсолютный путь к файлу
     * @return string Нормализованный текст документа
     * @throws DocumentParseException Если парсинг невозможен
     */
    public function parse(string $filePath): string
    {
        try {
            // Создаем экземпляр парсера из библиотеки Smalot
            $parser = new Parser();
            
            // Загружаем и анализируем файл
            $pdf = $parser->parseFile($filePath);
            
            // Извлекаем сырой текст со всех страниц документа
            $rawText = $pdf->getText();

            // Базовая нормализация текста для качественного эмбеддинга
            return $this->sanitizeText($rawText);

        } catch (\Throwable $e) {
            // Оборачиваем любую ошибку библиотеки в наше доменное исключение
            throw new DocumentParseException(
                "Не удалось распарсить PDF файл [{$filePath}]: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * Внутренний метод очистки текста от лишних пробельных символов.
     */
    private function sanitizeText(string $text): string
    {
        if (empty($text)) {
            return '';
        }

        // Заменяем множественные пробелы, табы и переносы на одинарные пробелы
        $cleaned = (string) preg_replace('/\s+/u', ' ', $text);
        
        // Удаляем пробелы по краям строки
        return trim($cleaned);
    }
}
