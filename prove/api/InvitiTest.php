<?php

use App\Mail\UserInvitationEmail;
use App\Models\User;
use App\Models\UserInvite;
use App\PlanB\RichiestaAccesso;
use Illuminate\Support\Facades\Mail;

require_once __DIR__ . '/Scenario.php';

beforeEach(fn () => Mail::fake());

const INVIATO = ['type' => 'success', 'message' => 'Invitation sent.'];

function invita(object $ws, string $email, string $ruolo = 'user')
{
    return test()->postJson("/open/workspaces/{$ws->id}/users/add", ['email' => $email, 'role' => $ruolo]);
}

function registra(array $dati)
{
    app('auth')->forgetGuards();

    return test()->postJson('/register', $dati + [
        'name' => 'Persona',
        'password' => 'Nuova@Password1',
        'password_confirmation' => 'Nuova@Password1',
        'hear_about_us' => 'invito',
    ]);
}

test('l\'invito non rivela se l\'indirizzo ha già un account', function () {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');

    $nuovo = invita($s->wsA, 'nuovo@planbprova.it')->assertStatus(200);
    $altrove = invita($s->wsA, $s->adminB->email)->assertStatus(200);

    expect($nuovo->json())->toBe(INVIATO)->and($altrove->json())->toBe(INVIATO);
    $inviti = collect($this->getJson("/open/workspaces/{$s->wsA->id}/invites")->assertSuccessful()->json());
    expect($inviti->pluck('status', 'email')->all())
        ->toEqual(['nuovo@planbprova.it' => 'pending', $s->adminB->email => 'pending'])
        ->and(array_keys($inviti[0]))->toBe(array_keys($inviti[1]));
    Mail::assertQueued(UserInvitationEmail::class, 1);
    Mail::assertQueued(UserInvitationEmail::class, fn ($m) => $m->hasTo('nuovo@planbprova.it'));
    Mail::assertQueued(RichiestaAccesso::class, fn ($m) => $m->hasTo('super@test.com'));
    Mail::assertQueued(RichiestaAccesso::class, 1);
    expect($s->wsA->users()->whereKey($s->adminB->id)->exists())->toBeFalse();
});

test('invitare due volte o un membro dà la stessa risposta', function () {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, 'nuovo@planbprova.it')->assertStatus(200);

    expect(invita($s->wsA, 'Nuovo@planbprova.it')->assertStatus(200)->json())->toBe(INVIATO)
        ->and(invita($s->wsA, $s->adminA->email, 'readonly')->assertStatus(200)->json())->toBe(INVIATO)
        ->and(UserInvite::count())->toBe(1)
        ->and($s->wsA->users()->withPivot('role')->whereKey($s->adminA->id)->first()->pivot->role)->toBe('admin');
    Mail::assertQueued(UserInvitationEmail::class, 1);
});

test('il reinvio a chi ha un account altrove non manda mail', function () {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, 'nuovo@planbprova.it');
    invita($s->wsA, $s->adminB->email);
    [$nuovo, $altrove] = [UserInvite::where('email', 'nuovo@planbprova.it')->first(), UserInvite::where('email', $s->adminB->email)->first()];

    $primo = $this->postJson("/open/workspaces/{$s->wsA->id}/invites/{$nuovo->id}/resend")->assertStatus(200);
    $secondo = $this->postJson("/open/workspaces/{$s->wsA->id}/invites/{$altrove->id}/resend")->assertStatus(200);

    expect($secondo->json())->toBe($primo->json());
    Mail::assertQueued(UserInvitationEmail::class, 2);
    Mail::assertNotQueued(UserInvitationEmail::class, fn ($m) => $m->hasTo($s->adminB->email));
});

test('il superadmin aggiunge subito un account esistente e toglie l\'invito in attesa', function () {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, $s->adminB->email);

    $this->actingAs($s->super, 'api');
    invita($s->wsA, $s->adminB->email)->assertSuccessful();

    expect($s->wsA->users()->whereKey($s->adminB->id)->exists())->toBeTrue()
        ->and(UserInvite::where('email', $s->adminB->email)->pending()->count())->toBe(0);
});

test('chi è stato rimosso rientra con un nuovo invito', function () {
    $s = scenario();
    $rimosso = $this->createUser(['email' => 'rimosso@planbprova.it']);
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, $rimosso->email)->assertStatus(200);
    Mail::assertQueued(UserInvitationEmail::class, fn ($m) => $m->hasTo($rimosso->email));
    $invito = UserInvite::where('email', $rimosso->email)->firstOrFail();

    $token = registra(['email' => $rimosso->email, 'invite_token' => $invito->token])->assertStatus(200)->json('token');

    expect($token)->not->toBeEmpty()
        ->and(User::where('email', $rimosso->email)->pluck('id')->all())->toBe([$rimosso->id])
        ->and($s->wsA->users()->whereKey($rimosso->id)->exists())->toBeTrue()
        ->and(\Illuminate\Support\Facades\Hash::check('Nuova@Password1', $rimosso->fresh()->password))->toBeTrue()
        ->and($invito->fresh()->status)->toBe('accepted');
});

test('con la verifica in due passaggi il rientro non apre la sessione', function () {
    $s = scenario();
    $rimosso = $this->createUser(['email' => 'rimosso@planbprova.it']);
    $rimosso->createTwoFactorAuth();
    $rimosso->enableTwoFactorAuth();
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, $rimosso->email);
    $invito = UserInvite::where('email', $rimosso->email)->firstOrFail();

    registra(['email' => $rimosso->email, 'invite_token' => $invito->token])
        ->assertStatus(422)
        ->assertJsonMissingPath('token')
        ->assertJson(['message' => 'Your access has been restored. Sign in with your new password.']);
    expect($s->wsA->users()->whereKey($rimosso->id)->exists())->toBeTrue();
});

test('un invito non cambia la password di chi ha ancora un workspace', function () {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, $s->adminB->email);
    $invito = UserInvite::where('email', $s->adminB->email)->firstOrFail();
    $prima = $s->adminB->fresh()->password;

    registra(['email' => $s->adminB->email, 'invite_token' => $invito->token])->assertStatus(422);

    expect($s->adminB->fresh()->password)->toBe($prima);
});

test('un invito scaduto non riammette', function () {
    $s = scenario();
    $rimosso = $this->createUser(['email' => 'rimosso@planbprova.it']);
    $this->actingAs($s->adminA, 'api');
    invita($s->wsA, $rimosso->email);
    $invito = UserInvite::where('email', $rimosso->email)->firstOrFail();
    $invito->update(['valid_until' => now()->subDay()]);
    $prima = $rimosso->fresh()->password;

    expect(registra(['email' => $rimosso->email, 'invite_token' => $invito->token])->status())->toBeGreaterThanOrEqual(400);
    expect($rimosso->fresh()->password)->toBe($prima)
        ->and($s->wsA->users()->whereKey($rimosso->id)->exists())->toBeFalse();
});

test('l\'indirizzo del superadmin non si può prendere', function () {
    $s = scenario();
    $s->adminA->update(['password' => bcrypt('Abcd@1234')]);

    $this->actingAs($s->adminA, 'api');
    $this->patchJson('/settings/profile', ['name' => 'A', 'email' => 'Super@test.com', 'current_password' => 'Abcd@1234'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
    invita($s->wsA, 'super@test.com')->assertStatus(422)->assertJsonValidationErrors('email');
    $this->actingAs($s->super, 'api');
    invita($s->wsA, 'SUPER@test.com')->assertStatus(422);
    $this->patchJson('/settings/profile', ['name' => 'Giacomo', 'email' => 'super@test.com'])->assertSuccessful();

    config(['opnform.admin_emails' => ['altro@planbprova.it']]);
    $invito = UserInvite::inviteUser('altro@planbprova.it', 'user', $s->wsA);
    $errore = registra(['email' => 'altro@planbprova.it', 'invite_token' => $invito->token])
        ->assertStatus(422)->json('errors.email.0');
    expect($errore)->toBe('This email address is reserved.')
        ->and(User::where('email', 'altro@planbprova.it')->exists())->toBeFalse();
});

test('un accesso esterno non crea un utente con l\'indirizzo riservato', function () {
    scenario();
    config(['opnform.admin_emails' => ['riservato@planbprova.it']]);

    expect(fn () => app(\App\Service\OAuth\OAuthUserService::class)->findOrCreateUser(
        ['name' => 'X', 'email' => 'Riservato@planbprova.it', 'provider_user_id' => '1'],
        \App\Integrations\OAuth\OAuthProviderService::Google,
    ))->toThrow(\Illuminate\Http\Exceptions\HttpResponseException::class);
    expect(User::where('email', 'riservato@planbprova.it')->exists())->toBeFalse();
});

test('con il database vuoto il superadmin si registra', function () {
    config(['app.self_hosted' => true, 'opnform.admin_emails' => ['super@planbprova.it']]);

    registra(['email' => 'super@planbprova.it'])->assertSuccessful();

    expect(User::where('email', 'super@planbprova.it')->firstOrFail()->admin)->toBeTrue();
});

test('senza ADMIN_EMAILS l\'invito di chi è altrove non va in errore', function () {
    $s = scenario();
    config(['opnform.admin_emails' => []]);
    Mail::swap(new \Illuminate\Mail\MailManager(app()));
    $this->actingAs($s->adminA, 'api');

    expect(invita($s->wsA, $s->adminB->email)->assertStatus(200)->json())->toBe(INVIATO);
});
