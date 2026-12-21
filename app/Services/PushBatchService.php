<?php

namespace App\Services;

use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The actual sending code, used by the queue jobs (SendPushDispatcher / SendPushBatch).
 *
 * - sendChunk()  sends one notification to a batch of tokens in parallel (Firebase HTTP v1 takes
 *                one token per request), stores every request in push_notification_logs and
 *                cleans up / logs / counts the result.
 * - nextRange()  finds the next batch of tokens (keyset paging on the primary key, never loads
 *                all tokens into memory).
 */
class PushBatchService
{
    private const ROUNDS = 3;

    public function __construct(private FcmService $fcm) {}

    /**
     * Next batch after $afterId: ['from' => first id, 'to' => last id, 'count' => rows], or null when no tokens are left.
     *
     * @return array{from: int, to: int, count: int}|null
     */
    public function nextRange(int $afterId, ?int $size = null): ?array
    {
        $size = max(1, $size ?? (int) config('push.batch_size'));

        $ids = DB::table('app_device_tokens')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($size)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return null;
        }

        return ['from' => (int) $ids->first(), 'to' => (int) $ids->last(), 'count' => $ids->count()];
    }

    /**
     * Send to one batch: either the tokens with id between $fromId and $toId, or an explicit token list.
     *
     * - Temporary errors (429 / 5xx / connection) are retried here, for the failed tokens only.
     * - A token Firebase says no longer exists (404) is deleted from app_device_tokens
     *   (not in validate-only mode).
     * - Every Firebase request is stored in push_notification_logs, one summary line is written
     *   to the Laravel log and the batch counters are updated.
     *
     * @param  array<int, string>|null  $tokens
     * @return array{tokens: int, delivered: int, failed: int, removed: int}
     */
    public function sendChunk(
        string $batchId,
        string $title,
        string $body,
        bool $validateOnly = false,
        ?int $fromId = null,
        ?int $toId = null,
        ?array $tokens = null,
    ): array {
        $startedAt = microtime(true);

        /** @var array<int|string, string> $pending key => token */
        $pending = $tokens !== null
            ? array_values($tokens)
            : DB::table('app_device_tokens')
                ->whereBetween('id', [$fromId, $toId])
                ->whereNotNull('device_token')
                ->where('device_token', '!=', '')
                ->orderBy('id')
                ->pluck('device_token', 'id')
                ->all();

        if ($pending) {
            $this->ensureAccessToken();
        }

        $total = count($pending);
        $delivered = 0;
        $failed = 0;
        $dead = [];
        $errors = [];
        $failedSample = [];

        for ($round = 1; $pending && $round <= self::ROUNDS; $round++) {
            if ($round > 1) {
                sleep(($round - 1) * (int) config('push.retry_delay')); // wait before retrying the temporary errors
            }

            $roundStartedAt = microtime(true);
            $results = $this->fcm->sendMany($pending, $title, $body, $validateOnly, (int) config('push.concurrency'));
            $roundMs = (int) round((microtime(true) - $roundStartedAt) * 1000);

            $this->storeLogs($pending, $results, $title, $body, $validateOnly, $roundMs);

            $retry = [];

            foreach ($results as $key => $result) {
                $token = $pending[$key];

                if (! $result instanceof Response) {
                    $retry[$key] = $token; // connection error / timeout
                    $errors['connection'] = ($errors['connection'] ?? 0) + 1;

                    continue;
                }

                $status = $result->status();

                if ($result->successful()) {
                    $delivered++;
                } elseif ($status === 404) {
                    $dead[] = $token; // token no longer exists (app uninstalled / token expired)
                } elseif ($status === 429 || $status >= 500) {
                    $retry[$key] = $token;
                    $errors["{$status} temporary"] = ($errors["{$status} temporary"] ?? 0) + 1;
                } else {
                    $failed++;
                    $label = $status.' '.($result->json('error.status') ?? 'error');
                    $errors[$label] = ($errors[$label] ?? 0) + 1;
                    if (count($failedSample) < 5) {
                        $failedSample[] = substr($token, -8);
                    }
                }
            }

            $pending = $retry;
        }

        // Still failing after all rounds.
        $failed += count($pending);

        $removed = 0;
        if ($dead && ! $validateOnly) {
            foreach (array_chunk($dead, 500) as $part) {
                $removed += DB::table('app_device_tokens')->whereIn('device_token', $part)->delete();
            }
        }

        Log::info('Push chunk done', array_filter([
            'batch' => $batchId,
            'ids' => $tokens === null ? "{$fromId}-{$toId}" : null,
            'tokens' => $total,
            'delivered' => $delivered,
            'invalid_tokens' => count($dead),
            'removed_from_db' => $removed,
            'failed' => $failed,
            'errors' => $errors ?: null,
            'failed_token_tails' => $failedSample ?: null,
            'validate_only' => $validateOnly ?: null,
            'seconds' => round(microtime(true) - $startedAt, 1),
        ], fn ($value) => $value !== null));

        $result = ['tokens' => $total, 'delivered' => $delivered, 'failed' => $failed, 'removed' => $removed];

        PushBatchProgress::chunkFinished($batchId, $result);

        return $result;
    }

    /**
     * Fetch the OAuth token up front so a failing token request is stored in
     * push_notification_logs (it would otherwise fail before any push request is logged).
     */
    private function ensureAccessToken(): void
    {
        $startedAt = microtime(true);

        try {
            $this->fcm->accessToken();
        } catch (Throwable $e) {
            $response = $e instanceof RequestException ? $e->getResponse() : null;

            try {
                DB::table('push_notification_logs')->insert([
                    'api_url' => FcmService::TOKEN_URL,
                    'status_code' => $response?->getStatusCode(),
                    'req_payload' => json_encode([
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                        'client_email' => config('services.firebase.client_email'),
                        'scope' => FcmService::SCOPE,
                    ]),
                    'res_payload' => $response ? (string) $response->getBody() : $e->getMessage(),
                    'duration' => (int) round((microtime(true) - $startedAt) * 1000),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (Throwable $logError) {
                Log::warning('Failed to store push notification logs', ['error' => $logError->getMessage()]);
            }

            throw $e;
        }
    }

    /**
     * One push_notification_logs row per Firebase request of this round.
     *
     * @param  array<int|string, string>  $pending
     * @param  array<int|string, Response|Throwable>  $results
     */
    private function storeLogs(array $pending, array $results, string $title, string $body, bool $validateOnly, int $roundMs): void
    {
        $url = $this->fcm->endpoint();
        $now = now();
        $rows = [];

        foreach ($results as $key => $result) {
            $token = $pending[$key];
            $durationMs = $roundMs;

            if ($result instanceof Response) {
                $transferTime = $result->transferStats?->getTransferTime();
                if ($transferTime !== null) {
                    $durationMs = (int) round($transferTime * 1000);
                }
            }

            $rows[] = [
                'api_url' => $url,
                'status_code' => $result instanceof Response ? $result->status() : null,
                'req_payload' => json_encode($this->fcm->payload($token, $title, $body, $validateOnly)),
                'res_payload' => $result instanceof Response ? $result->body() : $result->getMessage(),
                'duration' => $durationMs,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        try {
            foreach (array_chunk($rows, 500) as $part) {
                DB::table('push_notification_logs')->insert($part);
            }
        } catch (Throwable $e) {
            Log::warning('Failed to store push notification logs', ['error' => $e->getMessage()]);
        }
    }
}
