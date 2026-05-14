<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

/**
 * Интерфейс для взаимодействия с векторной базой данных (Qdrant).
 * Изолирует приложение от конкретной реализации и структуры сторонних SDK.
 */
interface VectorSearchInterface
{
    /**
     * Массовая загрузка векторов и метаданных в хранилище (Upsert).
     *
     * @param array<int, array{id: string, vector: array<int, float>, payload: array<string, mixed>}> $points
     *        Массив точек для записи. Каждая точка — это строго определенная структура:
     *        - id: UUIDv4 строка (уникальный идентификатор точки)
     *        - vector: Массив float (эмбеддинг текста)
     *        - payload: Ассоциативный массив с метаданными (текст чанка, имя файла и т.д.)
     * 
     * @return void
     * @throws \RuntimeException Если база данных недоступна или вернула ошибку записи.
     */
    public function upsertPoints(array $points): void;

    /**
     * Поиск наиболее похожих фрагментов текста по вектору запроса.
     * Используется при генерации ответа на вопрос пользователя.
     *
     * @param array<int, float> $vector Вектор вопроса пользователя.
     * @param int $limit Максимальное количество возвращаемых результатов.
     * @return array<int, string> Возвращает плоский массив строк (найденные текстовые контексты).
     * @throws \RuntimeException Если база данных недоступна или произошла ошибка поиска.
     */
    public function searchSimilar(array $vector, int $limit = 3): array;
}
