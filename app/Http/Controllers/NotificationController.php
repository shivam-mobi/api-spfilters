<?php

namespace App\Http\Controllers;

use App\Services\PushBatchProgress;
use App\Services\PushNotificationSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class NotificationController extends Controller
{
    public function create(): View
    {
        return view('notifications.create');
    }

    public function store(Request $request, PushNotificationSender $sender): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:500'],
        ]);

        try {
            $batchId = $sender->start($validated['title'], $validated['body']);
        } catch (Throwable $e) {
            Log::error('Sending notifications failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'Sending notifications failed: '.$e->getMessage());
        }

        $summary = PushBatchProgress::summary($batchId);

        // Queued: it is still running in the background (with a sync queue it is already done).
        $message = $summary['finished']
            ? "Sent to {$summary['tokens']} device(s): {$summary['delivered']} delivered, {$summary['failed']} failed, {$summary['removed']} invalid token(s) removed (batch {$batchId})."
            : "Notification queued (batch {$batchId}). It is sent in the background, 500 devices per job.";

        return back()->with('status', $message);
    }
}
