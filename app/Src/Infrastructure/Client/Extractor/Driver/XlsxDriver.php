<?php

declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor\Driver;

use App\Src\Infrastructure\Client\Extractor\DriverInterface;
use App\Src\Domain\Exception\DocumentParseException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Стратегия извлечения текста из документов Excel (.xlsx).
 * Использует высокопроизводительный метод выгрузки листов в массивы (toArray).
 */
final readonly class XlsxDriver implements DriverInterface
{
    /**
     * Возвращает расширение файла, за которое отвечает этот драйвер.
     */
    public function getSupportExtension(): string
    {
        return 'xlsx';
    }

    /**
     * Извлекает текст из всех листов таблицы Excel.
     * 
     * @throws DocumentParseException Если файл поврежден или заблокирован.
     */
    public function parse(string $filePath): string
    {
        try {
            // Загружаем документ Excel с автоматическим определением ридера
            $spreadsheet = IOFactory::load($filePath);
            $allText = [];

            // Проходим по всем листам документа
            foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
                
                // Высокопроизводительный импорт всего листа в двумерный массив RAM:
                // - null: значение по умолчанию для пустых ячеек
                // - true: вычислять формулы (getCalculatedValue)
                // - true: форматировать значения (даты, валюты как в Excel)
                // - true: возвращать ассоциативный массив с буквами колонок (A, B, C...)
                /** @var array<int, array<string, mixed>> $data */
                $data = $worksheet->toArray(null, true, true, true);
                
                foreach ($data as $row) {
                    // Фильтруем пустые ячейки и null-значения из текущей строки
                    /** @var array<string, string|int|float> $filteredRow */
                    $filteredRow = array_filter(
                        $row, 
                        static fn(mixed $value): bool => $value !== null && trim((string)$value) !== ''
                    );
                    
                    // Если строка содержит данные, склеиваем её ячейки через пробел
                    if (!empty($filteredRow)) {
                        $allText[] = implode(' ', array_map('trim', $filteredRow));
                    }
                }
            }

            // Объединяем строки через перенос строки
            $combinedText = implode("\n", $allText);

            // Финальное схлопывание множественных пробелов для экономии токенов OpenAI
            $cleaned = (string) preg_replace('/\s+/u', ' ', $combinedText);
            return trim($cleaned);

        } catch (Throwable $e) {
            // Транслируем ошибку библиотеки в доменное исключение
            throw new DocumentParseException(
                "Критическая ошибка парсинга XLSX файла [{$filePath}]: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }
}
