<?php

namespace App\Jobs;

use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;

class SendSlackLoginNotification
{
    use Dispatchable;

    public function __construct(
        public string $userName,
        public string $userEmail,
        public string $timestamp,
        public ?string $ipAddress,
    ) {}

    public function handle(): void
    {
        $webhookUrl = config('services.slack.webhook_url');

        if (! is_string($webhookUrl) || $webhookUrl === '') {
            return;
        }

        $message = "*New Login Detected*\n".
            "👤 *User:* {$this->userName} ({$this->userEmail})\n".
            "⏰ *Time:* {$this->timestamp}\n".
            '🔍 *IP Address:* '.($this->ipAddress ?? 'unknown');

        Http::timeout(3)->post($webhookUrl, [
            'text' => $message,
            'mrkdwn' => true,
        ]);
    }
}
