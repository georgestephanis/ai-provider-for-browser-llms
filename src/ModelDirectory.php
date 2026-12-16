<?php

declare(strict_types=1);

namespace BrowserLlmAiProvider;

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;

/**
 * Lists the one model this provider has: whatever the browser ships.
 */
class ModelDirectory implements ModelMetadataDirectoryInterface
{
    public const MODEL_ID = 'built-in';

    /**
     * {@inheritDoc}
     */
    public function listModelMetadata(): array
    {
        return [$this->getModelMetadata(self::MODEL_ID)];
    }

    /**
     * {@inheritDoc}
     */
    public function hasModelMetadata(string $modelId): bool
    {
        return self::MODEL_ID === $modelId;
    }

    /**
     * {@inheritDoc}
     */
    public function getModelMetadata(string $modelId): ModelMetadata
    {
        if (self::MODEL_ID !== $modelId) {
            throw new InvalidArgumentException(sprintf('Unknown browser model "%s".', $modelId));
        }

        $host = Bridge::hostInfo();
        $name = isset($host['name']) && is_string($host['name']) && '' !== $host['name']
            ? $host['name']
            : 'Browser built-in model';

        return new ModelMetadata(
            self::MODEL_ID,
            $name,
            [
                CapabilityEnum::textGeneration(),
                CapabilityEnum::chatHistory(),
            ],
            [
                new SupportedOption(OptionEnum::systemInstruction()),
                // Enforced by cutting off the streamed reply; see docs/engine.js.
                new SupportedOption(OptionEnum::maxTokens()),
                // Mapped to the nearest Prompt API samplingMode.
                new SupportedOption(OptionEnum::temperature()),
                new SupportedOption(OptionEnum::stopSequences()),
                new SupportedOption(OptionEnum::outputMimeType(), ['text/plain', 'application/json']),
                new SupportedOption(OptionEnum::outputSchema()),
                new SupportedOption(OptionEnum::inputModalities(), [[ModalityEnum::text()]]),
                new SupportedOption(OptionEnum::outputModalities(), [[ModalityEnum::text()]]),
            ]
        );
    }
}
