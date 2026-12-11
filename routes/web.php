<?php

use App\Models\Url;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

Route::livewire('/', 'pages::urls.create')->name('urls.create')->middleware('auth');
Route::livewire('/{url}/edit', 'pages::urls.edit')->name('urls.edit')->middleware('auth');
Route::livewire('/urls', 'pages::urls.index')->name('urls.index')->middleware('auth');

Route::get('/login', function () {
    return redirect('/auth/redirect');
})->name('login');

Route::get('/auth/redirect', function () {
    return Socialite::driver('azure')->redirect();
});

Route::get('/auth/callback', function () {
    $azureUser = Socialite::driver('azure')->user();

    $user = User::updateOrCreate(['email' => $azureUser->email], [
        'name' => $azureUser->name,
        'password' => bcrypt(Str::random(24)),
    ]);

    Auth::login($user);

    return redirect('/');
});

Route::get('/{url}', function (string $url) {
    $longUrl = Url::resolveRedirectUrl($url);

    if ($longUrl === null) {
        abort(404);
    }

    $redirectedAt = now();

    defer(function () use ($url, $redirectedAt): void {
        Url::query()
            ->whereKey($url)
            ->increment('redirect_count', 1, ['last_redirected_at' => $redirectedAt]);
    });

    return redirect($longUrl);
})->withoutMiddleware(['web'])->name('site.redirect');
