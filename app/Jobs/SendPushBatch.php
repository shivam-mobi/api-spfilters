<?php

namespace App\Jobs;

use App\Services\PushBatchProgress;
use App\Services\PushBatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queue wrapper: sends one notification to a batch of device tokens (config push.batch_size, 500).
 * All the work is in App\Services\PushBatchService::sendChunk().
 *
 * The job holds only an id range (or an explicit token list for tests), not the tokens,
 * so the queue payload stays tiny even for millions of devices.
 */
class SendPushBatch implements ShouldQueue
{
    use Queueable;

    // No job level retry: it could re-send to devices that already got the message.
    // (Temporary Firebase errors are retried inside the service, for the failed tokens only.)
    public int $tries = 1;

    public int $timeout = 240;

    /**
     * @param  array<int, string>|null  $tokens  explicit tokens (used instead of the id range)
     */
    public function __construct(
        public string $batchId,
        public string $title,
        public string $body,
        public bool $validateOnly = false,
        public ?int $fromId = null,
        public ?int $toId = null,
        public ?array $tokens = null,
    ) {}

    public function handle(PushBatchService $service): void
    {
        $service->sendChunk($this->batchId, $this->title, $this->body, $this->validateOnly, $this->fromId, $this->toId, $this->tokens);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Push chunk crashed', [
            'batch' => $this->batchId,
            'ids' => $this->tokens === null ? "{$this->fromId}-{$this->toId}" : null,
            'error' => $e->getMessage(),
        ]);

        PushBatchProgress::chunkFinished($this->batchId, ['crashed' => 1]);
    }
}
