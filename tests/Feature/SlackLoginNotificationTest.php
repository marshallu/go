<?php

use App\Jobs\SendSlackLoginNotification;
use App\Listeners\SendSlackNotificationOnLogin;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

test('a login sends the configured Slack webhook the user, time, and request IP', function () {
    config()->set('services.slack.webhook_url', 'https://hooks.slack.test/login');
    Http::fake();
    $user = User::factory()->create(['name' => 'Taylor User', 'email' => 'taylor@marshall.edu']);

    $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.8');
    (new SendSlackNotificationOnLogin)->handle(new Login('web', $user, false));
    $this->app->terminate();

    Http::assertSent(function ($request) use ($user): bool {
        return $request->url() === 'https://hooks.slack.test/login'
            && $request['mrkdwn'] === true
            && str_contains($request['text'], $user->name)
            && str_contains($request['text'], $user->email)
            && str_contains($request['text'], '203.0.113.8');
    });
});

test('login dispatches the Slack notification after the response with the captured request IP', function () {
    config()->set('services.slack.webhook_url', 'https://hooks.slack.test/login');
    Bus::fake();
    $user = User::factory()->create(['name' => 'Taylor User', 'email' => 'taylor@marshall.edu']);

    $this->app['request']->server->set('REMOTE_ADDR', '198.51.100.42');
    (new SendSlackNotificationOnLogin)->handle(new Login('web', $user, false));

    Bus::assertDispatchedAfterResponse(SendSlackLoginNotification::class, function (SendSlackLoginNotification $job) use ($user): bool {
        return $job->userName === $user->name
            && $job->userEmail === $user->email
            && $job->ipAddress === '198.51.100.42';
    });
});

test('login skips dispatching Slack notification when no webhook URL is configured', function () {
    config()->set('services.slack.webhook_url', null);
    Bus::fake();
    $user = User::factory()->create();

    (new SendSlackNotificationOnLogin)->handle(new Login('web', $user, false));

    Bus::assertNothingDispatched();
});
