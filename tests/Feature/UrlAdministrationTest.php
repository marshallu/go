<?php

use App\Models\Url;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

test('non-administrators only see their own URLs on the index', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Url::factory()->create(['id' => 'mine01', 'user_id' => $user->id]);
    Url::factory()->create(['id' => 'theirs', 'user_id' => $otherUser->id]);

    $this->actingAs($user)
        ->get('/urls')
        ->assertOk()
        ->assertSee('mine01')
        ->assertDontSee('theirs');
});

test('non-administrators cannot see other users URLs by filtering by user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Url::factory()->create(['id' => 'theirs', 'user_id' => $otherUser->id]);

    $this->actingAs($user);

    Livewire::test('pages::urls.index')
        ->set('userSearch', $otherUser->id)
        ->assertDontSee('theirs');
});

test('non-administrators can delete their own URLs but not others', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Url::factory()->create(['id' => 'mine01', 'user_id' => $user->id]);
    Url::factory()->create(['id' => 'theirs', 'user_id' => $otherUser->id]);

    $this->actingAs($user);

    Livewire::test('pages::urls.index')->call('deleteUrl', 'mine01');
    expect(Url::find('mine01'))->toBeNull();

    Livewire::test('pages::urls.index')
        ->call('deleteUrl', 'theirs')
        ->assertForbidden();
    expect(Url::find('theirs'))->not->toBeNull();
});

test('administrators can search, filter, sort, paginate, and delete URLs', function () {
    $admin = User::factory()->create(['email' => 'cmccomas@marshall.edu']);
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();
    $first = Url::factory()->create([
        'id' => 'first1',
        'long_url' => 'https://www.marshall.edu/admissions',
        'user_id' => $firstUser->id,
        'created_at' => now()->subDay(),
    ]);
    Url::factory()->create([
        'id' => 'second',
        'long_url' => 'https://www.marshall.edu/library',
        'user_id' => $secondUser->id,
    ]);
    Url::factory()->count(25)->create(['user_id' => $firstUser->id]);

    $this->actingAs($admin);

    Livewire::test('pages::urls.index')
        ->set('paginators.page', 2)
        ->set('search', 'admissions')
        ->assertSet('paginators.page', 1)
        ->assertSee('first1')
        ->set('search', '')
        ->set('userSearch', $secondUser->id)
        ->assertSee('second')
        ->call('sort', 'last_redirected_at')
        ->assertSet('sortBy', 'last_redirected_at')
        ->assertSet('sortDirection', 'asc')
        ->call('sort', 'last_redirected_at')
        ->assertSet('sortDirection', 'desc')
        ->call('deleteUrl', 'second');

    expect(Url::find('second'))->toBeNull();
    expect(Url::find($first->id))->not->toBeNull();
});

test('dashboard supports searching by alias or campaign, filtering tabs, and sorting by redirects', function () {
    $user = User::factory()->create();
    Url::factory()->create([
        'id' => 'apply1',
        'base_url' => 'https://www.marshall.edu/admissions',
        'long_url' => 'https://www.marshall.edu/admissions?utm_campaign=fall2026',
        'utm_campaign' => 'fall2026',
        'redirect_count' => 142,
        'last_redirected_at' => now()->subDays(2),
        'user_id' => $user->id,
    ]);
    Url::factory()->create([
        'id' => 'stale0',
        'base_url' => 'https://www.marshall.edu/archive',
        'long_url' => 'https://www.marshall.edu/archive',
        'redirect_count' => 0,
        'last_redirected_at' => now()->subDays(90),
        'user_id' => $user->id,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::urls.index')
        ->set('search', 'apply1')
        ->assertSee('apply1')
        ->assertDontSee('stale0')
        ->set('search', 'fall2026')
        ->assertSee('apply1')
        ->assertDontSee('stale0')
        ->call('resetFilters')
        ->assertSet('search', '')
        ->call('setFilter', 'utm')
        ->assertSee('apply1')
        ->assertDontSee('stale0')
        ->call('setFilter', 'unused')
        ->assertSee('stale0')
        ->assertDontSee('apply1')
        ->call('setFilter', 'active')
        ->assertSee('apply1')
        ->assertDontSee('stale0')
        ->call('setFilter', 'all')
        ->call('sort', 'redirect_count')
        ->assertSet('sortBy', 'redirect_count')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeInOrder(['stale0', 'apply1']);
});

test('qr preview and delete confirmation enforce url authorization', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    Url::factory()->create(['id' => 'own123', 'user_id' => $owner->id]);

    $this->actingAs($other);

    Livewire::test('pages::urls.index')
        ->call('openQrModal', 'own123')
        ->assertForbidden();

    Livewire::test('pages::urls.index')
        ->call('confirmDelete', 'own123')
        ->assertForbidden();

    $this->actingAs($owner);

    Livewire::test('pages::urls.index')
        ->call('openQrModal', 'own123')
        ->assertSet('qrPreviewId', 'own123')
        ->call('confirmDelete', 'own123')
        ->assertSet('deletingId', 'own123')
        ->call('deleteConfirmed')
        ->assertSet('deletingId', null);

    expect(Url::find('own123'))->toBeNull();
});

test('admin user filter caches user list and invalidates when a user is created', function () {
    $admin = User::factory()->create(['email' => 'cmccomas@marshall.edu']);

    $this->actingAs($admin);

    Livewire::test('pages::urls.index')->assertOk();

    expect(Cache::has(User::DASHBOARD_USERS_CACHE_KEY))->toBeTrue();

    $newUser = User::factory()->create(['name' => 'Brand New Creator', 'email' => 'newcreator@marshall.edu']);

    expect(Cache::has(User::DASHBOARD_USERS_CACHE_KEY))->toBeFalse();

    Livewire::test('pages::urls.index')->assertSee($newUser->email);
});
