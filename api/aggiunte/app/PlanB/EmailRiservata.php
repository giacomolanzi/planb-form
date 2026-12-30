<?php

namespace App\PlanB;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Nessuno può prendere un indirizzo di ADMIN_EMAILS: darebbe i poteri di superadmin. */
class EmailRiservata implements ValidationRule
{
    public const string MESSAGGIO = 'This email address is reserved.';

    public static function riservata(string $email): bool
    {
        return in_array(strtolower(trim($email)), config('opnform.admin_emails'), true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::riservata($value)) {
            $fail(self::MESSAGGIO);
        }
    }
}
