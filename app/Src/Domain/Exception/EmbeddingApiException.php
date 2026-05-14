<?php
declare(strict_types=1);

namespace App\Src\Domain\Exception;

/**
 * Исключение, выбрасываемое при сбоях обращения к API генерации эмбеддингов.
 */
class EmbeddingApiException extends \RuntimeException {}
