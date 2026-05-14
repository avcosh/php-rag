<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

/**
 * Интерфейс для взаимодействия с сервисами генерации векторных представлений (Embeddings).
 * Изолирует бизнес-логику от конкретного API (OpenAI, Anthropic, Cohere).
 */
interface EmbeddingServiceInterface
{
    /**
     * Генерирует вектор для одной строки текста.
     * Используется в основном при поиске, когда пользователь задает один вопрос.
     *
     * @param string $text Очищенный текст чанка или вопроса пользователя.
     * @return array<int, float> Массив чисел с плавающей точкой (вектор фиксированной размерности).
     * @throws \RuntimeException Если API недоступно или вернуло ошибку.
     */
    public function getEmbedding(string $text): array;

    /**
     * Пакетная генерация векторов для массива текстовых чанков (Батчинг).
     * Оптимизирует скорость импорта документов, сокращая количество HTTP-запросов.
     *
     * @param array<int, string> $texts Массив строк (текстовые чанки одного или нескольких файлов).
     * @return array<int, array<int, float>> Массив векторов, где порядок строго соответствует порядку входящих строк.
     * @throws \RuntimeException Если API недоступно, превышены лимиты (Rate Limits) или размер батча.
     */
    public function getEmbeddingsBatch(array $texts): array;
}
