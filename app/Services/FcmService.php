<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FcmService
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const TOKEN_CACHE_KEY = 'fcm.access_token';

    /**
     * OAuth2 access token for Firebase Cloud Messaging (cached for ~50 minutes,
     * Google tokens live for 60 minutes).
     */
    public function accessToken(): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes(50), function () {
            $credentials = new ServiceAccountCredentials(self::SCOPE, [
                'project_id' => $this->config('project_id'),
                'client_email' => $this->config('client_email'),
                'private_key' => $this->config('private_key'),
            ]);

            $token = $credentials->fetchAuthToken()['access_token'] ?? null;

            if (empty($token)) {
                throw new RuntimeException('Could not get a Firebase access token.');
            }

            return $token;
        });
    }

    /**
     * Send the same notification to many tokens at once (parallel HTTP requests).
     * With $validateOnly = true Firebase checks the request but does NOT deliver anything.
     *
     * @param  array<int|string, string>  $tokens  key => device token
     * @return array<int|string, Response|\Throwable> same keys; a Throwable means the connection failed
     */
    public function sendMany(array $tokens, string $title, string $body, bool $validateOnly = false, int $concurrency = 100): array
    {
        $accessToken = $this->accessToken();
        $endpoint = $this->endpoint();

        return Http::pool(function (Pool $pool) use ($tokens, $title, $body, $validateOnly, $accessToken, $endpoint) {
            foreach ($tokens as $key => $token) {
                $pool->as((string) $key)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->timeout(15)
                    ->post($endpoint, $this->payload($token, $title, $body, $validateOnly));
            }
        }, $concurrency);
    }

    public function endpoint(): string
    {
        return 'https://fcm.googleapis.com/v1/projects/'.$this->config('project_id').'/messages:send';
    }

    public function payload(string $deviceToken, string $title, string $body, bool $validateOnly = false): array
    {
        $payload = [
            'message' => [
                'token' => $deviceToken,
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'alert' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'mutable-content' => 1,
                            'sound' => 'default',
                        ],
                    ],
                ],
            ],
        ];

        if ($validateOnly) {
            $payload['validate_only'] = true;
        }

        return $payload;
    }

    private function config(string $key): string
    {
        $value = config("services.firebase.{$key}");

        if (empty($value)) {
            throw new RuntimeException("Missing config services.firebase.{$key} (check FIREBASE_* values in .env).");
        }

        return $value;
    }
}
