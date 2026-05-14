<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Extractor\Driver;

use App\Src\Infrastructure\Client\Extractor\DriverInterface;
use App\Src\Domain\Exception\DocumentParseException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextRun;
use Throwable;

/**
 * Восстановленный надежный драйвер для документов Word (.docx).
 * Использует рекурсивный обход элементов PhpWord, адаптированный под строгую типизацию.
 */
final readonly class DocxDriver implements DriverInterface
{
    public function getSupportExtension(): string
    {
        return 'docx';
    }

    /**
     * Извлекает текст из DOCX файла, используя рекурсивный обход контейнеров.
     * 
     * @throws DocumentParseException
     */
    public function parse(string $filePath): string
    {
        try {
            // Загружаем документ через фабрику PhpWord
            $phpWord = IOFactory::load($filePath);
            $content = '';

            // Проходим по всем высокоуровневым секциям документа
            foreach ($phpWord->getSections() as $section) {
                $content .= $this->extractTextFromContainer($section);
            }

            // Безопасное Senior-схлопывание пробелов БЕЗ модификатора /u.
            // Защищает строку от полного обнуления, если PhpWord зацепил бинарный мусор.
            $cleaned = (string) preg_replace('/\s+/', ' ', $content);
            
            return trim($cleaned);

        } catch (Throwable $e) {
            throw new DocumentParseException(
                "Критическая ошибка парсинга DOCX файла [{$filePath}]: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * Твой рекурсивный метод извлечения текста, переведенный на строгую типизацию PHP 8.2.
     */
    private function extractTextFromContainer(mixed $container): string
    {
        $text = '';

        // Проверяем наличие метода getElements, избегая фатальных ошибок типов
        if (is_object($container) && method_exists($container, 'getElements')) {
            foreach ($container->getElements() as $element) {
                
                if ($element instanceof Text) {
                    $text .= $element->getText() . ' ';
                } elseif ($element instanceof TextRun) {
                    // TextRun содержит в себе массив элементов форматирования строки
                    foreach ($element->getElements() as $textPart) {
                        if (is_object($textPart) && method_exists($textPart, 'getText')) {
                            $text .= $textPart->getText();
                        }
                    }
                    $text .= "\n";
                } elseif ($element instanceof AbstractContainer) {
                    // Рекурсивно спускаемся в таблицы, ячейки и вложенные блоки
                    $text .= $this->extractTextFromContainer($element);
                }
            }
        }

        return $text;
    }
}
