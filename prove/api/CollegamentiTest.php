<?php

use App\Events\Forms\FormSubmitted;
use App\Models\Integration\FormIntegration;
use App\Models\OAuthProvider;
use App\Notifications\Forms\FormEmailNotification;

require_once __DIR__ . '/Scenario.php';

function integrazione(object $form, string $tipo, array $dati = [], array $altro = [])
{
    return test()->postJson("/open/forms/{$form->id}/integrations", $altro + [
        'integration_id' => $tipo,
        'status' => 'active',
        'data' => $dati,
    ]);
}

function datiWebhook(): array
{
    return ['webhook_url' => 'https://1.1.1.1/hook'];
}

function datiEmail(array $altro = []): array
{
    return $altro + [
        'send_to' => 'dest@planbprova.it',
        'sender_name' => 'Studio',
        'subject' => 'Nuova risposta',
        'email_content' => 'Ciao',
    ];
}

test('un admin cliente non crea collegamenti diversi da email e webhook', function (string $tipo) {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');

    integrazione($s->formA, $tipo, ['webhook_url' => 'https://1.1.1.1/hook'])->assertStatus(403);

    expect(FormIntegration::count())->toBe(0);
})->with(['slack', 'discord', 'telegram', 'google_sheets', 'n8n', 'make', 'pabbly', 'albato', 'activepieces', 'zapier']);

test('un admin cliente crea email e webhook', function () {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');

    integrazione($s->formA, 'email', datiEmail())->assertSuccessful();
    integrazione($s->formA, 'webhook', datiWebhook())->assertSuccessful();

    expect(FormIntegration::count())->toBe(2);
});

test('un collegamento del superadmin si vede ma non si tocca', function () {
    $s = scenario();
    $this->actingAs($s->super, 'api');
    integrazione($s->formA, 'slack', ['slack_webhook_url' => 'https://hooks.slack.com/services/x'])->assertSuccessful();
    $slack = FormIntegration::firstOrFail();
    $base = "/open/forms/{$s->formA->id}/integrations";

    $this->actingAs($s->adminA, 'api');
    $this->getJson($base)->assertStatus(200)->assertJsonCount(1);
    $this->putJson("{$base}/{$slack->id}", ['integration_id' => 'webhook', 'status' => 'active', 'data' => datiWebhook()])
        ->assertStatus(403);
    $this->deleteJson("{$base}/{$slack->id}")->assertStatus(403);
    $this->postJson("{$base}/{$slack->id}/events/1/retry")->assertStatus(403);
    expect($slack->fresh())->not->toBeNull()->and($slack->fresh()->integration_id)->toBe('slack');

    integrazione($s->formA, 'webhook', datiWebhook())->assertSuccessful();
    $webhook = FormIntegration::where('integration_id', 'webhook')->firstOrFail();
    $this->putJson("{$base}/{$webhook->id}", [
        'integration_id' => 'slack', 'status' => 'active', 'data' => ['slack_webhook_url' => 'https://hooks.slack.com/services/y'],
    ])->assertStatus(403);
    expect($webhook->fresh()->integration_id)->toBe('webhook');
});

test('rotte riservate al superadmin', function (string $metodo, string $uri) {
    $s = scenario();
    $uri = str_replace('{ws}', (string) $s->wsA->id, $uri);

    $this->actingAs($s->adminA, 'api');
    $this->json($metodo, $uri, ['form_id' => $s->formA->id, 'hookUrl' => 'https://1.1.1.1/hook'])->assertStatus(403);
})->with([
    ['POST', '/open/forms/webhooks/zapier'],
    ['DELETE', '/open/forms/webhooks/zapier/1'],
    ['GET', '/open/workspaces/{ws}/custom-domains/verification?domain=a.example.com'],
    ['PUT', '/open/workspaces/{ws}/custom-domains'],
    ['POST', '/forms/ai/generate'],
    ['POST', '/forms/ai/generate-fields'],
    ['POST', '/forms/ai/generate-formula'],
    ['POST', '/oauth/connect/google'],
    ['POST', '/oauth/google/callback'],
    ['POST', '/oauth/widget-callback/telegram'],
]);

test('l\'intelligenza artificiale non è aperta agli ospiti', function () {
    scenario();

    $this->postJson('/forms/ai/generate', ['form_prompt' => 'un form di contatto'])->assertStatus(403);
});

test('un token API cliente non crea collegamenti Zapier', function () {
    $s = scenario();
    $token = $s->adminA->createToken('prova', ['manage-integrations'])->plainTextToken;

    $this->withToken($token)
        ->postJson('/external/zapier/webhook', ['form_id' => $s->formA->id, 'hookUrl' => 'https://1.1.1.1/hook'])
        ->assertStatus(403);
    expect(FormIntegration::count())->toBe(0);
});

test('l\'SSO è spento per tutti', function (string $metodo, string $uri) {
    $s = scenario();
    $uri = str_replace('{ws}', (string) $s->wsA->id, $uri);

    $this->actingAs($s->super, 'api');
    // Con un id inesistente il 404 arriva dal binding, prima del nostro controllo.
    $stato = $this->json($metodo, $uri, ['email' => 'x@planbprova.it'])->status();
    expect($stato)->toBe(str_ends_with($uri, '/1') ? 404 : 403);
})->with([
    ['GET', '/open/workspaces/{ws}/oidc-connections'],
    ['POST', '/open/workspaces/{ws}/oidc-connections'],
    ['GET', '/open/workspaces/{ws}/oidc-connections/1'],
    ['PATCH', '/open/workspaces/{ws}/oidc-connections/1'],
    ['DELETE', '/open/workspaces/{ws}/oidc-connections/1'],
    ['POST', '/auth/oidc/link'],
]);

test('l\'SSO è spento anche per chi non è entrato', function (string $metodo, string $uri) {
    scenario();

    $this->json($metodo, $uri, ['email' => 'x@planbprova.it'])->assertStatus(403);
})->with([
    ['POST', '/auth/oidc/options'],
    ['POST', '/auth/prova/redirect'],
    ['GET', '/auth/prova/callback'],
]);

test('nelle integrazioni si usano solo i propri account collegati', function () {
    $s = scenario();
    $account = OAuthProvider::factory()->create(['user_id' => $s->super->id]);
    $this->actingAs($s->adminA, 'api');

    integrazione($s->formA, 'email', datiEmail(), ['oauth_id' => $account->id])
        ->assertStatus(422)->assertJsonValidationErrors('oauth_id');

    $this->actingAs($s->super, 'api');
    integrazione($s->formA, 'email', datiEmail(), ['oauth_id' => $account->id])->assertSuccessful();
});

function smtp(array $altro = []): array
{
    return $altro + [
        'host' => '1.1.1.1', 'port' => 587, 'encryption' => 'tls',
        'username' => 'utente', 'password' => 'segreta', 'sender_address' => 'studio@planbprova.it',
    ];
}

test('l\'SMTP di workspace accetta solo host pubblici e porte della posta', function (array $valori, int $stato) {
    $s = scenario();
    $this->actingAs($s->adminA, 'api');

    $this->putJson("/open/workspaces/{$s->wsA->id}/email-settings", smtp($valori))->assertStatus($stato);
})->with([
    [['host' => 'db'], 422],
    [['host' => '127.0.0.1'], 422],
    [['host' => '10.0.0.1'], 422],
    [['host' => '169.254.169.254'], 422],
    [['host' => '1.1.1.1:25'], 422],
    [['port' => 80], 422],
    [[], 200],
]);

function mail_di(object $s, array $smtp, array $integrazione)
{
    $s->wsA->update(['settings' => ['email_settings' => $smtp]]);
    $notifica = new FormEmailNotification(new FormSubmitted($s->formA->fresh(), []), (object) datiEmail($integrazione));

    return $notifica->toMail(null);
}

test('un SMTP salvato con un host privato non viene usato', function () {
    $s = scenario();

    expect(fn () => mail_di($s, smtp(['host' => '127.0.0.1']), []))->toThrow(RuntimeException::class);
    expect(config('mail.mailers.custom_smtp.host'))->not->toBe('127.0.0.1');
});

test('il mittente si sceglie solo con un SMTP proprio', function () {
    $s = scenario();
    $scelto = ['sender_email' => 'finto@altrove.it'];

    expect(mail_di($s, [], $scelto)->from[0])->toBe(config('mail.from.address'))
        ->and(mail_di($s, ['sender_address' => 'finto@altrove.it'], $scelto)->from[0])->toBe(config('mail.from.address'))
        ->and(mail_di($s, smtp(['sender_address' => null]), $scelto)->from[0])->toBe('finto@altrove.it')
        ->and(mail_di($s, smtp(), $scelto)->from[0])->toBe('studio@planbprova.it');
});
