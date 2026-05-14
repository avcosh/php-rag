<?php
declare(strict_types=1);

namespace App\Src\Domain\Exception;

/**
 * Исключение, выбрасываемое при любых сбоях парсинга документов.
 * Позволяет отделить системные ошибки от бизнес-контекста.
 */
class DocumentParseException extends \RuntimeException {}
