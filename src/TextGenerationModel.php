<?php

declare(strict_types=1);

namespace BrowserLlmAiProvider;

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

/**
 * Generates text by handing an OpenAI-style request to the Playground host page.
 */
class TextGenerationModel implements ModelInterface, TextGenerationModelInterface
{
    private ModelMetadata $metadata;

    private ProviderMetadata $providerMetadata;

    private ModelConfig $config;

    public function __construct(ModelMetadata $metadata, ProviderMetadata $providerMetadata)
    {
        $this->metadata         = $metadata;
        $this->providerMetadata = $providerMetadata;
        $this->config           = new ModelConfig();
    }

    public function metadata(): ModelMetadata
    {
        return $this->metadata;
    }

    public function providerMetadata(): ProviderMetadata
    {
        return $this->providerMetadata;
    }

    public function setConfig(ModelConfig $config): void
    {
        $this->config = $config;
    }

    public function getConfig(): ModelConfig
    {
        return $this->config;
    }

    /**
     * {@inheritDoc}
     *
     * @param list<Message> $prompt The messages.
     */
    public function generateTextResult(array $prompt): GenerativeAiResult
    {
        $completion = Bridge::complete($this->buildPayload($prompt));

        $choice = $completion['choices'][0] ?? [];
        $text   = isset($choice['message']['content']) && is_string($choice['message']['content'])
            ? $choice['message']['content']
            : '';
        $finish = 'length' === ($choice['finish_reason'] ?? '')
            ? FinishReasonEnum::length()
            : FinishReasonEnum::stop();
        $usage  = isset($completion['usage']) && is_array($completion['usage']) ? $completion['usage'] : [];

        return new GenerativeAiResult(
            isset($completion['id']) && is_string($completion['id']) ? $completion['id'] : uniqid('browser-llm-'),
            [new Candidate(new Message(MessageRoleEnum::model(), [new MessagePart($text)]), $finish)],
            new TokenUsage(
                (int) ($usage['prompt_tokens'] ?? 0),
                (int) ($usage['completion_tokens'] ?? 0),
                (int) ($usage['total_tokens'] ?? 0)
            ),
            $this->providerMetadata,
            $this->metadata
        );
    }

    /**
     * Builds an OpenAI-style chat completion request.
     *
     * @param list<Message> $prompt The messages.
     * @return array<string, mixed> The request.
     */
    private function buildPayload(array $prompt): array
    {
        $config   = $this->config;
        $messages = [];

        $system = $config->getSystemInstruction();
        if (null !== $system && '' !== $system) {
            $messages[] = ['role' => 'system', 'content' => $system];
        }

        foreach ($prompt as $message) {
            $text = '';
            foreach ($message->getParts() as $part) {
                if ($part->getType()->isText()) {
                    $text .= (string) $part->getText();
                }
            }
            $messages[] = [
                'role'    => $message->getRole()->isModel() ? 'assistant' : 'user',
                'content' => $text,
            ];
        }

        $payload = ['messages' => $messages];

        if (null !== $config->getMaxTokens()) {
            $payload['max_tokens'] = $config->getMaxTokens();
        }
        if (null !== $config->getTemperature()) {
            $payload['temperature'] = $config->getTemperature();
        }
        if (null !== $config->getStopSequences()) {
            $payload['stop'] = $config->getStopSequences();
        }
        if ('application/json' === $config->getOutputMimeType()) {
            $payload['response_format'] = ['type' => 'json_object'];
            if (null !== $config->getOutputSchema()) {
                $payload['response_format']['schema'] = $config->getOutputSchema();
            }
        }

        return $payload;
    }
}
