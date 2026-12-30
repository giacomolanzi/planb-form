<?php

use App\Http\Controllers\Forms\FormController;
use App\Http\Resources\FormResource;
use App\Models\Forms\Form;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__ . '/Scenario.php';

const CSS_CHE_CHIUDE = 'a{content:"</style><script>alert(1)</script>"}';
const VELENO = '<p>testo <img src=x onerror=alert(1)><script>alert(2)</script></p>';

function mondo(): object
{
    $s = scenario();
    test()->actingAs($s->adminA, 'api');

    return $s;
}

function salva(object $s, array $modifiche)
{
    $dati = (new FormResource($s->formA->fresh()))->toArray(request());

    return test()->putJson("/open/forms/{$s->formA->id}", array_replace($dati, $modifiche));
}

function pulito(string $testo): void
{
    expect($testo)->not->toContain('onerror')->not->toContain('<script')->not->toContain('\u003Cscript');
}

test('il CSS non può chiudere il suo tag', function () {
    $s = mondo();

    salva($s, ['custom_css' => CSS_CHE_CHIUDE])->assertStatus(422)->assertJsonValidationErrors('custom_css');
    salva($s, ['custom_css' => 'a{color:red}'])->assertStatus(200);
    $this->putJson("/open/workspaces/{$s->wsA->id}/custom-code-settings", ['custom_css' => CSS_CHE_CHIUDE])
        ->assertStatus(422)->assertJsonValidationErrors('custom_css');
    $this->putJson("/open/workspaces/{$s->wsA->id}/custom-code-settings", ['custom_css' => 'a{color:red}'])->assertStatus(200);
});

test('statistiche solo con identificativi veri, niente Tag Manager', function (string $servizio, string $id, int $stato) {
    $s = mondo();

    salva($s, ['analytics' => ['provider' => $servizio, 'tracking_id' => $id]])->assertStatus($stato);
})->with([
    ['gtm', 'GTM-ABC123', 422],
    ['google_analytics', 'GTM-ABC123', 422],
    ['google_analytics', 'G-ABC123', 200],
    ['meta_pixel', '12345', 200],
    ['meta_pixel', 'abc', 422],
]);

test('il codice personalizzato non viene salvato', function () {
    $s = mondo();
    $blocchi = array_merge($s->formA->properties, [['id' => 'codice', 'name' => 'Codice', 'type' => 'nf-code', 'content' => '<script>alert(1)</script>']]);

    salva($s, ['custom_code' => '<script>alert(1)</script>', 'properties' => $blocchi])->assertStatus(200);

    $form = $s->formA->fresh();
    expect($form->custom_code)->toBeNull()
        ->and(collect($form->properties)->where('type', 'nf-code'))->toBeEmpty();
});

test('i testi ricchi non eseguono script', function () {
    $s = mondo();
    $blocchi = [
        ['id' => 'testo', 'name' => 'Testo', 'type' => 'nf-text', 'content' => VELENO],
        ['id' => 'ricco', 'name' => 'Ricco', 'type' => 'rich_text', 'help' => VELENO],
    ];
    salva($s, [
        'properties' => $blocchi,
        'closed_text' => VELENO,
        'submitted_text' => VELENO,
        'max_submissions_reached_text' => VELENO,
    ])->assertStatus(200);

    $this->postJson("/forms/{$s->formA->slug}/answer", ['ricco' => VELENO])->assertSuccessful();

    $form = $this->getJson("/open/forms/{$s->formA->slug}")->assertSuccessful()->getContent();
    $risposte = $this->getJson("/open/forms/{$s->formA->id}/submissions")->assertSuccessful()->getContent();
    // Il testo innocuo deve esserci: altrimenti i controlli sotto non proverebbero nulla.
    expect($form)->toContain('testo')->and($risposte)->toContain('testo');
    pulito($form);
    pulito($risposte);
    pulito($this->getJson("/open/workspaces/{$s->wsA->id}/form-summary/{$s->formA->id}")->assertSuccessful()->getContent());
    pulito($this->getJson("/forms/{$s->formA->slug}")->assertSuccessful()->getContent());
});

test('un file HTML non si carica', function () {
    Storage::fake();

    $this->postJson('/upload-file', [
        'file' => UploadedFile::fake()->createWithContent('a.html', '<html><script>alert(1)</script></html>'),
    ])->assertStatus(422);
});

test('i file serviti non eseguono script', function (string $nome, string $contenuto, bool $allegato) {
    Storage::fake();
    Storage::put(FormController::ASSETS_UPLOAD_PATH . '/' . $nome, $contenuto);

    $risposta = $this->get("/forms/assets/{$nome}")->assertSuccessful();

    expect($risposta->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and(str_starts_with((string) $risposta->headers->get('Content-Disposition'), 'attachment'))->toBe($allegato);
})->with([
    ['pagina.html', '<html><body><script>alert(1)</script></body></html>', true],
    ['disegno.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', false],
]);

test('un SVG caricato come immagine del form viene ripulito', function () {
    Storage::fake();
    $s = mondo();
    $uuid = (string) Str::uuid();
    Storage::put('tmp/' . $uuid, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><rect width="1" height="1"/></svg>');

    $this->postJson('/open/forms/assets/upload', ['url' => "disegno_{$uuid}.svg", 'type' => 'files'])->assertSuccessful();

    $salvato = collect(Storage::files(FormController::ASSETS_UPLOAD_PATH))->sole();
    expect(Storage::get($salvato))->not->toContain('<script')->not->toContain('onload')->toContain('<rect');
});
