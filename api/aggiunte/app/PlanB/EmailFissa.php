<?php

namespace App\PlanB;

use App\Models\User;

/**
 * Il cambio email non è verificato: un cliente potrebbe prendersi l'indirizzo di un
 * altro e ricevere l'accesso al suo workspace quando il superadmin lo aggiunge.
 */
class EmailFissa
{
    public const string MESSAGGIO = 'Ask the service administrator to change your email address.';

    public function blocca(User $utente): bool
    {
        return !$utente->admin;
    }
}
