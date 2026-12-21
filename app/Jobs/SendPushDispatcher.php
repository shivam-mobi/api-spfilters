<?php

namespace App\Jobs;

use App\Services\PushBatchProgress;
use App\Services\PushBatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Walks app_device_tokens and queues one SendPushBatch job per batch_size (500) tokens.
 *
 * It never loads all tokens: it reads only the ids of one batch at a time (keyset paging
 * on the primary key). Every run queues at most CHUNKS_PER_RUN batches and then queues
 * itself to continue, so a single job stays short even for millions of tokens.
 */
class SendPushDispatcher implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    private const CHUNKS_PER_RUN = 100; // 100 x 500 = 50,000 tokens per run

    public function __construct(
        public string $batchId,
        public string $title,
        public string $body,
        public bool $validateOnly = false,
        public int $afterId = 0,
    ) {}

    public function handle(PushBatchService $service): void
    {
        $size = max(1, (int) config('push.batch_size'));
        $after = $this->afterId;
        $jobs = [];
        $exhausted = false;

        while (count($jobs) < self::CHUNKS_PER_RUN) {
            $range = $service->nextRange($after, $size);

            if ($range === null) {
                $exhausted = true;
                break;
            }

            $jobs[] = new SendPushBatch(
                $this->batchId, $this->title, $this->body, $this->validateOnly,
                fromId: $range['from'], toId: $range['to'],
            );

            $after = $range['to'];

            if ($range['count'] < $size) {
                $exhausted = true; // that was the last page
                break;
            }
        }

        if ($jobs) {
            PushBatchProgress::chunksQueued($this->batchId, count($jobs));
            Queue::bulk($jobs);
        }

        Log::info('Push dispatcher run', [
            'batch' => $this->batchId,
            'chunks_queued' => count($jobs),
            'from_id_after' => $this->afterId,
            'last_id' => $after,
            'more' => ! $exhausted,
        ]);

        if ($exhausted) {
            PushBatchProgress::dispatchFinished($this->batchId);

            return;
        }

        static::dispatch($this->batchId, $this->title, $this->body, $this->validateOnly, $after);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Push dispatcher crashed', ['batch' => $this->batchId, 'error' => $e->getMessage()]);

        // Let the batch summary appear for what was already queued.
        PushBatchProgress::dispatchFinished($this->batchId);
    }
}
