<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor\Driver;

use App\Src\Infrastructure\Client\Extractor\DriverInterface;
use App\Src\Domain\Exception\DocumentParseException;

/**
 * Стратегия извлечения текста из простых текстовых файлов (.txt).
 */
final readonly class TxtDriver implements DriverInterface
{
    public function getSupportExtension(): string
    {
        return 'txt';
    }

    public function parse(string $filePath): string
    {
        // Считываем контент файла целиком
        $content = file_get_contents($filePath);

        if ($content === false) {
            throw new DocumentParseException("Не удалось прочитать TXT файл: {$filePath}");
        }

        // Автоматически определяем кодировку (Windows-1251 часто встречается в РФ)
        $encoding = mb_detect_encoding($content, ['UTF-8', 'Windows-1251', 'KOI8-R'], true);

        // Если кодировка не UTF-8, принудительно конвертируем, чтобы OpenAI не получил битые символы
        if ($encoding !== 'UTF-8' && $encoding !== false) {
            $content = mb_convert_encoding($content, 'UTF-8', $encoding);
        }

        // Нормализуем пробелы и переносы
        $cleaned = (string) preg_replace('/\s+/u', ' ', $content);
        return trim($cleaned);
    }
}
