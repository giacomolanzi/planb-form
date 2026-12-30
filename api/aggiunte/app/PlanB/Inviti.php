<?php

namespace App\PlanB;

use App\Models\User;
use App\Models\UserInvite;
use App\Models\Workspace;
use Illuminate\Support\Facades\Mail;

/**
 * Inviti di un admin cliente: la risposta è sempre la stessa, così non rivela
 * quali indirizzi hanno già un account. Chi ha un account in un altro workspace
 * lo aggiunge solo il superadmin.
 */
class Inviti
{
    public const string RISPOSTA = 'Invitation sent.';

    /** La mail di invito parte solo verso chi non ha un account o non ha più nessun workspace. */
    public static function puoRicevere(string $email): bool
    {
        $utente = User::where('email', strtolower($email))->first();

        return !$utente || !$utente->workspaces()->exists();
    }

    public static function daAdminCliente(Workspace $workspace, string $email, string $ruolo): void
    {
        $giaMembro = $workspace->users()->where('users.email', $email)->exists();
        $giaInvitato = UserInvite::where('email', $email)
            ->where('workspace_id', $workspace->id)
            ->notExpired()
            ->pending()
            ->exists();
        if ($giaMembro || $giaInvitato) {
            return;
        }

        // UserInvite::sendEmail non spedisce nulla a chi non può ricevere.
        UserInvite::inviteUser($email, $ruolo, $workspace, now()->addDays(7));

        if (!self::puoRicevere($email) && config('opnform.admin_emails')) {
            Mail::to(config('opnform.admin_emails'))->send(new RichiestaAccesso($workspace, $email, $ruolo));
        }
    }

    /** L'account, rimasto senza workspace, che questa registrazione con invito riammette. */
    public static function daRiammettere(array $dati): ?User
    {
        $email = $dati['email'] ?? null;
        $token = $dati['invite_token'] ?? null;
        if (!is_string($email) || !is_string($token) || $token === '') {
            return null;
        }

        $email = strtolower($email);
        $invitoValido = UserInvite::where('email', $email)->where('token', $token)->pending()->notExpired()->exists();
        $utente = $invitoValido ? User::where('email', $email)->first() : null;

        return $utente && AccessoRevocato::revocato($utente) ? $utente : null;
    }
}
