<?php

namespace App\PlanB;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Avviso al superadmin: un admin cliente ha invitato chi ha già un account altrove. */
class RichiestaAccesso extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Workspace $workspace, public string $email, public string $ruolo)
    {
    }

    public function build(): static
    {
        return $this
            ->subject('Access request for workspace ' . $this->workspace->name)
            ->html('<p>' . e($this->email) . ' already has an account and was invited to the workspace «'
                . e($this->workspace->name) . '» with role «' . e($this->ruolo) . '».</p>'
                . '<p>No email was sent to them. To give access, add the address from the workspace members.</p>');
    }
}
