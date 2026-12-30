<?php

use App\Models\Template;
use App\Models\User;
use App\Models\Workspace;

require_once __DIR__ . '/Scenario.php';

test('solo il superadmin crea workspace', function () {
    $s = scenario();
    $prima = Workspace::count();

    $this->actingAs($s->adminA, 'api');
    $this->postJson('/open/workspaces/create', ['name' => 'Altro'])->assertStatus(403);
    expect(Workspace::count())->toBe($prima);

    $this->actingAs($s->super, 'api');
    $this->postJson('/open/workspaces/create', ['name' => 'Altro'])->assertSuccessful();
    expect(Workspace::count())->toBe($prima + 1);
});

test('solo il superadmin cancella un workspace', function () {
    $s = scenario();

    $this->actingAs($s->adminA, 'api');
    $this->deleteJson("/open/workspaces/{$s->wsA->id}")->assertStatus(403);
    expect(Workspace::find($s->wsA->id))->not->toBeNull();

    $this->actingAs($s->super, 'api');
    $this->deleteJson("/open/workspaces/{$s->wsA->id}")->assertSuccessful();
    expect(Workspace::find($s->wsA->id))->toBeNull();
});

test('solo il superadmin crea modelli di form', function () {
    $s = scenario();
    $modello = fn () => [
        'name' => 'Modello di prova',
        'slug' => 'modello-di-prova',
        'short_description' => 'Breve',
        'description' => 'Lunga',
        'image_url' => 'https://example.com/a.png',
        'publicly_listed' => false,
        'form' => $this->makeForm($s->adminA, $s->wsA)->toArray(),
        'questions' => [['question' => 'D?', 'answer' => 'R']],
        'industries' => [],
        'types' => [],
        'related_templates' => [],
    ];

    $this->actingAs($s->adminA, 'api');
    $this->postJson('/templates', $modello())->assertStatus(403);
    expect(Template::count())->toBe(0);

    $this->actingAs($s->super, 'api');
    $this->postJson('/templates', $modello())->assertSuccessful();
    expect(Template::count())->toBe(1);
});

test('impostazioni di istanza solo al superadmin', function (string $rotta) {
    $s = scenario();

    $this->actingAs($s->adminA, 'api');
    $this->getJson($rotta)->assertStatus(403);
    $this->actingAs($s->super, 'api');
    $this->getJson($rotta)->assertStatus(200);
})->with(['/settings/license/status', '/settings/mcp', '/settings/branding']);

test('un admin cliente non rimuove il superadmin', function () {
    $s = scenario();

    $this->actingAs($s->adminA, 'api');
    $this->deleteJson("/open/workspaces/{$s->wsA->id}/users/{$s->super->id}/remove")
        ->assertStatus(403);
    expect($s->wsA->users()->whereKey($s->super->id)->exists())->toBeTrue();
});

test('nessuno degrada il superadmin', function (string $attore) {
    $s = scenario();

    $this->actingAs($s->{$attore}, 'api');
    $this->putJson("/open/workspaces/{$s->wsA->id}/users/{$s->super->id}/update-role", ['role' => 'readonly'])
        ->assertStatus(403);
    expect($s->wsA->users()->withPivot('role')->whereKey($s->super->id)->first()->pivot->role)->toBe(User::ROLE_ADMIN);
})->with(['adminA', 'super']);

test('il superadmin non esce da un workspace', function () {
    $s = scenario();

    $this->actingAs($s->super, 'api');
    $this->postJson("/open/workspaces/{$s->wsA->id}/leave")->assertStatus(403);
    expect($s->wsA->users()->whereKey($s->super->id)->exists())->toBeTrue();
});

test('l\'elenco dei membri dice chi è il superadmin', function () {
    $s = scenario();

    $this->actingAs($s->adminA, 'api');
    $membri = collect($this->getJson("/open/workspaces/{$s->wsA->id}/users")->assertSuccessful()->json());

    expect($membri->pluck('is_superadmin', 'email')->all())
        ->toEqual(['admin.a@test.com' => false, 'super@test.com' => true]);
});

test('ADMIN_EMAILS con maiuscole e spazi resta il superadmin', function () {
    $conAmbiente = function (string $valore): array {
        $_ENV['ADMIN_EMAILS'] = $_SERVER['ADMIN_EMAILS'] = $valore;
        putenv("ADMIN_EMAILS={$valore}");
        try {
            return require config_path('opnform.php');
        } finally {
            unset($_ENV['ADMIN_EMAILS'], $_SERVER['ADMIN_EMAILS']);
            putenv('ADMIN_EMAILS');
        }
    };

    config(['opnform.admin_emails' => $conAmbiente(' Super@Test.com ')['admin_emails']]);
    expect($this->createUser(['email' => 'super@test.com'])->admin)->toBeTrue()
        ->and($conAmbiente('')['admin_emails'])->toBe([])
        ->and($conAmbiente(' , a@b.it,')['admin_emails'])->toBe(['a@b.it']);
});
