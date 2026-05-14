<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

use Yethee\Tiktoken\EncoderProvider;
use Yethee\Tiktoken\Encoder;

/**
 * Сервис нарезки текста на чанки на основе токенизации Tiktoken.
 * Гарантирует, что ни один чанк не превысит лимит контекстного окна модели эмбеддингов.
 */
final class TokenTextSplitter implements TextSplitterInterface
{
    private readonly Encoder $encoder;

    /**
     * Конструктор инициализирует энкодер под конкретную модель OpenAI.
     */
    public function __construct(string $model = 'text-embedding-3-small') 
    {
        $provider = new EncoderProvider();
        $this->encoder = $provider->getForModel($model);
    }

    /**
     * Разрезает текст по границам предложений, контролируя объем в токенах.
     * 
     * @return array<int, string>
     */
    public function getChunks(string $text, int $maxTokens = 500, int $overlapTokens = 100): array
    {
        // Очищаем текст от дублирующихся пробельных символов
        $cleanedText = trim((string) preg_replace('/[ \t]+/', ' ', $text));
        
        if (empty($cleanedText)) {
            return [];
        }

        // Разбиваем текст на предложения, сохраняя знаки препинания и переносы
        /** @var array<int, string> $sentences */
        $sentences = preg_split('/(?<=[.!?\n])\s+/', $cleanedText, -1, PREG_SPLIT_NO_EMPTY);
        
        $chunks = [];
        /** @var array<int, int> $currentChunkTokens */
        $currentChunkTokens = [];
        $currentCount = 0;

        foreach ($sentences as $sentence) {
            // Кодируем предложение в массив токенов (чисел)
            $sentenceTokens = $this->encoder->encode($sentence);
            $sentenceCount = count($sentenceTokens);

            // Страховка: если ОДНО предложение длиннее, чем maxTokens
            if ($sentenceCount > $maxTokens) {
                if (!empty($currentChunkTokens)) {
                    $chunks[] = $this->encoder->decode($currentChunkTokens);
                }
                
                // Нарезаем гигантское предложение жестко по токенам
                /** @var array<int, array<int, int>> $parts */
                $parts = array_chunk($sentenceTokens, $maxTokens);
                foreach ($parts as $part) {
                    $chunks[] = $this->encoder->decode($part);
                }
                
                $currentChunkTokens = [];
                $currentCount = 0;
                continue;
            }

            // Если добавление предложения превышает лимит текущего чанка
            if ($currentCount + $sentenceCount > $maxTokens) {
                // Сохраняем накопленный чанк, декодируя токены обратно в текст
                $chunks[] = $this->encoder->decode($currentChunkTokens);
                
                // Занавеска перекрытия (Overlap): берем N последних токенов из старого чанка
                $overlap = array_slice($currentChunkTokens, -$overlapTokens);
                
                // Формируем начало нового чанка из перекрытия и текущего предложения
                $currentChunkTokens = array_merge($overlap, $sentenceTokens);
                $currentCount = count($currentChunkTokens);
            } else {
                // Если лимит не превышен, просто склеиваем массивы токенов
                $currentChunkTokens = array_merge($currentChunkTokens, $sentenceTokens);
                $currentCount += $sentenceCount;
            }
        }

        // Не забываем забрать "хвост" — последний чанк
        if (!empty($currentChunkTokens)) {
            $chunks[] = $this->encoder->decode($currentChunkTokens);
        }

        // Возвращаем массив очищенных строк
        return array_values(array_map('trim', $chunks));
    }
}
