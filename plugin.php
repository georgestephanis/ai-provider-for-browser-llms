<?php

/**
 * Plugin Name:       AI Provider for Browser LLMs
 * Plugin URI:        https://github.com/georgestephanis/ai-provider-for-browser-llms
 * Description:       Lets the WordPress AI Client use the browser's built-in language model (Gemini Nano in Chrome, Aion in Edge) when WordPress runs in WordPress Playground.
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Version:           0.1.0
 * Author:            George Stephanis
 * License:           GPL-2.0-or-later
 * License URI:       https://spdx.org/licenses/GPL-2.0-or-later.html
 * Text Domain:       ai-provider-for-browser-llms
 *
 * @package BrowserLlmAiProvider
 */

declare(strict_types=1);

namespace BrowserLlmAiProvider;

use WordPress\AiClient\AiClient;

if (!defined('ABSPATH')) {
    return;
}

/**
 * Registers the provider with the WordPress AI Client.
 *
 * @return void
 */
function register_provider(): void
{
    if (!class_exists(AiClient::class)) {
        return;
    }

    require_once __DIR__ . '/src/Bridge.php';
    require_once __DIR__ . '/src/Availability.php';
    require_once __DIR__ . '/src/ModelDirectory.php';
    require_once __DIR__ . '/src/TextGenerationModel.php';
    require_once __DIR__ . '/src/Provider.php';

    $registry = AiClient::defaultRegistry();

    if (!$registry->hasProvider(Provider::class)) {
        $registry->registerProvider(Provider::class);
    }
}
add_action('init', __NAMESPACE__ . '\\register_provider', 5);

/**
 * Tells the `ai` plugin there is a usable provider while the browser model is reachable.
 *
 * The `ai` plugin only counts API-key connectors as credentials, and this
 * provider has no key.
 *
 * @param bool $hasCredentials Whether the `ai` plugin found credentials.
 * @return bool
 */
function filter_ai_plugin_credentials($hasCredentials): bool
{
    return (bool) $hasCredentials || (class_exists(Bridge::class) && Bridge::canRun());
}
add_filter('wpai_has_ai_credentials', __NAMESPACE__ . '\\filter_ai_plugin_credentials');
