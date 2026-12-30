<?php

use App\PlanB\SoloSuperadmin;
use Illuminate\Support\Facades\Route;

require_once __DIR__ . '/IsolamentoDati.php';

function classiDelleRotte(): array
{
    return require __DIR__ . '/rotte.php';
}

/** Le rotte come le vede un'istanza nostra: self-hosted (MCP le registra sempre). */
function rotteDellIstanza(): array
{
    $prima = $_SERVER['SELF_HOSTED'] ?? null;
    $_SERVER['SELF_HOSTED'] = $_ENV['SELF_HOSTED'] = 'true';
    putenv('SELF_HOSTED=true');
    test()->refreshApplication();

    $rotte = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($r) => $r->methods()[0] . ' ' . $r->uri())
        ->unique()->sort()->values()->all();

    $_SERVER['SELF_HOSTED'] = $_ENV['SELF_HOSTED'] = $prima;
    putenv("SELF_HOSTED={$prima}");

    return $rotte;
}

test('ogni rotta è classificata, e nessuna classificazione è di una rotta sparita', function () {
    $rotte = rotteDellIstanza();
    $classificate = array_keys(classiDelleRotte());

    expect(array_values(array_diff($rotte, $classificate)))->toBe([], 'rotte nuove da classificare in prove/rotte.php')
        ->and(array_values(array_diff($classificate, $rotte)))->toBe([], 'voci di prove/rotte.php senza rotta');
});

test('le classi sono quelle previste', function () {
    expect(array_values(array_unique(classiDelleRotte())))
        ->each->toBeIn(['workspace', 'superadmin', 'spenta', 'propria', 'pubblica']);
});

test('le rotte riservate e spente dal middleware esistono davvero', function () {
    $rotte = rotteDellIstanza();
    $classi = classiDelleRotte();

    foreach (['superadmin' => SoloSuperadmin::ROTTE_SOLO_SUPERADMIN, 'spenta' => SoloSuperadmin::ROTTE_SPENTE] as $classe => $elenco) {
        foreach ($elenco as [$metodo, $uri]) {
            expect($rotte)->toContain("{$metodo} {$uri}")
                ->and($classi["{$metodo} {$uri}"])->toBe($classe, "{$metodo} {$uri}");
        }
    }
});

test('ogni rotta di workspace è provata in isolamento, e viceversa', function () {
    $diWorkspace = array_keys(array_filter(classiDelleRotte(), fn ($c) => $c === 'workspace'));
    $provate = array_keys(casiIsolamento() + elenchiIsolamento());
    sort($diWorkspace);
    sort($provate);

    expect($provate)->toBe($diWorkspace);
});
