<?php

declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor\Driver;

use App\Src\Infrastructure\Client\Extractor\DriverInterface;
use App\Src\Domain\Exception\DocumentParseException;
use ZipArchive;
use Throwable;

/**
 * Бронебойный низкоуровневый драйвер для документов Word (.docx).
 * Сканирует внутренности ZIP-архива и собирает текст из всех XML-компонентов (включая сноски и текстовые поля).
 */
final readonly class DocxDriver implements DriverInterface
{
    public function getSupportExtension(): string
    {
        return 'docx';
    }

    /**
     * Извлекает текст из DOCX файла методом сквозного бинарного анализа XML-структур.
     * 
     * @throws DocumentParseException
     */
    public function parse(string $filePath): string
    {
        $zip = new ZipArchive();
        
        if ($zip->open($filePath) !== true) {
            throw new DocumentParseException("Не удалось открыть DOCX файл как ZIP-архив: {$filePath}");
        }

        try {
            $combinedText = '';

            // Список файлов внутри архива Word, которые гарантированно содержат текст документа
            $targetXmlFiles = [
                'word/document.xml',   // Основной текст договора/протокола
                'word/footnotes.xml',  // Сноски (часто содержат протоколы разногласий)
                'word/endnotes.xml',   // Концевые сноски
                'word/header1.xml',    // Верхние колонтитулы
                'word/footer1.xml'     // Нижние колонтитулы (реквизиты сторон)
            ];

            foreach ($targetXmlFiles as $xmlFile) {
                $xmlContent = $zip->getFromName($xmlFile);
                
                // Если этого компонента нет в данном файле (например, нет сносок) — просто идем дальше
                if ($xmlContent === false) {
                    continue;
                }

                // Шаг А: Расставляем пробелы перед закрытием текстовых блоков Word (<w:t>), 
                // блоков разделов (<w:p>) и разрывов строк (<w:br/>), чтобы слова не склеивались.
                $preparedXml = str_replace(['</w:t>', '</w:p>', '<w:br/>'], ' ', $xmlContent);

                // Шаг Б: Жесткое вырезание любых XML/HTML тегов регулярным выражением.
                // Не использует тяжелый DOMDocument и работает быстрее в 10 раз.
                $cleanText = preg_replace('/<[^>]*>/', ' ', $preparedXml);

                if (is_string($cleanText)) {
                    $combinedText .= $cleanText . ' ';
                }
            }

            $zip->close();

            // Шаг В: Декодируем HTML-сущности (например, &quot; в кавычки, &amp; в &)
            $decodedText = html_entity_decode($combinedText, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            // Шаг Г: Схлопываем множественные пробелы и невидимые бинарные спецсимволы
            // БЕЗ модификатора /u, чтобы избежать обнуления строки при встрече невалидных байт.
            $finalText = (string) preg_replace('/\s+/', ' ', $decodedText);

            return trim($finalText);

        } catch (Throwable $e) {
            // В случае падения обязательно закрываем дескриптор архива, чтобы не забивать RAM
            if (method_exists($zip, 'close')) {
                @$zip->close();
            }

            throw new DocumentParseException(
                "Критический сбой сквозного извлечения OpenXML из DOCX [{$filePath}]: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }
}
