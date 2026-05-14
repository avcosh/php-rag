<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

use App\Src\Domain\Exception\EmbeddingApiException;

/**
 * Интерфейс паттерна Strategy для ИИ-компонентов генерации ответов.
 * Часть изолированного доменного слоя (Domain Service).
 */
interface ChatAgentInterface
{
    /**
     * Отправляет сформированный финальный промпт в ИИ-систему и возвращает чистый ответ.
     *
     * @param string $prompt Склеенный текст (вопрос менеджера + контекст из документов Qdrant)
     * @return string Чистый текст ответа ИИ для отправки обратно в чат Битрикс24
     * @throws EmbeddingApiException Если все попытки запроса к API завершились сбоем
     */
    public function generateAnswer(string $prompt): string;
}
