<?php

namespace App\PlanB;

use App\Models\Integration\FormIntegration;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Collegamenti esterni che ai clienti non si offrono (e l'SSO, spento per tutti).
 * Il controllo è qui, sul server: l'interfaccia nascosta non basta.
 */
class SoloSuperadmin
{
    /** Tipi di integrazione che un cliente può creare, modificare e cancellare. */
    public const array INTEGRAZIONI_CLIENTI = ['email', 'webhook'];

    /** Coppie metodo e URI riservate al superadmin. */
    public const array ROTTE_SOLO_SUPERADMIN = [
        ['POST', 'open/forms/webhooks/zapier'],
        ['DELETE', 'open/forms/webhooks/zapier/{id}'],
        ['POST', 'external/zapier/webhook'],
        ['DELETE', 'external/zapier/webhook'],
        ['GET', 'external/zapier/submissions/recent'],
        ['GET', 'open/workspaces/{workspace}/custom-domains/verification'],
        ['PUT', 'open/workspaces/{workspace}/custom-domains'],
        ['POST', 'forms/ai/generate'],
        ['POST', 'forms/ai/generate-fields'],
        ['POST', 'forms/ai/generate-formula'],
        ['POST', 'oauth/connect/{provider}'],
        ['POST', 'oauth/{provider}/callback'],
        ['POST', 'oauth/widget-callback/{provider}'],
    ];

    /** Coppie metodo e URI spente per tutti, superadmin compreso. */
    public const array ROTTE_SPENTE = [
        ['GET', 'open/workspaces/{workspace}/oidc-connections'],
        ['POST', 'open/workspaces/{workspace}/oidc-connections'],
        ['GET', 'open/workspaces/{workspace}/oidc-connections/{connection}'],
        ['PATCH', 'open/workspaces/{workspace}/oidc-connections/{connection}'],
        ['DELETE', 'open/workspaces/{workspace}/oidc-connections/{connection}'],
        ['POST', 'auth/oidc/options'],
        ['POST', 'auth/oidc/link'],
        ['POST', 'auth/{slug}/redirect'],
        ['GET', 'auth/{slug}/callback'],
    ];

    /** I dati di un collegamento riservato non escono verso un cliente. */
    public function nasconde(?User $utente, string $tipo): bool
    {
        return !$utente?->admin && !in_array($tipo, self::INTEGRAZIONI_CLIENTI, true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $rotta = $request->route();
        $metodo = $request->isMethod('HEAD') ? 'GET' : $request->method();
        $chiave = [$metodo, $rotta->uri()];

        if (in_array($chiave, self::ROTTE_SPENTE, true)) {
            return $this->rifiuto();
        }

        $utente = $request->user('api') ?? $request->user('sanctum');
        if ($utente?->admin) {
            return $next($request);
        }

        if (in_array($chiave, self::ROTTE_SOLO_SUPERADMIN, true) || $this->integrazioneRiservata($request)) {
            return $this->rifiuto();
        }

        return $next($request);
    }

    /** Scrittura (o storico eventi) di un'integrazione di un tipo riservato: quello chiesto o quello che ha già. */
    private function integrazioneRiservata(Request $request): bool
    {
        $rotta = $request->route();
        $storico = str_ends_with($rotta->uri(), '/events');
        if (($request->isMethodSafe() && !$storico) || !str_starts_with($rotta->uri(), 'open/forms/{form}/integrations')) {
            return false;
        }

        $tipi = [$request->input('integration_id')];
        $form = $rotta->parameter('form');
        $id = $rotta->parameter('integrationid');
        if ($id !== null && $form instanceof Model) {
            $tipi[] = FormIntegration::where('form_id', $form->getKey())->whereKey((int) $id)->value('integration_id');
        }

        foreach (array_filter($tipi) as $tipo) {
            if (!in_array($tipo, self::INTEGRAZIONI_CLIENTI, true)) {
                return true;
            }
        }

        return false;
    }

    private function rifiuto(): Response
    {
        return response()->json(['message' => 'This feature is not available.'], 403);
    }
}
