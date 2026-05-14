<?php
declare(strict_types=1);

namespace App\Src\Application\Dto;

use InvalidArgumentException;

/**
 * Иммутабельный DTO для входящего запроса чат-бота Битрикс24.
 * Строгая типизация PHP 8.2, ручной разбор без магии, PSR-4.
 */
final class BitrixWebhookDto
{
    private string $messageId;
    private string $chatId;
    private string $message;
    private int $authorId;
    private int $myBotId;
    private string $applicationToken;

    /**
     * Закрытый конструктор — защищает объект от создания с невалидными данными снаружи.
     */
    private function __construct(
        string $messageId,
        string $chatId,
        string $message,
        int $authorId,
        int $myBotId,
        string $applicationToken
    ) {
        $this->messageId = $messageId;
        $this->chatId = $chatId;
        $this->message = $message;
        $this->authorId = $authorId;
        $this->myBotId = $myBotId;
        $this->applicationToken = $applicationToken;
    }

    /**
     * Статическая фабрика для сборки и валидации DTO из сырого массива данных Битрикс24.
     *
     * @param array $rawPost Глобальный массив $_POST или его эквивалент из фреймворка
     * @return self
     * @throws InvalidArgumentException Если структура нарушена или обязательные поля пусты
     */
    public static function fromPost(array $rawPost): self
    {
        // 1. Извлекаем токен авторизации вебхука из блока auth
        $token = $rawPost['auth']['application_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new InvalidArgumentException("Валидация провалена: отсутствует или пуст auth.application_token.");
        }

        // 2. Безопасно извлекаем массив PARAMS из структуры данных Битрикс24
        $params = $rawPost['data']['PARAMS'] ?? [];
        if (!is_array($params)) {
            throw new InvalidArgumentException("Валидация провалена: структура data.PARAMS повреждена.");
        }

        // 3. Извлекаем переменные в строгом соответствии с твоей логикой
        $mid      = $params['MESSAGE_ID'] ?? null;
        $chatId   = $params['TO_CHAT_ID'] ?? '';
        $message  = trim((string)($params['MESSAGE'] ?? ''));
        $authorId = (int)($params['AUTHOR_ID'] ?? 0);
        $myBotId  = (int)($params['TO_USER_ID'] ?? 0);

        // 4. Жесткая валидация: если нет ID сообщения или текст вопроса пустой — останавливаемся
        if ($mid === null || $mid === '' || $message === '') {
            throw new InvalidArgumentException("Валидация провалена: MESSAGE_ID пуст или отсутствует текст сообщения.");
        }

        // Возвращаем собранный иммутабельный объект
        return new self(
            (string)$mid,
            (string)$chatId,
            $message,
            $authorId,
            $myBotId,
            $token
        );
    }

    // Чистые геттеры со строгими типами
    public function getMessageId(): string { return $this->messageId; }
    public function getChatId(): string { return $this->chatId; }
    public function getMessage(): string { return $this->message; }
    public function getAuthorId(): int { return $this->authorId; }
    public function getMyBotId(): int { return $this->myBotId; }
    public function getApplicationToken(): string { return $this->applicationToken; }
}
