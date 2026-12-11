<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class IsAllowedDomain implements ValidationRule
{
    /**
     * @var list<string>
     */
    public const ALLOWED_DOMAINS = [
        'www.marshall.edu',
        'jcesom.marshall.edu',
        'www.herdzone.com',
        'www.formarshallu.org',
        'dynamicforms.ngwebsolutions.com',
        'federation.ngwebsolutions.com',
        'livemarshall.sharepoint.com',
        'www.youtube.com',
        'youtube.com',
        'www.marshallhealth.org',
        'auth.marshall.edu',
        'apps.marshall.edu',
    ];

    public static function isAllowedUrl(?string $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }

        $host = parse_url($value, PHP_URL_HOST);

        return in_array($host, self::ALLOWED_DOMAINS, true);
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isAllowedUrl(is_string($value) ? $value : null)) {
            $fail('The :attribute must be a valid domain.');
        }
    }
}
