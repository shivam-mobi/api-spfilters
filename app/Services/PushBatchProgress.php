<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cache counters for one "Send" click (a batch), so the log gets a single
 * "Push batch finished" line with the totals once every chunk is done.
 *
 * Use a cache store shared by all workers (database, redis...) in production.
 */
class PushBatchProgress
{
    private const COUNTERS = ['chunks_queued', 'chunks_done', 'tokens', 'delivered', 'failed', 'removed', 'crashed', 'dispatch_done'];

    private static function key(string $batchId, string $name): string
    {
        return "push-batch:{$batchId}:{$name}";
    }

    public static function start(string $batchId): void
    {
        $ttl = now()->addDays(2);

        foreach (self::COUNTERS as $name) {
            Cache::put(self::key($batchId, $name), 0, $ttl);
        }

        Cache::put(self::key($batchId, 'started'), now()->timestamp, $ttl);
    }

    /**
     * Current counters. "finished" is false while a queue worker is still busy.
     *
     * @return array{finished: bool, tokens: int, delivered: int, failed: int, removed: int, crashed: int}
     */
    public static function summary(string $batchId): array
    {
        $get = fn (string $name) => (int) Cache::get(self::key($batchId, $name));

        return [
            'finished' => $get('dispatch_done') === 1 && $get('chunks_done') >= $get('chunks_queued'),
            'tokens' => $get('tokens'),
            'delivered' => $get('delivered'),
            'failed' => $get('failed'),
            'removed' => $get('removed'),
            'crashed' => $get('crashed'),
        ];
    }

    public static function chunksQueued(string $batchId, int $count): void
    {
        Cache::increment(self::key($batchId, 'chunks_queued'), $count);
    }

    /**
     * @param  array{tokens?: int, delivered?: int, failed?: int, removed?: int, crashed?: int}  $result
     */
    public static function chunkFinished(string $batchId, array $result): void
    {
        foreach (['tokens', 'delivered', 'failed', 'removed', 'crashed'] as $name) {
            if (! empty($result[$name])) {
                Cache::increment(self::key($batchId, $name), $result[$name]);
            }
        }

        Cache::increment(self::key($batchId, 'chunks_done'));

        self::logIfFinished($batchId);
    }

    /**
     * Called when every chunk of the batch has been queued.
     */
    public static function dispatchFinished(string $batchId): void
    {
        Cache::put(self::key($batchId, 'dispatch_done'), 1, now()->addDays(2));

        self::logIfFinished($batchId);
    }

    private static function logIfFinished(string $batchId): void
    {
        if ((int) Cache::get(self::key($batchId, 'dispatch_done')) !== 1) {
            return;
        }

        $queued = (int) Cache::get(self::key($batchId, 'chunks_queued'));

        if ((int) Cache::get(self::key($batchId, 'chunks_done')) < $queued) {
            return;
        }

        // Only one worker may write the summary.
        if (! Cache::add(self::key($batchId, 'summary_logged'), 1, now()->addDays(2))) {
            return;
        }

        Log::info('Push batch finished', [
            'batch' => $batchId,
            'chunks' => $queued,
            'tokens' => (int) Cache::get(self::key($batchId, 'tokens')),
            'delivered' => (int) Cache::get(self::key($batchId, 'delivered')),
            'failed' => (int) Cache::get(self::key($batchId, 'failed')),
            'invalid_tokens_removed' => (int) Cache::get(self::key($batchId, 'removed')),
            'crashed_chunks' => (int) Cache::get(self::key($batchId, 'crashed')),
            'seconds' => now()->timestamp - (int) Cache::get(self::key($batchId, 'started')),
        ]);
    }
}
