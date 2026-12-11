<?php

namespace App\Listeners;

use App\Jobs\SendSlackLoginNotification;
use Illuminate\Auth\Events\Login;

class SendSlackNotificationOnLogin
{
    public function handle(Login $event): void
    {
        $webhookUrl = config('services.slack.webhook_url');

        if (! is_string($webhookUrl) || $webhookUrl === '') {
            return;
        }

        $user = $event->user;

        SendSlackLoginNotification::dispatchAfterResponse(
            userName: (string) $user->name,
            userEmail: (string) $user->email,
            timestamp: now()->toDateTimeString(),
            ipAddress: request()->ip(),
        );
    }
}
