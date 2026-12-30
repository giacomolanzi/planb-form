<?php

use App\Models\Forms\Form;
use App\Models\Forms\FormSubmission;
use App\Models\User;
use App\Models\UserWorkspace;
use App\Models\Workspace;

require_once __DIR__ . '/Scenario.php';

const MESSAGGIO_REVOCATO = 'Il tuo accesso non è più attivo. Chiedi un nuovo invito. / Your access has been removed. Ask for a new invite.';

/** Ogni richiesta della prova ripartendo senza utente già riconosciuto. */
function nuovaRichiesta(): void
{
    app('auth')->forgetGuards();
    app('tymon.jwt')->unsetToken();
    test()->flushHeaders();
}

test('rimuovere dall\'ultimo workspace non ne crea uno nuovo', function () {
    $s = scenario();
    $prima = Workspace::count();

    $this->actingAs($s->super, 'api');
    $this->deleteJson("/open/workspaces/{$s->wsB->id}/users/{$s->adminB->id}/remove")->assertSuccessful();

    expect($s->adminB->workspaces()->count())->toBe(0)
        ->and(Workspace::count())->toBe($prima);
});

test('cancellare l\'appartenenza non crea un workspace nuovo', function () {
    $s = scenario();
    $prima = Workspace::count();

    UserWorkspace::where('user_id', $s->adminB->id)->firstOrFail()->delete();

    expect($s->adminB->workspaces()->count())->toBe(0)
        ->and(Workspace::count())->toBe($prima);
});

test('chi è rimosso viene rifiutato con la sessione e con il token ancora validi', function () {
    $s = scenario();
    $s->adminB->update(['password' => bcrypt('Abcd@1234')]);
    $token = $s->adminB->createToken('prova', ['forms-read', 'workspaces-read'])->plainTextToken;
    $jwt = $this->postJson('/login', ['email' => $s->adminB->email, 'password' => 'Abcd@1234'])
        ->assertSuccessful()->json('token');

    nuovaRichiesta();
    $this->withToken($jwt)->getJson('/user')->assertSuccessful();
    nuovaRichiesta();
    $this->withToken($token)->getJson('/open/forms')->assertSuccessful();

    $s->adminB->workspaces()->detach();

    nuovaRichiesta();
    $this->withToken($jwt)->getJson('/user')->assertStatus(401)->assertJson(['message' => MESSAGGIO_REVOCATO]);
    nuovaRichiesta();
    $this->withToken($token)->getJson('/open/forms')->assertStatus(401)->assertJson(['message' => MESSAGGIO_REVOCATO]);
    nuovaRichiesta();
    $this->withToken($token)->getJson('/external/zapier/workspaces')->assertStatus(401);

    nuovaRichiesta();
    $this->postJson('/login', ['email' => $s->adminB->email, 'password' => 'Abcd@1234'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email' => MESSAGGIO_REVOCATO]);

    nuovaRichiesta();
    $this->withToken($jwt)->postJson('/logout')->assertSuccessful();
});

test('il superadmin senza workspace entra lo stesso', function () {
    config(['app.self_hosted' => true, 'opnform.admin_emails' => ['super@test.com']]);
    $super = $this->createUser(['email' => 'super@test.com']);

    $this->actingAs($super, 'api');
    $this->getJson('/user')->assertSuccessful();
});

test('cancellare l\'account lascia i form nei workspace condivisi', function () {
    $s = scenario();
    $collega = $this->createUser(['email' => 'collega@test.com']);
    $collega->workspaces()->attach($s->wsA->id, ['role' => User::ROLE_USER]);
    $form = $this->createForm($collega, $s->wsA);
    $nelCestino = $this->createForm($collega, $s->wsA);
    $nelCestino->delete();
    $risposta = $form->submissions()->create(['data' => []]);

    $this->actingAs($collega, 'api');
    $this->deleteJson('/user')->assertSuccessful();

    expect(User::find($collega->id))->toBeNull()
        ->and(Form::find($form->id)?->creator_id)->toBe($s->super->id)
        ->and(Form::withTrashed()->find($nelCestino->id)?->creator_id)->toBe($s->super->id)
        ->and(FormSubmission::find($risposta->id))->not->toBeNull();
});

test('senza superadmin il form passa a un altro admin, poi a un altro membro', function (string $ruolo) {
    config(['app.self_hosted' => true]);
    $autore = $this->createUser(['email' => 'autore@test.com']);
    $ws = $this->createUserWorkspace($autore);
    $lettore = $this->createUser(['email' => 'lettore@test.com']);
    $lettore->workspaces()->attach($ws->id, ['role' => User::ROLE_READONLY]);
    $erede = $this->createUser(['email' => 'erede@test.com']);
    $erede->workspaces()->attach($ws->id, ['role' => $ruolo]);
    if ($ruolo === User::ROLE_USER) {
        $lettore->workspaces()->detach($ws->id);
    }
    $form = $this->createForm($autore, $ws);

    $autore->delete();

    expect(Form::find($form->id)?->creator_id)->toBe($erede->id);
})->with([User::ROLE_ADMIN, User::ROLE_USER]);

test('l\'unico membro che cancella l\'account porta via il suo workspace', function () {
    config(['app.self_hosted' => true]);
    $solo = $this->createUser();
    $ws = $this->createUserWorkspace($solo);
    $this->createForm($solo, $ws);

    $solo->delete();

    expect(Workspace::find($ws->id))->toBeNull();
});
