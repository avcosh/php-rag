<?php
declare(strict_types=1);

namespace App\Src\Domain\Exception;

/**
 * Исключение, выбрасываемое при сбоях работы с векторной базой данных Qdrant.
 */
class VectorStorageException extends \RuntimeException {}
