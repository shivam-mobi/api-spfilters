<?php

namespace App\Services;

use App\Jobs\SendPushBatch;
use App\Jobs\SendPushDispatcher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Starts a push notification for the device tokens. Used by both the artisan command and the
 * /send-notifications page. start() only queues a dispatcher job (AWS SQS); a queue worker
 * sends it in the background, 500 tokens per job (see PushBatchService).
 */
class PushNotificationSender
{
    /**
     * Number of devices a send would reach (only used by --dry-run).
     */
    public function count(?string $onlyToken = null): int
    {
        return $onlyToken ? 1 : DB::table('app_device_tokens')->count();
    }

    /**
     * Queue the notification and return the batch id (use it to find the log lines).
     */
    public function start(string $title, string $body, bool $validateOnly = false, ?string $onlyToken = null): string
    {
        $batchId = Str::lower(Str::random(8));

        Log::info('Push batch started', [
            'batch' => $batchId,
            'title' => $title,
            'validate_only' => $validateOnly,
            'only_token' => $onlyToken ? substr($onlyToken, -8) : null,
            'batch_size' => config('push.batch_size'),
            'requested_by' => Auth::user()?->email ?? 'console',
        ]);

        PushBatchProgress::start($batchId);

        if ($onlyToken) {
            PushBatchProgress::chunksQueued($batchId, 1);
            SendPushBatch::dispatch($batchId, $title, $body, $validateOnly, tokens: [$onlyToken]);
            PushBatchProgress::dispatchFinished($batchId);

            return $batchId;
        }

        SendPushDispatcher::dispatch($batchId, $title, $body, $validateOnly);

        return $batchId;
    }
}
