<?php

namespace App\PlanB;

use App\Service\Security\PublicWebhookUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** L'SMTP di workspace non deve raggiungere la rete interna. */
class HostSmtpPubblico implements ValidationRule
{
    public const array PORTE = [25, 465, 587, 2525];

    public static function hostPubblico(string $host): bool
    {
        // Solo un nome o un indirizzo: niente schema, porta, percorso o credenziali.
        if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            return false;
        }

        try {
            PublicWebhookUrl::assertPublicOnly('https://' . $host);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    public static function accettabile(string $host, int|string $porta): bool
    {
        return in_array((int) $porta, self::PORTE, true) && self::hostPubblico($host);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $value !== '' && !self::hostPubblico($value)) {
            $fail('The SMTP host must be a public mail server.');
        }
    }
}
