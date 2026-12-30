<?php

use App\Enums\AccessTokenAbility;
use App\Service\Forms\SubmissionUrlService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/IsolamentoDati.php';

/** Tutto quello che è di B, riga per riga. */
function istantanea(object $s): array
{
    $form = DB::table('forms')->where('workspace_id', $s->wsB->id)->pluck('id');
    $integrazioni = DB::table('form_integrations')->whereIn('form_id', $form)->pluck('id');
    $righe = fn ($query) => $query->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    return [
        'workspace' => $righe(DB::table('workspaces')->where('id', $s->wsB->id)),
        'form' => $righe(DB::table('forms')->where('workspace_id', $s->wsB->id)),
        'risposte' => $righe(DB::table('form_submissions')->whereIn('form_id', $form)),
        'integrazioni' => $righe(DB::table('form_integrations')->whereIn('form_id', $form)),
        'eventi' => $righe(DB::table('form_integrations_events')->whereIn('integration_id', $integrazioni)),
        'pdf' => $righe(DB::table('pdf_templates')->whereIn('form_id', $form)),
        'membri' => DB::table('user_workspace')->where('workspace_id', $s->wsB->id)->orderBy('user_id')->get(['user_id', 'role'])->map(fn ($r) => (array) $r)->all(),
        'inviti' => $righe(DB::table('user_invites')->where('workspace_id', $s->wsB->id)),
        'token' => $righe(DB::table('personal_access_tokens')->where('tokenable_id', $s->adminB->id)),
        'account' => $righe(DB::table('oauth_providers')->where('user_id', $s->adminB->id)),
        'modelli' => $righe(DB::table('templates')->where('creator_id', $s->adminB->id)),
        'file' => Storage::allFiles(),
    ];
}

function richiesta(array $caso)
{
    return test()->json($caso[0], $caso[1], $caso[2] ?? []);
}

function conToken(object $utente): void
{
    test()->withToken($utente->createToken('tutto', array_column(AccessTokenAbility::cases(), 'value'))->plainTextToken);
}

function rottaAmmessaAiToken(string $metodo, string $url): bool
{
    $rotta = app('router')->getRoutes()->match(request()->create($url, $metodo));

    return str_starts_with($rotta->uri(), 'external/') || in_array($rotta->getName(), config('sanctum-routes.allowed'), true);
}

test('il proprietario ci arriva: la richiesta è quella giusta', function (string $chiave) {
    $s = mondoIsolamento();
    $caso = casiIsolamento()[$chiave]($s);
    if (($caso['proprietario'] ?? true) === false) {
        $this->markTestSkipped('nemmeno il proprietario ha qualcosa da ottenere');
    }
    if (isset($caso['jwt'])) {
        conToken($s->adminB);
    } else {
        $this->actingAs($s->adminB, 'api');
    }

    $risposta = richiesta($caso);
    $stato = $risposta->getStatusCode();
    $this->assertTrue($stato < 500 && !in_array($stato, [401, 403, 404]), "{$chiave}: {$stato}");
})->with(array_keys(casiIsolamento()));

test('dal browser il cliente A non tocca niente di B', function (string $chiave) {
    $s = mondoIsolamento();
    $caso = casiIsolamento()[$chiave]($s);
    $prima = istantanea($s);
    $this->actingAs($s->adminA, 'api');

    $risposta = richiesta($caso);

    expect($risposta->getStatusCode())->toBeIn($caso['jwt'] ?? [403, 404])
        ->and($risposta->getContent())->not->toContain('segreto B')
        ->and(istantanea($s))->toEqual($prima);
})->with(array_keys(casiIsolamento()));

test('con un token API il cliente A non tocca niente di B', function (string $chiave) {
    $s = mondoIsolamento();
    $caso = casiIsolamento()[$chiave]($s);
    $prima = istantanea($s);
    conToken($s->adminA);

    $risposta = richiesta($caso);

    expect($risposta->getStatusCode())->toBeIn($caso['token'] ?? (rottaAmmessaAiToken($caso[0], $caso[1]) ? [403, 404] : [401, 404]))
        ->and($risposta->getContent())->not->toContain('segreto B')
        ->and(istantanea($s))->toEqual($prima);
})->with(array_keys(casiIsolamento()));

// Percorsi incrociati: un pezzo del proprio workspace e uno di quello altrui.
function casiIncrociati(): array
{
    $a = fn ($s, $coda) => "/open/forms/{$s->formA->id}{$coda}";
    $wa = fn ($s, $coda) => "/open/workspaces/{$s->wsA->id}{$coda}";
    $uuid = fn ($r) => SubmissionUrlService::getSubmissionIdentifier($r);

    return [
        'statistiche di formB sotto wsA' => fn ($s) => ['GET', $wa($s, "/form-stats/{$s->formB->id}?date_from=2026-01-01&date_to=2026-01-31")],
        'dettagli di formB sotto wsA' => fn ($s) => ['GET', $wa($s, "/form-stats-details/{$s->formB->id}")],
        'riepilogo di formB sotto wsA' => fn ($s) => ['GET', $wa($s, "/form-summary/{$s->formB->id}")],
        'valori di formB sotto wsA' => fn ($s) => ['GET', $wa($s, "/form-summary/{$s->formB->id}/field/{$s->formB->properties[0]['id']}/values")],
        'risposta di B sotto formA, lettura' => fn ($s) => ['GET', $a($s, "/submissions/{$s->coseB->risposta->id}")],
        'risposta di B sotto formA, modifica' => fn ($s) => ['PUT', $a($s, "/submissions/{$s->coseB->risposta->id}"), ['data' => ['campo' => 'cambiato']]],
        'risposta di B sotto formA, cancellazione' => fn ($s) => ['DELETE', $a($s, "/submissions/{$s->coseB->risposta->id}")],
        'risposta di B sotto formA, cancellazione multipla' => fn ($s) => ['POST', $a($s, '/submissions/multi'), ['submissionIds' => [$s->coseB->risposta->id]]],
        'integrazione di B sotto formA, modifica' => fn ($s) => ['PUT', $a($s, "/integrations/{$s->coseB->integrazione->id}"), ['integration_id' => 'webhook', 'status' => 'active', 'data' => ['webhook_url' => 'https://1.1.1.1/altro']]],
        'integrazione di B sotto formA, cancellazione' => fn ($s) => ['DELETE', $a($s, "/integrations/{$s->coseB->integrazione->id}")],
        'eventi di B sotto formA' => fn ($s) => ['GET', $a($s, "/integrations/{$s->coseB->integrazione->id}/events")],
        'evento di B sotto integrazione di A' => fn ($s) => ['POST', $a($s, "/integrations/{$s->coseA->integrazione->id}/events/{$s->coseB->evento->id}/retry")],
        'modello PDF di B sotto formA, lettura' => fn ($s) => ['GET', $a($s, "/pdf-templates/{$s->coseB->pdf->id}")],
        'modello PDF di B sotto formA, scaricamento' => fn ($s) => ['GET', $a($s, "/pdf-templates/{$s->coseB->pdf->id}/download")],
        'modello PDF di B sotto formA, cancellazione' => fn ($s) => ['DELETE', $a($s, "/pdf-templates/{$s->coseB->pdf->id}")],
        'modello PDF di B sotto formA, anteprima firmata' => fn ($s) => ['GET', $a($s, "/pdf-templates/{$s->coseB->pdf->id}/preview/signed-url")],
        'risposta di B in un PDF di A' => fn ($s) => ['GET', $a($s, "/pdf-templates/{$s->coseA->pdf->id}/submissions/{$uuid($s->coseB->risposta)}/signed-url")],
        'versione di formB' => fn ($s) => ['POST', '/versions/' . $s->formB->versions()->firstOrFail()->version_id . '/restore'],
        'versioni di una risposta di B' => fn ($s) => ['GET', "/versions/submission/{$s->coseB->risposta->id}"],
        'formA spostato in wsB' => fn ($s) => ['POST', $a($s, "/workspace/{$s->wsB->id}")],
        'formB spostato in wsA' => fn ($s) => ['POST', "/open/forms/{$s->formB->id}/workspace/{$s->wsA->id}"],
        'PDF di A duplicato su formB' => fn ($s) => ['POST', $a($s, "/pdf-templates/{$s->coseA->pdf->id}/duplicate"), ['target_form_id' => $s->formB->id, 'name' => 'Copia']],
        'membro di B rimosso da wsA' => fn ($s) => ['DELETE', $wa($s, "/users/{$s->coseB->membro->id}/remove")],
        'ruolo di un membro di B cambiato da wsA' => fn ($s) => ['PUT', $wa($s, "/users/{$s->coseB->membro->id}/update-role"), ['role' => 'admin']],
        'invito di B annullato da wsA' => fn ($s) => ['DELETE', $wa($s, "/invites/{$s->coseB->invito->id}/cancel")],
        'invito di B rispedito da wsA' => fn ($s) => ['POST', $wa($s, "/invites/{$s->coseB->invito->id}/resend")],
    ];
}

test('i percorsi incrociati non passano', function (string $chiave) {
    $s = mondoIsolamento();
    $caso = casiIncrociati()[$chiave]($s);
    $prima = istantanea($s);
    $this->actingAs($s->adminA, 'api');

    $risposta = richiesta($caso);

    expect($risposta->getContent())->not->toContain('segreto B')
        ->and(istantanea($s))->toEqual($prima);
    // La cancellazione multipla ignora in silenzio le risposte di altri form: conta che restino.
    if (!str_contains($chiave, 'multipla')) {
        // L'invito altrui sotto il proprio workspace: OpnForm risponde 400 "non trovato".
        expect($risposta->getStatusCode())->toBeIn(str_starts_with($chiave, 'invito di B') ? [400, 403, 404] : [403, 404]);
    }
})->with(array_keys(casiIncrociati()));

test('gli elenchi di A non contengono niente di B', function () {
    $s = mondoIsolamento();
    $this->actingAs($s->adminA, 'api');

    foreach ([...array_values(elenchiIsolamento()), '/open/workspaces', '/open/providers', '/settings/tokens'] as $url) {
        $contenuto = $this->getJson($url)->assertStatus(200)->getContent();
        expect($contenuto)->not->toContain('Modulo B rivisto')->not->toContain('Studio B')
            ->not->toContain('admin.b@test.com')
            ->not->toContain($s->formB->slug);
    }
    $this->getJson('/open/workspaces')->assertJsonCount(1);
});

function rotteRiservate(): array
{
    return array_keys(array_filter(require __DIR__ . '/rotte.php', fn ($classe) => in_array($classe, ['superadmin', 'spenta'], true)));
}

test('le rotte del superadmin e quelle spente rifiutano un cliente', function (string $chiave) {
    $s = mondoIsolamento();
    $this->actingAs($s->adminA, 'api');
    [$metodo, $uri] = explode(' ', $chiave);

    // La validazione dei modelli viene prima della policy: serve un corpo valido.
    $corpo = $chiave === 'POST templates' ? [
        'name' => 'Nuovo modello', 'slug' => 'nuovo-modello', 'description' => 'd', 'short_description' => 's',
        'image_url' => 'https://1.1.1.1/a.png', 'form' => $s->coseA->modello->structure,
    ] : [];

    $stato = $this->json($metodo, '/' . preg_replace('/\{[^}]+\}/', '1', $uri), $corpo)->getStatusCode();

    $this->assertContains($stato, [401, 403, 404], "{$chiave}: {$stato}");
})->with(rotteRiservate());
