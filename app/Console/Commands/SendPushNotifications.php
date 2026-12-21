<?php

namespace App\Console\Commands;

use App\Services\PushBatchProgress;
use App\Services\PushNotificationSender;
use Illuminate\Console\Command;

class SendPushNotifications extends Command
{
    protected $signature = 'push:send
                            {title : Notification title}
                            {body : Notification message}
                            {--token= : Send only to this one device token (for testing)}
                            {--validate-only : Ask Firebase to validate the request without delivering anything}
                            {--dry-run : Only show how many devices would be notified}';

    protected $description = 'Queue a push notification for every device token';

    public function handle(PushNotificationSender $sender): int
    {
        $validateOnly = (bool) $this->option('validate-only');

        if ($this->option('dry-run')) {
            $this->info("{$sender->count($this->option('token'))} device(s) would be notified [dry run]");

            return self::SUCCESS;
        }

        $batchId = $sender->start($this->argument('title'), $this->argument('body'), $validateOnly, $this->option('token'));

        $summary = PushBatchProgress::summary($batchId);

        $this->info("Batch {$batchId}".($validateOnly ? ' [validate only, nothing delivered]' : ''));

        if ($summary['finished']) {
            $this->info("Sent to {$summary['tokens']} device(s): {$summary['delivered']} delivered, {$summary['failed']} failed, {$summary['removed']} invalid token(s) removed.");
        } else {
            $this->info('Queued. Make sure a queue worker is running (php artisan queue:work).');
        }

        return self::SUCCESS;
    }
}
