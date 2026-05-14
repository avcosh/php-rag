<?php
declare(strict_types=1);

namespace App\Src\Infrastructure\Client\Storage;

use App\Src\Domain\Service\VectorSearchInterface;
use App\Src\Domain\Exception\VectorStorageException;
use Throwable;

/**
 * Высокопроизводительный инфраструктурный сервис для работы с Qdrant через прямое REST API.
 * Не требует сторонних библиотек, работает через нативный cURL.
 */
final readonly class QdrantVectorSearchService implements VectorSearchInterface
{
    /**
     * Конструктор принимает параметры подключения к Qdrant.
     */
    public function __construct(
        private string $baseUrl,
        private string $apiKey,
        private string $collectionName
    ) {}

    /**
     * Массовая загрузка векторов в Qdrant через PUT-запрос.
     * 
     * @throws VectorStorageException
     */
    public function upsertPoints(array $points): void
    {
        if (empty($points)) {
            return;
        }

        // Формируем прямой URL к эндпоинту точек конкретной коллекции Qdrant
        $url = rtrim($this->baseUrl, '/') . '/collections/' . $this->collectionName . '/points';

        try {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new VectorStorageException("Не удалось инициализировать cURL сессию для Qdrant.");
            }

            // Настраиваем параметры cURL-запроса
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PUT");
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['points' => $points], JSON_UNESCAPED_UNICODE));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'api-key: ' . $this->apiKey
            ]);

            // Выполняем запрос
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                throw new VectorStorageException(
                    "Qdrant REST API вернул ошибку (Код: {$httpCode}). Ответ сервера: " . ($response ?: 'пусто')
                );
            }

        } catch (Throwable $e) {
            throw new VectorStorageException(
                "Критический сбой при отправке данных в Qdrant: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * Поиск релевантных контекстов по вектору через POST-запрос.
     * 
     * @throws VectorStorageException
     */
    public function searchSimilar(array $vector, int $limit = 3): array
    {
        // Формируем эндпоинт для поиска по точкам коллекции
        $url = rtrim($this->baseUrl, '/') . '/collections/' . $this->collectionName . '/points/search';

        try {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new VectorStorageException("Не удалось инициализировать cURL сессию для поиска в Qdrant.");
            }

            $payload = [
                'vector' => $vector,
                'limit'  => $limit,
                'with_payload' => true // Запрашиваем метаданные обратно, чтобы достать текст чанка
            ];

            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'api-key: ' . $this->apiKey
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                throw new VectorStorageException("Ошибка поиска в Qdrant (Код: {$httpCode}): " . $response);
            }

            $body = json_decode((string)$response, true);
            $chunks = [];

            // Парсим стандартную структуру ответа Qdrant REST API
            if (isset($body['result']) && is_array($body['result'])) {
                foreach ($body['result'] as $match) {
                    $text = $match['payload']['text'] ?? null;
                    if (is_string($text)) {
                        $chunks[] = $text;
                    }
                }
            }

            return $chunks;

        } catch (Throwable $e) {
            throw new VectorStorageException(
                "Критический сбой при выполнении поиска в Qdrant: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }
}
