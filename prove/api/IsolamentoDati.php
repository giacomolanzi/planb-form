<?php

use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use App\Models\OAuthProvider;
use App\Models\PdfTemplate;
use App\Models\Template;
use App\Models\UserInvite;
use App\Service\Forms\SubmissionUrlService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__ . '/Scenario.php';

/** Lo scenario, con un oggetto di ogni tipo nel workspace di A e in quello di B. */
function mondoIsolamento(): object
{
    Storage::fake();
    $s = scenario();
    foreach (['A', 'B'] as $l) {
        $admin = $s->{"admin{$l}"};
        $form = $s->{"form{$l}"};
        $ws = $s->{"ws{$l}"};
        $ws->update(['name' => "Studio {$l}"]);

        $risposta = $form->submissions()->create(['data' => ['campo' => "segreto {$l}"]]);
        $integrazione = FormIntegration::create([
            'form_id' => $form->id,
            'integration_id' => 'webhook',
            'status' => 'active',
            'data' => ['webhook_url' => 'https://1.1.1.1/hook'],
        ]);
        $evento = FormIntegrationsEvent::create(['integration_id' => $integrazione->id, 'status' => 'error', 'data' => []]);
        $percorso = "pdf-templates/{$form->id}/{$l}.pdf";
        Storage::put($percorso, '%PDF-1.4');
        $pdf = PdfTemplate::create([
            'form_id' => $form->id,
            'name' => "Modello {$l}",
            'filename' => "{$l}.pdf",
            'original_filename' => "{$l}.pdf",
            'file_path' => $percorso,
            'file_size' => 8,
            'page_count' => 1,
            'page_manifest' => [],
            'zone_mappings' => [],
        ]);
        // fresh(): come in una richiesta vera, la versione non si porta dietro attributi calcolati.
        $form->fresh()->update(['title' => "Modulo {$l} rivisto"]);

        $membro = test()->createUser(['email' => 'membro.' . strtolower($l) . '@test.com']);
        $membro->workspaces()->attach($ws->id, ['role' => 'user']);
        $invito = UserInvite::create([
            'email' => 'invitato.' . strtolower($l) . '@test.com',
            'workspace_id' => $ws->id,
            'role' => 'user',
            'token' => Str::random(40),
            'status' => 'pending',
            'valid_until' => now()->addWeek(),
        ]);
        $token = $admin->createToken('suo', ['forms-read'])->accessToken;
        $account = OAuthProvider::factory()->create(['user_id' => $admin->id]);
        $modello = Template::create([
            'name' => "Modello di form {$l}",
            'slug' => 'modello-' . strtolower($l),
            'description' => 'd',
            'short_description' => 's',
            'image_url' => 'https://1.1.1.1/a.png',
            'structure' => $form->only(['title', 'properties']),
            'questions' => [],
            'publicly_listed' => false,
            'industries' => [],
            'types' => [],
            'related_templates' => [],
        ]);
        $modello->creator_id = $admin->id;
        $modello->save();

        $s->{"cose{$l}"} = (object) compact('risposta', 'integrazione', 'evento', 'pdf', 'membro', 'invito', 'token', 'account', 'modello');
    }

    return $s;
}

/** Rotte senza parametri che elencano dati di workspace: l'elenco di A non deve contenere niente di B. */
function elenchiIsolamento(): array
{
    return ['GET open/forms' => '/open/forms'];
}

/**
 * Per ogni rotta che tocca dati di un workspace, la richiesta puntata su B.
 * Chiave: la stessa di prove/rotte.php. 'proprietario' => false quando nemmeno B può avere successo;
 * 'jwt' e 'token' correggono lo stato atteso per le rotte fuori dal gruppo autenticato.
 */
function casiIsolamento(): array
{
    $form = fn ($s, $coda = '') => "/open/forms/{$s->formB->id}{$coda}";
    $ws = fn ($s, $coda = '') => "/open/workspaces/{$s->wsB->id}{$coda}";
    $risposta = fn ($s) => $s->coseB->risposta->id;
    $uuid = fn ($r) => SubmissionUrlService::getSubmissionIdentifier($r);
    $integrazione = fn ($s, $coda = '') => "/open/forms/{$s->formB->id}/integrations/{$s->coseB->integrazione->id}{$coda}";
    $pdf = fn ($s, $coda = '') => "/open/forms/{$s->formB->id}/pdf-templates/{$s->coseB->pdf->id}{$coda}";
    $definizione = fn ($s) => test()->makeForm($s->adminB, $s->wsB)->toArray() + ['workspace_id' => $s->wsB->id];
    $webhook = ['integration_id' => 'webhook', 'status' => 'active', 'data' => ['webhook_url' => 'https://1.1.1.1/altro']];

    return [
        // Form
        'POST open/forms' => fn ($s) => ['POST', '/open/forms', $definizione($s)],
        'GET open/forms/{form}' => fn ($s) => ['GET', $form($s)],
        'PUT open/forms/{form}' => fn ($s) => ['PUT', $form($s), $definizione($s)],
        'DELETE open/forms/{form}' => fn ($s) => ['DELETE', $form($s)],
        'POST open/forms/{form}/duplicate' => fn ($s) => ['POST', $form($s, '/duplicate')],
        'PUT open/forms/{form}/regenerate-link/{option}' => fn ($s) => ['PUT', $form($s, '/regenerate-link/uuid')],
        'POST open/forms/{form}/validate-definition' => fn ($s) => ['POST', $form($s, '/validate-definition'), $definizione($s)],
        'POST open/forms/{form}/workspace/{workspace}' => fn ($s) => ['POST', $form($s, "/workspace/{$s->wsB->id}")],
        'GET open/forms/{form}/mobile-editor-email' => fn ($s) => ['GET', $form($s, '/mobile-editor-email')],
        'GET open/workspaces/{workspace}/forms' => fn ($s) => ['GET', $ws($s, '/forms')],
        'GET external/zapier/forms' => fn ($s) => ['GET', "/external/zapier/forms?workspace_id={$s->wsB->id}", [], 'jwt' => [401]],

        // Versioni
        'GET versions/{model_type}/{id}' => fn ($s) => ['GET', "/versions/form/{$s->formB->id}"],
        // In OpnForm il ripristino di un form via API risponde 500 (scrive share_url): l'interfaccia ripristina da sé.
        'POST versions/{versionId}/restore' => fn ($s) => ['POST', '/versions/' . $s->formB->versions()->firstOrFail()->version_id . '/restore', [], 'proprietario' => false],

        // Statistiche e riepiloghi
        'GET open/workspaces/{workspace}/form-stats/{form}' => fn ($s) => ['GET', $ws($s, "/form-stats/{$s->formB->id}?date_from=2026-01-01&date_to=2026-01-31")],
        'GET open/workspaces/{workspace}/form-stats-details/{form}' => fn ($s) => ['GET', $ws($s, "/form-stats-details/{$s->formB->id}")],
        'GET open/workspaces/{workspace}/form-summary/{form}' => fn ($s) => ['GET', $ws($s, "/form-summary/{$s->formB->id}")],
        'GET open/workspaces/{workspace}/form-summary/{form}/field/{fieldId}/values' => fn ($s) => ['GET', $ws($s, "/form-summary/{$s->formB->id}/field/{$s->formB->properties[0]['id']}/values")],

        // Risposte, esportazione e file caricati
        'GET open/forms/{form}/submissions' => fn ($s) => ['GET', $form($s, '/submissions')],
        'GET open/forms/{form}/submissions/{submission_id}' => fn ($s) => ['GET', $form($s, "/submissions/{$risposta($s)}")],
        'PUT open/forms/{form}/submissions/{submission_id}' => fn ($s) => ['PUT', $form($s, "/submissions/{$risposta($s)}"), ['data' => ['campo' => 'cambiato']]],
        'DELETE open/forms/{form}/submissions/{submission_id}' => fn ($s) => ['DELETE', $form($s, "/submissions/{$risposta($s)}")],
        'POST open/forms/{form}/submissions/multi' => fn ($s) => ['POST', $form($s, '/submissions/multi'), ['submissionIds' => [$risposta($s)]]],
        'POST open/forms/{form}/submissions/export' => fn ($s) => ['POST', $form($s, '/submissions/export'), ['columns' => [$s->formB->properties[0]['id'] => true]]],
        'GET open/forms/{form}/submissions/export/status/{jobId}' => fn ($s) => ['GET', $form($s, '/submissions/export/status/' . Str::uuid()), [], 'proprietario' => false],
        'GET open/forms/{form}/uploaded-file/{filename}' => fn ($s) => ['GET', $form($s, '/uploaded-file/documento.pdf'), [], 'proprietario' => false],

        // Membri e inviti
        'GET open/workspaces/{workspace}/users' => fn ($s) => ['GET', $ws($s, '/users')],
        'POST open/workspaces/{workspace}/users/add' => fn ($s) => ['POST', $ws($s, '/users/add'), ['email' => 'intruso@test.com', 'role' => 'admin']],
        'DELETE open/workspaces/{workspace}/users/{user}/remove' => fn ($s) => ['DELETE', $ws($s, "/users/{$s->coseB->membro->id}/remove")],
        'PUT open/workspaces/{workspace}/users/{user}/update-role' => fn ($s) => ['PUT', $ws($s, "/users/{$s->coseB->membro->id}/update-role"), ['role' => 'admin']],
        'POST open/workspaces/{workspace}/leave' => fn ($s) => ['POST', $ws($s, '/leave')],
        'GET open/workspaces/{workspace}/invites' => fn ($s) => ['GET', $ws($s, '/invites')],
        'POST open/workspaces/{workspace}/invites/{inviteId}/resend' => fn ($s) => ['POST', $ws($s, "/invites/{$s->coseB->invito->id}/resend")],
        'DELETE open/workspaces/{workspace}/invites/{inviteId}/cancel' => fn ($s) => ['DELETE', $ws($s, "/invites/{$s->coseB->invito->id}/cancel")],

        // Integrazioni ed eventi
        'GET open/forms/{form}/integrations' => fn ($s) => ['GET', $form($s, '/integrations')],
        'POST open/forms/{form}/integrations' => fn ($s) => ['POST', $form($s, '/integrations'), $webhook],
        'PUT open/forms/{form}/integrations/{integrationid}' => fn ($s) => ['PUT', $integrazione($s), $webhook],
        'DELETE open/forms/{form}/integrations/{integrationid}' => fn ($s) => ['DELETE', $integrazione($s)],
        'GET open/forms/{form}/integrations/{integrationid}/events' => fn ($s) => ['GET', $integrazione($s, '/events')],
        'POST open/forms/{form}/integrations/{integrationid}/events/{event}/retry' => fn ($s) => ['POST', $integrazione($s, "/events/{$s->coseB->evento->id}/retry")],

        // Impostazioni del workspace
        'PUT open/workspaces/{workspace}' => fn ($s) => ['PUT', $ws($s), ['name' => 'Preso', 'emoji' => '']],
        'DELETE open/workspaces/{workspace}' => fn ($s) => ['DELETE', $ws($s), [], 'proprietario' => false],
        'PUT open/workspaces/{workspace}/email-settings' => fn ($s) => ['PUT', $ws($s, '/email-settings'), ['host' => '1.1.1.1', 'port' => 587, 'username' => 'u', 'password' => 'p', 'sender_address' => 'studio@planbprova.it']],
        'PUT open/workspaces/{workspace}/custom-code-settings' => fn ($s) => ['PUT', $ws($s, '/custom-code-settings'), ['custom_code' => '', 'custom_css' => '']],
        'PUT open/workspaces/{workspace}/external-file-link-settings' => fn ($s) => ['PUT', $ws($s, '/external-file-link-settings'), ['expires_in_hours' => 24]],

        // Modelli PDF e URL firmati
        'GET open/forms/{form}/pdf-templates' => fn ($s) => ['GET', $form($s, '/pdf-templates')],
        'POST open/forms/{form}/pdf-templates' => fn ($s) => ['POST', $form($s, '/pdf-templates'), ['name' => 'Nuovo', 'file' => UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')]],
        'GET open/forms/{form}/pdf-templates/{pdfTemplate}' => fn ($s) => ['GET', $pdf($s)],
        'PUT open/forms/{form}/pdf-templates/{pdfTemplate}' => fn ($s) => ['PUT', $pdf($s), ['name' => 'Preso']],
        'DELETE open/forms/{form}/pdf-templates/{pdfTemplate}' => fn ($s) => ['DELETE', $pdf($s)],
        'GET open/forms/{form}/pdf-templates/{pdfTemplate}/download' => fn ($s) => ['GET', $pdf($s, '/download')],
        'POST open/forms/{form}/pdf-templates/{pdfTemplate}/duplicate' => fn ($s) => ['POST', $pdf($s, '/duplicate'), ['target_form_id' => $s->formB->id, 'name' => 'Copia']],
        'GET open/forms/{form}/pdf-templates/{pdfTemplate}/preview/signed-url' => fn ($s) => ['GET', $pdf($s, '/preview/signed-url')],
        'GET open/forms/{form}/pdf-templates/{pdfTemplate}/submissions/{submission_id}/signed-url' => fn ($s) => ['GET', $pdf($s, "/submissions/{$uuid($s->coseB->risposta)}/signed-url")],

        // Modelli di form, token API, account collegati
        'PUT templates/{id}' => fn ($s) => ['PUT', "/templates/{$s->coseB->modello->id}", $s->coseB->modello->only([
            'name', 'slug', 'description', 'short_description', 'image_url', 'structure', 'questions', 'publicly_listed', 'industries', 'types', 'related_templates',
        ]) + ['form' => $s->coseB->modello->structure], 'token' => [403]],
        'DELETE templates/{id}' => fn ($s) => ['DELETE', "/templates/{$s->coseB->modello->id}", [], 'token' => [403]],
        'DELETE settings/tokens/{token}' => fn ($s) => ['DELETE', "/settings/tokens/{$s->coseB->token->id}"],
        'DELETE settings/providers/{provider}' => fn ($s) => ['DELETE', "/settings/providers/{$s->coseB->account->id}"],
    ];
}
