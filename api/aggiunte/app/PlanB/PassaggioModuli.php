<?php

namespace App\PlanB;

use App\Models\Forms\Form;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * forms.creator_id cancella a cascata: prima di cancellare un account, i suoi form
 * nei workspace con altri membri passano a uno di loro.
 */
class PassaggioModuli
{
    public static function prima(User $utente): void
    {
        $perWorkspace = Form::withTrashed()->where('creator_id', $utente->id)->pluck('workspace_id', 'id');

        foreach (Workspace::whereIn('id', $perWorkspace->unique()->values())->get() as $workspace) {
            $altri = $workspace->users()->withPivot('role')->where('users.id', '!=', $utente->id)->orderBy('users.id')->get();
            $erede = $altri->first(fn (User $membro) => $membro->admin)
                ?? $altri->first(fn (User $membro) => $membro->pivot->role === User::ROLE_ADMIN)
                ?? $altri->first();

            if ($erede) {
                // Aggiornamento diretto: sul form non deve partire nessun evento.
                DB::table('forms')
                    ->whereIn('id', $perWorkspace->filter(fn ($id) => $id === $workspace->id)->keys())
                    ->update(['creator_id' => $erede->id]);
            }
        }
    }
}
