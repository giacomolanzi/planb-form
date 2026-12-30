<?php

use App\Mcp\Servers\OpnFormServer;
use App\Mcp\Tools\AuthenticatedMcpTool;
use App\Mcp\Tools\CreateFormTool;
use App\Mcp\Tools\ExportSubmissionsTool;
use App\Mcp\Tools\GetAccountContextTool;
use App\Mcp\Tools\GetFormTool;
use App\Mcp\Tools\GetSubmissionExportTool;
use App\Mcp\Tools\GetSubmissionStatsTool;
use App\Mcp\Tools\GetSubmissionTool;
use App\Mcp\Tools\GetWorkspaceTool;
use App\Mcp\Tools\ListFormsTool;
use App\Mcp\Tools\ListSubmissionsTool;
use App\Mcp\Tools\ListWorkspacesTool;
use App\Mcp\Tools\PublishFormTool;
use App\Mcp\Tools\TrashFormTool;
use App\Mcp\Tools\UpdateFormTool;
use App\Service\Forms\McpFormManagementService;
use App\Service\Forms\McpSubmissionService;

require_once __DIR__ . '/IsolamentoDati.php';

function mondoMcp(): object
{
    $chiave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($chiave, $privata);
    config([
        'oauth.enabled' => true,
        'app.url' => 'https://forms.example.com',
        'app.front_url' => 'https://forms.example.com',
        'passport.private_key' => $privata,
        'passport.public_key' => openssl_pkey_get_details($chiave)['key'],
    ]);

    $s = mondoIsolamento();
    $gestione = app(McpFormManagementService::class);
    $s->revisione = $gestione->serializeForm($gestione->form($s->adminB, $s->formB->id))['revision'];
    $s->esportazione = app(McpSubmissionService::class)->startExport($s->adminB, $s->formB->id, [])['job_id'];

    return $s;
}

function definizioneMcp(): array
{
    return ['schema_version' => 1, 'title' => 'Preso', 'properties' => [['id' => 'name', 'name' => 'Name', 'type' => 'text']]];
}

/** Ogni strumento autenticato che prende un id, puntato su B: [classe, argomenti]. */
function casiMcp(): array
{
    return [
        'get_workspace' => fn ($s) => [GetWorkspaceTool::class, ['workspace_id' => $s->wsB->id]],
        'list_forms' => fn ($s) => [ListFormsTool::class, ['workspace_id' => $s->wsB->id]],
        'get_form' => fn ($s) => [GetFormTool::class, ['form_id' => $s->formB->id]],
        'create_form' => fn ($s) => [CreateFormTool::class, ['workspace_id' => $s->wsB->id, 'definition' => definizioneMcp()]],
        'update_form' => fn ($s) => [UpdateFormTool::class, ['form_id' => $s->formB->id, 'expected_revision' => $s->revisione, 'definition' => definizioneMcp()]],
        'publish_form' => fn ($s) => [PublishFormTool::class, ['form_id' => $s->formB->id, 'expected_revision' => $s->revisione, 'confirm_publish' => true]],
        'trash_form' => fn ($s) => [TrashFormTool::class, ['form_id' => $s->formB->id, 'expected_revision' => $s->revisione, 'confirm_trash' => true]],
        'list_submissions' => fn ($s) => [ListSubmissionsTool::class, ['form_id' => $s->formB->id]],
        'get_submission' => fn ($s) => [GetSubmissionTool::class, ['form_id' => $s->formB->id, 'submission_id' => $s->coseB->risposta->id]],
        'get_submission_stats' => fn ($s) => [GetSubmissionStatsTool::class, ['form_id' => $s->formB->id]],
        'export_submissions' => fn ($s) => [ExportSubmissionsTool::class, ['form_id' => $s->formB->id]],
        'get_submission_export' => fn ($s) => [GetSubmissionExportTool::class, ['form_id' => $s->formB->id, 'job_id' => $s->esportazione]],
    ];
}

test('il proprietario ci arriva con lo strumento', function (string $strumento) {
    $s = mondoMcp();
    [$classe, $argomenti] = casiMcp()[$strumento]($s);

    OpnFormServer::actingAs($s->adminB, 'oauth')->tool($classe, $argomenti)->assertHasNoErrors();
})->with(array_keys(casiMcp()));

test('il cliente A con gli strumenti non tocca niente di B', function (string $strumento) {
    $s = mondoMcp();
    [$classe, $argomenti] = casiMcp()[$strumento]($s);
    $prima = istantanea($s);

    OpnFormServer::actingAs($s->adminA, 'oauth')->tool($classe, $argomenti)
        ->assertHasErrors()
        ->assertDontSee('segreto B');

    expect(istantanea($s))->toEqual($prima);
})->with(array_keys(casiMcp()));

test('gli strumenti di A sul proprio form non leggono risposte di B', function (string $classe, array $extra) {
    $s = mondoMcp();
    $argomenti = ['form_id' => $s->formA->id];
    foreach ($extra as $nome) {
        $argomenti += match ($nome) {
            'submission_id' => ['submission_id' => $s->coseB->risposta->id],
            'submission_ids' => ['submission_ids' => [$s->coseB->risposta->id]],
            'job_id' => ['job_id' => $s->esportazione],
        };
    }

    OpnFormServer::actingAs($s->adminA, 'oauth')->tool($classe, $argomenti)
        ->assertHasErrors()
        ->assertDontSee('segreto B');
})->with([
    'risposta' => [GetSubmissionTool::class, ['submission_id']],
    'esportazione di una risposta' => [ExportSubmissionsTool::class, ['submission_ids']],
    'file esportato' => [GetSubmissionExportTool::class, ['job_id']],
]);

test('gli elenchi degli strumenti di A non contengono niente di B', function () {
    $s = mondoMcp();

    foreach ([ListWorkspacesTool::class, GetAccountContextTool::class, ListFormsTool::class] as $classe) {
        OpnFormServer::actingAs($s->adminA, 'oauth')->tool($classe, [])
            ->assertHasNoErrors()
            ->assertDontSee($s->wsB->name)
            ->assertDontSee('Modulo B rivisto');
    }
});

test('tutti gli strumenti autenticati sono provati', function () {
    $autenticati = collect(glob(app_path('Mcp/Tools/*.php')))
        ->map(fn ($f) => 'App\\Mcp\\Tools\\' . basename($f, '.php'))
        ->filter(fn ($c) => is_subclass_of($c, AuthenticatedMcpTool::class))
        ->sort()->values()->all();

    $mondo = (object) [
        'wsB' => (object) ['id' => 1], 'formB' => (object) ['id' => 1], 'revisione' => '', 'esportazione' => '',
        'coseB' => (object) ['risposta' => (object) ['id' => 1]],
    ];
    $provati = collect(casiMcp())->map(fn ($caso) => $caso($mondo)[0])
        ->merge([ListWorkspacesTool::class, GetAccountContextTool::class])
        ->unique()->sort()->values()->all();

    expect($provati)->toBe($autenticati);
});
