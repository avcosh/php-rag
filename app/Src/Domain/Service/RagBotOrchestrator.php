<?php
declare(strict_types=1);

namespace App\Src\Domain\Service;

use App\Src\Domain\Service\EmbeddingServiceInterface;
use App\Src\Domain\Service\VectorSearchInterface;
use App\Src\Domain\Service\ChatAgentInterface;

/**
 * Сервисный слой бизнес-логики RAG-системы (Service Layer / Orchestrator).
 * Объединяет векторное кодирование, поиск в Qdrant и генерацию ответа в ИИ-агенте Timeweb.
 * Полностью изолирован от фреймворка, строго регистрозависим, PSR-4.
 */
final readonly class RagBotOrchestrator
{
    /**
     * Конструктор принимает доменные контракты всех необходимых сервисов.
     * Зависимость от интерфейсов гарантирует гибкость и выполнение принципов SOLID.
     */
    public function __construct(
        private EmbeddingServiceInterface $embeddingService,
        private VectorSearchInterface $vectorStorage,
        private ChatAgentInterface $chatAgent
    ) {}

    /**
     * Выполняет полный цикл генерации ответа по методологии RAG.
     *
     * @param string $userQuestion Текст вопроса 
     * @return string Итоговый человекочитаемый ответ ИИ-агента
     */
    public function execute(string $userQuestion): string
    {
        // Защитная проверка: если на вход пришла пустая строка, не тратим лимиты API
        if (trim($userQuestion) === '') {
            return "Задан пустой вопрос. Пожалуйста, уточните ваш запрос.";
        }

        // ШАГ 1: Превращаем текст вопроса в вектор чисел через OpenAI (ProxyAPI)
        // Наш OpenAiEmbeddingService возвращает плоский массив чисел array (float[])
        $questionVector = $this->embeddingService->getEmbedding($userQuestion);

        // ШАГ 2: Выполняем поиск 3 наиболее похожих фрагментов документов в Qdrant
        // Твой QdrantVectorSearchService->searchSimilar возвращает массив чистых строк array (string[])
        $contextChunks = $this->vectorStorage->searchSimilar($questionVector, 3);

        // Если база знаний пуста или Qdrant не вернул ни одного совпадения
        if (empty($contextChunks)) {
            return "К сожалению, в базе знаний компании не найдена информация для ответа на этот вопрос.";
        }

        // ШАГ 3: Формируем текстовый блок контекста из найденных фрагментов
        $contextFromFiles = "";
        foreach ($contextChunks as $chunkText) {
            // Форматируем склейку строк, разделяя фрагменты переносами
            $contextFromFiles .= "Источник: Документ базы знаний\n";
            $contextFromFiles .= "Текст: " . $chunkText . "\n\n";
        }

        // ШАГ 4: Собираем финальный промпт для ИИ-агента
        $finalPrompt = "Запрос пользователя:\n" . $userQuestion . "\n\nКонтекст из базы знаний:\n" . $contextFromFiles;

        // ШАГ 5: Отправляем готовый промпт в стратегию Timeweb и возвращаем чистую строку ответа
        return $this->chatAgent->generateAnswer($finalPrompt);
    }
}
