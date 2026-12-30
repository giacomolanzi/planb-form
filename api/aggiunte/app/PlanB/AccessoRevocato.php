<?php

namespace App\PlanB;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chi non è superadmin e non appartiene più a nessun workspace non fa più nulla,
 * anche con una sessione o un token ancora validi.
 */
class AccessoRevocato
{
    public const string MESSAGGIO = 'Il tuo accesso non è più attivo. Chiedi un nuovo invito. / Your access has been removed. Ask for a new invite.';

    /** Il rifiuto, richiesto al contenitore: le prove ufficiali di OpnForm lo sostituiscono. */
    public static function revocato(User $utente): bool
    {
        return app(self::class)->nega($utente);
    }

    public function nega(User $utente): bool
    {
        return !$utente->admin && !$utente->workspaces()->exists();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $utente = $request->user('api') ?? $request->user('sanctum');

        if ($utente && !$request->routeIs('logout') && self::revocato($utente)) {
            return response()->json(['message' => self::MESSAGGIO], 401);
        }

        return $next($request);
    }
}
