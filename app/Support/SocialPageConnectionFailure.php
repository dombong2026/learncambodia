<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use RuntimeException;

/** Only fixed, application-owned messages may be shown to an administrator. */
final class SocialPageConnectionFailure extends RuntimeException
{
    public function __construct(private readonly string $reason)
    {
        parent::__construct('Social Page connection failed.');
    }

    public static function check(Response $response, string $provider): void
    {
        if ($response->successful()) return;

        $status = $response->status();
        // Meta uses HTTP 400 with OAuth error code 190 for invalid/expired tokens.
        $code = $provider === 'facebook' ? $response->json('error.code') : null;
        $reason = match (true) {
            $status === 401 || $code === 190 => 'token',
            $status === 403 || in_array($code, [10, 200], true) => 'permission',
            $status === 426 => 'version',
            $status === 429 => 'rate',
            $status >= 500 => 'unavailable',
            $status === 404 => 'not_found',
            default => 'request',
        };
        throw new self($reason);
    }

    public function guidance(): string
    {
        return match ($this->reason) {
            'token' => 'Access token rejected. Reconnect with a valid, unexpired publishing access token.',
            'permission' => 'Provider access denied. Check approved publishing permissions and your Page administrator role.',
            'version' => 'Provider API version is not supported. Ask an administrator to check the configured API version.',
            'rate' => 'Provider rate limit reached. Try connecting again later.',
            'unavailable' => 'Provider service is temporarily unavailable. Try connecting again later.',
            'not_found' => 'Page or organization not found or not accessible. Check its numeric ID and permissions.',
            'identity' => 'Page identity could not be verified. For Facebook use the access token for the exact Page, not a personal token.',
            'role' => 'Organization administrator access was not verified. Check your approved LinkedIn Page role and organization permissions.',
            'name' => 'Organization details could not be verified. Check the numeric organization ID and permissions.',
            'empty' => 'No eligible Pages were found. Check your Page role and approved provider permissions.',
            'request' => 'Provider rejected the connection request. Check token permissions, application approval and callback configuration.',
            default => 'Page verification failed. Check the Page ID, token and provider permissions.',
        };
    }

    public static function safeMessage(\Throwable $error, string $fallback): string
    {
        if ($error instanceof self) return $error->guidance();
        if ($error instanceof \Illuminate\Http\Client\ConnectionException) {
            return 'Could not reach the provider. Check server connectivity and try again.';
        }
        return $fallback;
    }
}
