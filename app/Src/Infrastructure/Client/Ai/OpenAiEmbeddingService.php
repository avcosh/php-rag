<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Ai;

use App\Src\Domain\Service\EmbeddingServiceInterface;
use App\Src\Domain\Exception\EmbeddingApiException;
use GuzzleHttp\Client;
use Throwable;

/**
 * Инфраструктурный сервис для работы с OpenAI Embeddings API через GuzzleHTTP.
 * Полностью адаптирован под работу через сторонние прокси-серверы (например, ProxyAPI).
 */
final readonly class OpenAiEmbeddingService implements EmbeddingServiceInterface
{
    private Client $httpClient;

    /**
     * Конструктор принимает параметры конфигурации.
     * Заголовки и базовый URL настраиваются с учетом требований прокси.
     *
     * @param string $baseUrl Полный или базовый URL шлюза (из .env)
     * @param string $apiKey  API-ключ доступа (из .env)
     * @param string $model   Используемая модель векторизации
     * @param int $timeout    Таймаут ожидания ответа сети
     */
    public function __construct(
        string $baseUrl,
        private string $apiKey,
        private string $model = 'text-embedding-3-small',
        private int $timeout = 30
    ) {
        // Нормализуем URL прокси для корректной работы Guzzle.
        // Если в .env указан полный путь с эндпоинтом, мы отсекаем его до базового шлюза.
        $normalizedBaseUri = $this->prepareBaseUri($baseUrl);

        // Инициализируем изолированный HTTP-клиент Guzzle
        $this->httpClient = new Client([
            'base_uri' => $normalizedBaseUri,
            'timeout'  => $this->timeout,
            'headers'  => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type'  => 'application/json',
            ],
        ]);
    }

    /**
     * Получение эмбеддинга для одной строки текста (например, для вопроса пользователя).
     */
    public function getEmbedding(string $text): array
    {
        $result = $this->getEmbeddingsBatch([$text]);
        
        if (!isset($result[0])) {
            throw new EmbeddingApiException("Не удалось получить вектор для одиночного запроса.");
        }

        return $result[0];
    }

    /**
     * Пакетная генерация векторов для массива чанков (Батчинг).
     * Отправляет все чанки ОДНИМ высокопроизводительным запросом через прокси.
     */
    public function getEmbeddingsBatch(array $texts): array
    {
        if (empty($texts)) {
            return [];
        }

        try {
            // Выполняем POST-запрос. Путь пишется БЕЗ слэша в начале, 
            // чтобы Guzzle правильно объединил его с base_uri прокси.
            $response = $this->httpClient->post('v1/embeddings', [
                'json' => [
                    'model' => $this->model,
                    'input' => array_values($texts), // Сбрасываем индексы для JSON
                ],
            ]);

            if ($response->getStatusCode() !== 200) {
                throw new EmbeddingApiException(
                    "Прокси-шлюз вернул ошибку. Статус: " . $response->getStatusCode()
                );
            }

            $body = json_decode($response->getBody()->getContents(), true);

            if (!isset($body['data']) || !is_array($body['data'])) {
                throw new EmbeddingApiException("Неверная структура ответа от API. Поле 'data' отсутствует.");
            }

            $vectors = [];
            foreach ($body['data'] as $item) {
                $index = $item['index'] ?? null;
                $vector = $item['embedding'] ?? null;

                if ($index === null || !is_array($vector)) {
                    throw new EmbeddingApiException("В ответе API повреждены данные чанка под индексом.");
                }

                $vectors[$index] = $vector;
            }

            ksort($vectors);

            return $vectors;

        } catch (Throwable $e) {
            throw new EmbeddingApiException(
                "Критический сбой при генерации векторов через прокси: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * Вспомогательный метод для защиты от некорректных путей в .env.
     * Приводит URL к виду 'https://api.proxyapi.ru/openai/'
     */
    private function prepareBaseUri(string $url): string
    {
        // Если пользователь случайно скопировал весь путь целиком с 'v1/embeddings'
        if (str_contains($url, '/v1/embeddings')) {
            $url = str_replace('v1/embeddings', '', $url);
        }

        // Гарантируем, что на конце адреса всегда стоит закрывающий слэш, как требует Guzzle
        return rtrim($url, '/') . '/';
    }
}
