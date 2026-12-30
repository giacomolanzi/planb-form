<?php

use App\Models\User;

/**
 * Il mondo delle nostre prove: un superadmin e due clienti, ognuno nel suo workspace.
 */
function scenario(): object
{
    config(['app.self_hosted' => true, 'opnform.admin_emails' => ['super@test.com']]);
    $t = test();
    $super = $t->createUser(['email' => 'super@test.com']);
    $adminA = $t->createUser(['email' => 'admin.a@test.com']);
    $adminB = $t->createUser(['email' => 'admin.b@test.com']);
    $wsA = $t->createUserWorkspace($adminA);
    $wsB = $t->createUserWorkspace($adminB);
    foreach ([$wsA, $wsB] as $ws) {
        $super->workspaces()->attach($ws->id, ['role' => User::ROLE_ADMIN]);
    }
    $formA = $t->createForm($adminA, $wsA);
    $formB = $t->createForm($adminB, $wsB);

    return (object) compact('super', 'adminA', 'wsA', 'adminB', 'wsB', 'formA', 'formB');
}
