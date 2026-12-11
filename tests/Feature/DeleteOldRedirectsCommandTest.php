<?php

use App\Models\Url;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('deletes urls not used in over 2 years', function () {
    Url::factory()->old()->count(3)->create();
    Url::factory()->recent()->count(2)->create();

    expect(Url::count())->toBe(5);

    $this->artisan('go:delete-old')
        ->expectsOutputToContain('Cleared 3 old redirects')
        ->assertSuccessful();

    expect(Url::count())->toBe(2);
});

test('bulk deletes old redirects in a single delete query and clears redirect cache', function () {
    $expired = Url::factory()->old()->count(4)->create();
    $recent = Url::factory()->recent()->create();

    foreach ($expired as $url) {
        Cache::put(Url::redirectCacheKey($url->id), $url->long_url, now()->addHour());
    }
    Cache::put(Url::redirectCacheKey($recent->id), $recent->long_url, now()->addHour());

    $deleteQueries = 0;
    DB::listen(function ($query) use (&$deleteQueries): void {
        if (str_starts_with(strtolower($query->sql), 'delete')) {
            $deleteQueries++;
        }
    });

    $this->artisan('go:delete-old')
        ->expectsOutputToContain('Cleared 4 old redirects')
        ->assertSuccessful();

    expect($deleteQueries)->toBe(1);

    foreach ($expired as $url) {
        expect(Cache::has(Url::redirectCacheKey($url->id)))->toBeFalse();
    }

    expect(Cache::has(Url::redirectCacheKey($recent->id)))->toBeTrue();
});

test('does not delete urls used within 2 years', function () {
    Url::factory()->recent()->count(5)->create();

    $this->artisan('go:delete-old')
        ->expectsOutputToContain('Cleared 0 old redirects')
        ->assertSuccessful();

    expect(Url::count())->toBe(5);
});

test('handles empty database gracefully', function () {
    $this->artisan('go:delete-old')
        ->expectsOutputToContain('Cleared 0 old redirects')
        ->assertSuccessful();
});
