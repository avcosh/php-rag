<?php
declare(strict_types=1);

namespace App\Controllers;

// Подключаем наш иммутабельный фабричный DTO запроса
use App\Src\Application\Dto\BitrixWebhookDto;
// Подключаем инфраструктурный сервис векторов OpenAI
use App\Src\Infrastructure\Client\Ai\OpenAiEmbeddingService;
// Подключаем инфраструктурный сервис векторного хранилища Qdrant
use App\Src\Infrastructure\Client\Storage\QdrantVectorSearchService;
// Подключаем нашу инфраструктурную стратегию генерации ответов Timeweb
use App\Src\Infrastructure\Client\Ai\TimewebChatStrategy;
// Подключаем доменный сервис-оркестратор бизнес-логики
use App\Src\Domain\Service\RagBotOrchestrator;
// Подключаем корневой класс Throwable для безопасного перехвата любых ошибок
use Throwable;
// Подключаем класс Битрикс24
use App\Crest\Crest;

/**
 * Тонкий контроллер CodeIgniter 4 для обработки входящих вебхуков от чат-бота Битрикс24.
 * Наследуется строго от локального BaseController приложения компании TSL.
 */
final class BitrixBotController extends BaseController
{
    /**
     * Главный эндпоинт для приема POST запроса вебхука (событие ONIMBOTMESSAGEADD)
     */
    public function index()
    {
        try {
            // 1. Извлекаем ВСЕ сырые данные POST запроса, прилетевшие от Битрикс24
            // Если данные пришли в формате JSON (наш тест в Git Bash) — берем их через getJSON
           // Если данные пришли формой (реальный Битрикс) — берем их через getPost
           $rawPostData = $this->request->getJSON(true) ?? $this->request->getPost();

			
			
            if (!is_array($rawPostData) || empty($rawPostData)) {
                log_message('error', 'Bitrix Webhook: Пришел пустой или некорректный запрос.');
                return $this->response->setStatusCode(400)->setJSON(['success' => false, 'error' => 'Empty request']);
            }

            // 2. Передаем грязные данные в наш фабричный DTO для валидации и очистки
            $dto = BitrixWebhookDto::fromPost($rawPostData);

            // Исключаем зацикливание бота: если автор сообщения — сам бот, мгновенно останавливаемся
            if ($dto->getAuthorId() === $dto->getMyBotId()) {
                return $this->response->setStatusCode(200)->setJSON(['success' => true, 'message' => 'Ignore self message']);
            }

            // 3. Собираем инфраструктурные сервисы, передавая им параметры из файла .env вручную
            
            // А) Сервис эмбеддингов OpenAI (для перевода вопроса менеджера в вектор чисел)
            $embeddingService = new OpenAiEmbeddingService(
                (string) env('openai.baseUrl'),
                (string) env('openai.key')
            );

            // Б) Сервис векторного поиска Qdrant
            $vectorStorage = new QdrantVectorSearchService(
                (string) env('qdrant.baseUrl'),
                (string) env('qdrant.key'),
                (string) env('qdrant.collection')
            );

            // В) Стратегия генерации ответов Timeweb Cloud
            $chatStrategy = new TimewebChatStrategy(
                (string) env('timeweb.agentId'),
                (string) env('timeweb.token')
            );

            // 4. Инициализируем наш главный бизнес-оркестратор, внедряя в него созданные сервисы
            $orchestrator = new RagBotOrchestrator($embeddingService, $vectorStorage, $chatStrategy);

            // 5. Запускаем полный цикл выполнения RAG-пайплайна
            $answer = $orchestrator->execute($dto->getMessage());

            // 6. Формируем финальный маркер ответа
            $finalAnswer = "» " . $answer;

            // Выдерживаем паузу в 0.5 секунды перед отправкой
            usleep(500000);

            // 7. Считываем адрес исходящего вебхука Битрикс24 из .env
            $tslWebhook = (string) env('tsl.webhook');

            // 8. Отправляем сформированный ИИ-ответ обратно в чат пользователю через  Crest
            $result = Crest::call('imbot.v2.Chat.Message.send', [
                'botId'    => $dto->getMyBotId(),
                // Динамически передаем токен из DTO, защищаясь от хардкода
                'botToken' => $dto->getApplicationToken(), 
                'dialogId' => 'chat' . $dto->getChatId(),
                'fields'   => [
                    'message' => $finalAnswer,
                ],
            ], $tslWebhook);

            // Логируем результат отправки в Битрикс24 для контроля стабильности шлюза
            log_message('debug', 'Bitrix Webhook Send Result: ' . json_encode($result));

            // Возвращаем фреймворку успешный статус приема
            return $this->response->setStatusCode(200)->setJSON(['success' => true]);

        } catch (Throwable $e) {
            // Перехватываем абсолютно любые ошибки в единой точке шлюза
            log_message('error', 'Критический сбой в BitrixBotController: ' . $e->getMessage() . ' в файле ' . $e->getFile() . ':' . $e->getLine());
            
            // Возвращаем HTTP 200 ОК, чтобы Битрикс24 не заваливал наш сервер повторными вебхуками в случае аварии
            return $this->response->setStatusCode(200)->setJSON([
                'success' => false,
                'error'   => 'Внутренняя ошибка сервиса. Обработка остановлена.'
            ]);
        }
    }
}
