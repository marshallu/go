<?php

use App\Models\Url;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('visiting short url redirects to long url', function () {
    $url = Url::factory()->create([
        'id' => 'test12',
        'long_url' => 'https://www.marshall.edu/admissions',
    ]);

    $response = $this->get('/test12');

    $response->assertRedirect('https://www.marshall.edu/admissions');
});

test('redirect response does not start a session or set cookies', function () {
    Url::factory()->create([
        'id' => 'nocook',
        'long_url' => 'https://www.marshall.edu/admissions',
    ]);

    $response = $this->get('/nocook');

    $response->assertRedirect('https://www.marshall.edu/admissions');
    expect($response->headers->getCookies())->toBeEmpty();
});

test('cached redirect avoids database reads and updates stats in a single query', function () {
    $url = Url::factory()->create([
        'id' => 'cached',
        'long_url' => 'https://www.marshall.edu/admissions',
        'redirect_count' => 1,
    ]);

    $this->get('/cached')->assertRedirect('https://www.marshall.edu/admissions');

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    $this->get('/cached')->assertRedirect('https://www.marshall.edu/admissions');

    $selects = array_filter($queries, fn (string $sql) => str_starts_with($sql, 'select'));
    $updates = array_filter($queries, fn (string $sql) => str_starts_with($sql, 'update'));

    expect($selects)->toBeEmpty();
    expect($updates)->toHaveCount(1);
    expect($url->fresh()->redirect_count)->toBe(3);
});

test('redirect cache invalidates when a url is updated or deleted', function () {
    $url = Url::factory()->create([
        'id' => 'inval1',
        'long_url' => 'https://www.marshall.edu/old',
    ]);

    $this->get('/inval1')->assertRedirect('https://www.marshall.edu/old');

    $url->update(['long_url' => 'https://www.marshall.edu/new']);
    $this->get('/inval1')->assertRedirect('https://www.marshall.edu/new');

    $url->delete();
    $this->get('/inval1')->assertNotFound();
});

test('missing short url does not populate the redirect cache', function () {
    $this->get('/notfnd')->assertNotFound();

    expect(Cache::has(Url::redirectCacheKey('notfnd')))->toBeFalse();
});

test('visiting short url increments redirect count', function () {
    $url = Url::factory()->create([
        'id' => 'count1',
        'redirect_count' => 5,
    ]);

    $this->get('/count1');

    $url->refresh();
    expect($url->redirect_count)->toBe(6);
});

test('visiting short url updates last_redirected_at', function () {
    $url = Url::factory()->create([
        'id' => 'time12',
        'last_redirected_at' => now()->subDays(30),
    ]);

    $oldTime = $url->last_redirected_at;

    $this->travel(1)->minutes();
    $this->get('/time12');

    $url->refresh();
    expect(strtotime($url->last_redirected_at))->toBeGreaterThan(strtotime($oldTime));
});

test('visiting non-existent short url returns 404', function () {
    $response = $this->get('/notfnd');

    $response->assertNotFound();
});

test('authenticated routes require login', function () {
    $this->get('/')->assertRedirect('/login');
    $this->get('/urls')->assertRedirect('/login');
});

test('authenticated user can access create page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertOk();
});

test('non-admin users can access urls index', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/urls')
        ->assertOk();
});

test('admin can access urls index', function () {
    $admin = User::factory()->create(['email' => 'cmccomas@marshall.edu']);

    $this->actingAs($admin)
        ->get('/urls')
        ->assertOk();
});
