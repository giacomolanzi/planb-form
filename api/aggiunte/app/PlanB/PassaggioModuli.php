<?php

namespace App\PlanB;

use App\Models\Forms\Form;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * forms.creator_id cancella a cascata: prima di cancellare un account, i suoi form
 * nei workspace con altri membri passano a uno di loro. Lo stesso quando qualcuno
 * lascia un workspace: non deve restare intestatario di form che non vede più.
 */
class PassaggioModuli
{
    public static function prima(User $utente): void
    {
        $workspaceIds = Form::withTrashed()->where('creator_id', $utente->id)->distinct()->pluck('workspace_id');

        foreach (Workspace::whereIn('id', $workspaceIds)->get() as $workspace) {
            self::daWorkspace($utente, $workspace);
        }
    }

    public static function daWorkspace(User $utente, Workspace $workspace): void
    {
        $altri = $workspace->users()->withPivot('role')->where('users.id', '!=', $utente->id)->orderBy('users.id')->get();
        $erede = $altri->first(fn (User $membro) => $membro->admin)
            ?? $altri->first(fn (User $membro) => $membro->pivot->role === User::ROLE_ADMIN)
            ?? $altri->first();

        if ($erede) {
            // Aggiornamento diretto: sul form non deve partire nessun evento.
            DB::table('forms')
                ->where('workspace_id', $workspace->id)
                ->where('creator_id', $utente->id)
                ->update(['creator_id' => $erede->id]);
        }
    }
}
