<?php

declare(strict_types=1);

namespace BrowserLlmAiProvider;

use RuntimeException;

/**
 * Talks to the page that hosts WordPress Playground.
 *
 * In Playground, PHP runs in the browser and php-wasm provides
 * `post_message_to_js()`, which sends a string to JavaScript and waits for the
 * reply. The host page (docs/host.js) answers by running the browser's
 * built-in model. On a normal server the function does not exist, so the
 * provider is never available there.
 *
 * Messages are JSON: `{"type":"browser-llm","action":"ping"}` and
 * `{"type":"browser-llm","action":"complete","payload":{...}}`, where the
 * payload is an OpenAI-style chat completion request. Replies are
 * `{"ok":true,...}` or `{"ok":false,"error":"..."}`.
 */
class Bridge
{
    public const MESSAGE_TYPE = 'browser-llm';

    /**
     * Sends a string to the host and returns its reply. Null uses post_message_to_js().
     *
     * @var callable|null
     */
    private static $transport = null;

    private static bool $pinged = false;

    /**
     * What the host reported, or null when no host is listening.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $hostInfo = null;

    /**
     * Replaces the function used to reach the host. For tests.
     *
     * @param callable|null $transport Takes and returns a string; null restores post_message_to_js().
     * @return void
     */
    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
        self::$pinged    = false;
        self::$hostInfo  = null;
    }

    /**
     * Returns what the host reported about the browser model, asking once per request.
     *
     * @return array<string, mixed>|null The reply, or null if no host is listening.
     */
    public static function hostInfo(): ?array
    {
        if (!self::$pinged) {
            self::$pinged = true;

            $reply = self::send(['action' => 'ping']);

            self::$hostInfo = null !== $reply && !empty($reply['ok']) ? $reply : null;
        }

        return self::$hostInfo;
    }

    /**
     * Whether the host can run the browser model right now.
     *
     * @return bool
     */
    public static function canRun(): bool
    {
        $host = self::hostInfo();

        return null !== $host && 'available' === ($host['availability'] ?? '');
    }

    /**
     * Runs an OpenAI-style chat completion in the host.
     *
     * @param array<string, mixed> $payload The request.
     * @return array<string, mixed> The OpenAI-style completion.
     *
     * @throws RuntimeException If the host does not answer or reports an error.
     */
    public static function complete(array $payload): array
    {
        $reply = self::send(['action' => 'complete', 'payload' => $payload]);

        if (null === $reply) {
            throw new RuntimeException('The WordPress Playground host page did not answer.');
        }

        if (empty($reply['ok'])) {
            $error = isset($reply['error']) && is_string($reply['error']) ? $reply['error'] : 'unknown error';
            throw new RuntimeException('Browser model error: ' . $error);
        }

        return isset($reply['result']) && is_array($reply['result']) ? $reply['result'] : [];
    }

    /**
     * Sends a message to the host.
     *
     * @param array<string, mixed> $message The message, without its type.
     * @return array<string, mixed>|null The decoded reply, or null if there was none.
     */
    private static function send(array $message): ?array
    {
        $transport = self::$transport;

        if (null === $transport) {
            if (!function_exists('post_message_to_js')) {
                return null;
            }
            $transport = 'post_message_to_js';
        }

        $encoded = json_encode(['type' => self::MESSAGE_TYPE] + $message);

        if (!is_string($encoded)) {
            return null;
        }

        $raw = $transport($encoded);

        // php-wasm returns '' when no listener answered and null when one threw.
        if (!is_string($raw) || '' === $raw) {
            return null;
        }

        $reply = json_decode($raw, true);

        return is_array($reply) ? $reply : null;
    }
}
