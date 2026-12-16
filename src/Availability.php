<?php

declare(strict_types=1);

namespace BrowserLlmAiProvider;

use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;

/**
 * The provider is usable only while the Playground host page can run the browser model.
 */
class Availability implements ProviderAvailabilityInterface
{
    /**
     * {@inheritDoc}
     */
    public function isConfigured(): bool
    {
        return Bridge::canRun();
    }
}
