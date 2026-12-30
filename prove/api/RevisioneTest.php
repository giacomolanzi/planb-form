<?php

use App\Models\Forms\Form;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use App\Models\User;

require_once __DIR__ . '/Scenario.php';

function cambiaEmail(object $utente, string $email, ?string $nome = null)
{
    test()->actingAs($utente, 'api');

    return test()->patchJson('/settings/profile', [
        'name' => $nome ?? $utente->name,
        'email' => $email,
        'current_password' => 'Abcd@1234',
    ]);
}

test('un cliente non cambia la propria email: occuperebbe l\'indirizzo di un altro', function () {
    $s = scenario();
    $s->adminA->update(['password' => bcrypt('Abcd@1234')]);
    $prima = $s->adminA->email;

    cambiaEmail($s->adminA, 'futuro.cliente@test.com')->assertStatus(422)->assertJsonValidationErrors(['email']);
    expect($s->adminA->fresh()->email)->toBe($prima);

    cambiaEmail($s->adminA, strtoupper($prima), 'Nome nuovo')->assertSuccessful();
    expect($s->adminA->fresh()->name)->toBe('Nome nuovo');
});

test('il superadmin cambia la propria email', function () {
    $s = scenario();
    $s->super->update(['password' => bcrypt('Abcd@1234')]);
    config(['opnform.admin_emails' => ['super@test.com', 'super.nuovo@test.com']]);

    cambiaEmail($s->super, 'altro@test.com')->assertSuccessful();
    expect($s->super->fresh()->email)->toBe('altro@test.com');
});

test('un cliente non legge i dati dei collegamenti del superadmin', function () {
    $s = scenario();
    $segreto = 'https://hooks.slack.com/services/SEGRETO';
    $slack = FormIntegration::create([
        'form_id' => $s->formA->id,
        'integration_id' => 'slack',
        'status' => 'active',
        'data' => ['slack_webhook_url' => $segreto],
    ]);
    FormIntegrationsEvent::create([
        'integration_id' => $slack->id,
        'status' => 'success',
        'data' => ['url' => $segreto],
    ]);
    $base = "/open/forms/{$s->formA->id}/integrations";

    $this->actingAs($s->adminA, 'api');
    $risposta = $this->getJson($base)->assertSuccessful()->assertJsonCount(1);
    expect($risposta->getContent())->not->toContain('SEGRETO')
        ->and($risposta->json('0.integration_id'))->toBe('slack')
        ->and($risposta->json('0.provider'))->toBeNull();
    $this->getJson("{$base}/{$slack->id}/events")->assertStatus(403);

    $this->actingAs($s->super, 'api');
    expect($this->getJson($base)->assertSuccessful()->json('0.data.slack_webhook_url'))->toBe($segreto);
    $this->getJson("{$base}/{$slack->id}/events")->assertSuccessful();
});

test('un cliente legge i dati di email e webhook', function () {
    $s = scenario();
    $webhook = FormIntegration::create([
        'form_id' => $s->formA->id,
        'integration_id' => 'webhook',
        'status' => 'active',
        'data' => ['webhook_url' => 'https://1.1.1.1/hook'],
    ]);
    $base = "/open/forms/{$s->formA->id}/integrations";

    $this->actingAs($s->adminA, 'api');
    expect($this->getJson($base)->assertSuccessful()->json('0.data.webhook_url'))->toBe('https://1.1.1.1/hook');
    $this->getJson("{$base}/{$webhook->id}/events")->assertSuccessful();
});

test('i form di chi è rimosso o esce passano al superadmin', function (string $modo) {
    $s = scenario();
    $membro = $this->createUser(['email' => 'membro@test.com']);
    $s->wsA->users()->attach($membro, ['role' => User::ROLE_USER]);
    $s->wsB->users()->attach($membro, ['role' => User::ROLE_USER]);
    $suoA = $this->createForm($membro, $s->wsA);
    $suoB = $this->createForm($membro, $s->wsB);
    $cestinato = $this->createForm($membro, $s->wsA);
    $cestinato->delete();

    if ($modo === 'rimosso') {
        $this->actingAs($s->adminA, 'api');
        $this->deleteJson("/open/workspaces/{$s->wsA->id}/users/{$membro->id}/remove")->assertSuccessful();
    } else {
        $this->actingAs($membro, 'api');
        $this->postJson("/open/workspaces/{$s->wsA->id}/leave")->assertSuccessful();
    }

    expect($suoA->fresh()->creator_id)->toBe($s->super->id)
        ->and(Form::withTrashed()->find($cestinato->id)->creator_id)->toBe($s->super->id)
        ->and($suoB->fresh()->creator_id)->toBe($membro->id);
})->with(['rimosso', 'esce']);
