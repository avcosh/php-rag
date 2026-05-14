<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

/**
 * Контракт для сервисов сегментации (нарезки) текста на смысловые фрагменты (чанки).
 */
interface TextSplitterInterface
{
    /**
     * Разбивает длинный текст на массив более мелких чанков с учетом лимита токенов.
     *
     * @param string $text Исходный очищенный текст документа.
     * @param int $maxTokens Максимально допустимый размер одного чанка в токенах.
     * @param int $overlapTokens Количество токенов перекрытия между соседними чанками.
     * @return array<int, string> Массив текстовых чанков, готовых к векторизации.
     */
    public function getChunks(string $text, int $maxTokens = 500, int $overlapTokens = 100): array;
}
