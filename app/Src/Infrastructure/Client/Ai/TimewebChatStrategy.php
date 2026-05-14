<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Ai;


use App\Src\Domain\Service\ChatAgentInterface;
use App\Src\Domain\Exception\EmbeddingApiException;
use Throwable;

/**
 * Инфраструктурный сервис для отправки промптов в ИИ-агент Timeweb Cloud через нативный cURL.
 * Реализует паттерн Стратегия (ChatAgentInterface) и паттерн Повторения (Retry) для отказоустойчивости.
 */
final readonly class TimewebChatStrategy implements ChatAgentInterface
{
    /**
     * Конструктор принимает авторизационные данные ИИ-агента.
     * Параметры передаются оркестратором при чтении файла .env.
     *
     * @param string $agentId Уникальный ID агента (из переменной timeweb.agentId)
     * @param string $token   Секретный JWT-токен доступа (из переменной timeweb.token)
     */
    public function __construct(
        private string $agentId,
        private string $token
    ) {}

    /**
     * Выполняет отправку промпта в ИИ-агент Timeweb Cloud с контролем повторных попыток.
     *
     * @param string $prompt Сформированный финальный текст (вопрос + подсказки из Qdrant)
     * @return string Чистый текст ответа от ИИ-модели для отправки менеджеру
     * @throws EmbeddingApiException Если после 5 попыток ответ не был получен
     */
    public function generateAnswer(string $prompt): string
    {
        
        $url = "https://api.timeweb.cloud/api/v1/cloud-ai/agents/" . urlencode($this->agentId) . "/call";

        $maxAttempts = 5;

        // Паттерн Retry: крутим цикл от 1 до 5 попыток в случае сбоев сети
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $ch = curl_init();
                if ($ch === false) {
                    throw new EmbeddingApiException("Не удалось инициализировать cURL-сессию для Timeweb Cloud.");
                }

                // Настраиваем параметры cURL-запроса строго по спецификации Timeweb
                curl_setopt_array($ch, [
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => [
                        "Authorization: Bearer " . $this->token,
                        "Content-Type: application/json"
                    ],
                    CURLOPT_POSTFIELDS => json_encode([
                        'message' => $prompt
                    ], JSON_UNESCAPED_UNICODE),
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 30
                ]);

                // Выполняем сетевой запрос
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlError = curl_error($ch);
                curl_close($ch);

                // Логируем операцию
                log_message('debug', 'REQUEST: POST /call | agentId: ' . $this->agentId . ' | message length: ' . strlen($prompt));

                // 1. Проверяем наличие сетевой ошибки cURL
                if ($curlError !== '') {
                    log_message('debug', 'ERROR: cURL error — ' . $curlError);
                    usleep(500000); // Пауза 0.5 секунды
                    continue;       // Идем на следующую попытку
                }

                // 2. Проверяем HTTP-статус
                if ($httpCode !== 200) {
                    log_message('debug', 'ERROR: HTTP ' . $httpCode . ' — server returns error');
                    usleep(500000);
                    continue;
                }

                // 3. Проверяем на пустой ответ
                if (empty($response)) {
                    log_message('debug', 'ERROR: API returns empty answer');
                    usleep(500000);
                    continue;
                }

                // 4. Декодируем полученную JSON-строку
                $result = json_decode((string)$response, true);

                // 5. Проверяем синтаксис JSON на корректность
                if (json_last_error() !== JSON_ERROR_NONE) {
                    log_message('debug', 'ERROR: incorrect JSON-answer — ' . json_last_error_msg());
                    usleep(500000);
                    continue;
                }

                // 6. Проверяем структуру ответа (поле 'message')
                if (!is_array($result) || !isset($result['message'])) {
                    log_message('debug', 'ERROR: responce API does not field "message" — ' . json_encode($result));
                    usleep(500000);
                    continue;
                }

                // 7. Проверяем, что внутри ключа 'message' лежит непустая строка
                if (!is_string($result['message']) || trim($result['message']) === '') {
                    log_message('debug', 'ERROR: Answer agent empty (message = "")');
                    usleep(500000);
                    continue;
                }

                // ✅ УСПЕХ: Все проверки пройдены, логируем победу и возвращаем чистую строку ответа
                log_message('debug', 'SUCCESS: answer AI — length: ' . strlen($result['message']) . ' symbols');
                return trim($result['message']);

            } catch (Throwable $e) {
                log_message('debug', "ATTEMPT " . $attempt . " CRITICAL EXCEPTION: " . $e->getMessage());
                usleep(500000);
                continue;
            }
        }

        // Если цикл полностью завершился, но метод не вышел через return — значит все 5 попыток сгорели
        log_message('debug', 'FATAL: no answer for 3 attempts');
        throw new EmbeddingApiException("Извините, сервис генерации ответов временно недоступен. Пожалуйста, повторите запрос позже.");
    }
}
