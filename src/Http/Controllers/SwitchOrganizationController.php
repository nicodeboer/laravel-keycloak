<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Controllers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Events\OrganizationSwitched;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;

/**
 * Switches the active organization (web).
 *
 * If the alias is in the token (scope "organization:*" puts all memberships
 * in the token) the switch is immediate. Otherwise the user is sent through
 * Keycloak with scope "organization:<alias>", where Keycloak checks the
 * membership itself.
 */
final class SwitchOrganizationController
{
    public function __invoke(Request $request, TenantManager $tenants, Dispatcher $events): RedirectResponse
    {
        $alias = $request->validate(['organization' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/']])['organization'];
        $redirect = LoginController::safeRedirect($request->input('redirect')) ?? url()->previous();

        $organization = $tenants->switchTo($alias);

        if ($organization === null) {
            return redirect()->route(config('keycloak.routes.name_prefix').'login', [
                'organization' => $alias,
                'redirect' => LoginController::safeRedirect($request->input('redirect')),
            ]);
        }

        $events->dispatch(new OrganizationSwitched($organization));

        return redirect($redirect);
    }
}
