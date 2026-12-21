<?php

namespace Tests\Feature;

use App\Jobs\SendPushDispatcher;
use App\Models\User;
use App\Services\PushBatchProgress;
use App\Services\PushNotificationSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The device tokens table lives in the existing database, not in the migrations.
        Schema::create('app_device_tokens', function ($table) {
            $table->id();
            $table->string('device_token', 500)->unique();
        });

        config([
            'push.batch_size' => 500,
            'push.retry_delay' => 0,
            'services.firebase.project_id' => 'test-project',
        ]);
        Cache::put('fcm.access_token', 'fake-access-token', now()->addHour());
    }

    private function seedTokens(int $ok, int $dead = 0, int $bad = 0, int $temp = 0): void
    {
        $rows = [];
        foreach (['ok' => $ok, 'dead' => $dead, 'bad' => $bad, 'temp' => $temp] as $kind => $count) {
            for ($i = 1; $i <= $count; $i++) {
                $rows[] = ['device_token' => "{$kind}-{$i}-xxxxxxxxxxxx"];
            }
        }
        shuffle($rows);

        foreach (array_chunk($rows, 500) as $part) {
            DB::table('app_device_tokens')->insert($part);
        }
    }

    private function fakeFirebase(): void
    {
        Http::fake(function (Request $request) {
            $token = $request['message']['token'];

            return match (true) {
                str_starts_with($token, 'dead') => Http::response(['error' => ['status' => 'NOT_FOUND']], 404),
                str_starts_with($token, 'bad') => Http::response(['error' => ['status' => 'INVALID_ARGUMENT']], 400),
                str_starts_with($token, 'temp') => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
                default => Http::response(['name' => 'projects/test/messages/1'], 200),
            };
        });
    }

    public function test_sends_in_batches_of_500_and_removes_dead_tokens(): void
    {
        $this->seedTokens(ok: 1000, dead: 100, bad: 20, temp: 30); // 1150 tokens = 3 batches
        $this->fakeFirebase();
        Log::spy();

        $batchId = app(PushNotificationSender::class)->start('Service Pro', 'Hello');

        // 1150 tokens at 500 per job = 3 batch jobs, and 3 rounds of retries for the 30 temporary errors.
        $requests = 1000 + 100 + 20 + (30 * 3);
        Http::assertSentCount($requests);

        $this->assertSame(1000 + 20 + 30, DB::table('app_device_tokens')->count(), 'dead (404) tokens are deleted');
        $this->assertSame(0, DB::table('app_device_tokens')->where('device_token', 'like', 'dead%')->count());

        $this->assertSame(1150, (int) Cache::get("push-batch:{$batchId}:tokens"));
        $this->assertSame(3, (int) Cache::get("push-batch:{$batchId}:chunks_done"));
        $this->assertSame(1000, (int) Cache::get("push-batch:{$batchId}:delivered"));
        $this->assertSame(50, (int) Cache::get("push-batch:{$batchId}:failed")); // 20 bad + 30 still temporary
        $this->assertSame(100, (int) Cache::get("push-batch:{$batchId}:removed"));

        Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Push batch finished')->once();
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Push chunk done')->times(3);
    }

    public function test_every_firebase_request_is_stored_in_push_notification_logs(): void
    {
        $this->seedTokens(ok: 2, dead: 1, temp: 1);
        $this->fakeFirebase();

        app(PushNotificationSender::class)->start('Service Pro', 'Hello');

        $this->assertSame(2 + 1 + 3, DB::table('push_notification_logs')->count());
        $this->assertSame(2, DB::table('push_notification_logs')->where('status_code', 200)->count());
        $this->assertSame(3, DB::table('push_notification_logs')->where('status_code', 503)->count());

        $log = DB::table('push_notification_logs')->where('status_code', 404)->first();
        $this->assertSame(404, (int) $log->status_code);
        $this->assertSame('https://fcm.googleapis.com/v1/projects/test-project/messages:send', $log->api_url);
        $this->assertSame('dead-1-xxxxxxxxxxxx', json_decode($log->req_payload, true)['message']['token']);
        $this->assertStringContainsString('NOT_FOUND', $log->res_payload);
    }

    public function test_a_failing_access_token_request_is_stored_in_push_notification_logs(): void
    {
        $this->seedTokens(ok: 3);
        $this->fakeFirebase();
        Cache::forget('fcm.access_token');
        config([
            'services.firebase.client_email' => 'test@test-project.iam.gserviceaccount.com',
            'services.firebase.private_key' => 'not-a-valid-key',
        ]);

        try {
            app(PushNotificationSender::class)->start('Service Pro', 'Hello');
            $this->fail('The chunk should fail when no access token can be fetched.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('key', $e->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame(1, DB::table('push_notification_logs')->count());

        $log = DB::table('push_notification_logs')->first();
        $this->assertSame('https://oauth2.googleapis.com/token', $log->api_url);
        $this->assertStringNotContainsString('not-a-valid-key', $log->req_payload);
        $this->assertNotEmpty($log->res_payload);
    }

    public function test_queue_jobs_use_the_same_service(): void
    {
        $this->seedTokens(ok: 600, dead: 50); // 2 batches
        $this->fakeFirebase();

        PushBatchProgress::start('qtest');
        SendPushDispatcher::dispatchSync('qtest', 'Service Pro', 'Hello'); // what the queue worker would run

        Http::assertSentCount(650);
        $this->assertSame(600, DB::table('app_device_tokens')->count());

        $summary = PushBatchProgress::summary('qtest');
        $this->assertTrue($summary['finished']);
        $this->assertSame(600, $summary['delivered']);
        $this->assertSame(50, $summary['removed']);
    }

    public function test_validate_only_deletes_nothing(): void
    {
        $this->seedTokens(ok: 10, dead: 5);
        $this->fakeFirebase();

        app(PushNotificationSender::class)->start('Service Pro', 'Hello', validateOnly: true);

        $this->assertSame(15, DB::table('app_device_tokens')->count());
        Http::assertSent(fn (Request $r) => $r['validate_only'] === true);
    }

    public function test_single_test_token(): void
    {
        $this->fakeFirebase();

        $batchId = app(PushNotificationSender::class)->start('Service Pro', 'Hello', onlyToken: 'ok-single-token');

        Http::assertSentCount(1);
        $this->assertSame(1, (int) Cache::get("push-batch:{$batchId}:delivered"));
    }

    public function test_send_button_starts_a_batch(): void
    {
        $this->seedTokens(ok: 3);
        $this->fakeFirebase();

        $this->actingAs(User::factory()->create())
            ->post('/send-notifications', ['title' => 'Service Pro', 'body' => 'Hello'])
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r['message']['apns']['payload']['aps']['alert'] === ['title' => 'Service Pro', 'body' => 'Hello']);
    }
}
