<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Url extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;

    public $possibleCharacters = 'abcdefghijkmnopqrstuvwxyz234567890';

    public static function redirectCacheKey(string $id): string
    {
        return 'url:redirect:'.$id;
    }

    public static function resolveRedirectUrl(string $id): ?string
    {
        $cacheKey = self::redirectCacheKey($id);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $longUrl = self::query()->whereKey($id)->value('long_url');

        if (is_string($longUrl) && $longUrl !== '') {
            Cache::put($cacheKey, $longUrl, now()->addHours(12));

            return $longUrl;
        }

        return null;
    }

    protected static function booted(): void
    {
        $forgetCache = static function (Url $url): void {
            Cache::forget(self::redirectCacheKey($url->id));
        };

        static::saved($forgetCache);
        static::deleted($forgetCache);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
