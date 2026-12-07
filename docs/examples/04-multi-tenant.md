# Example 4 – Multi-tenant SaaS with Keycloak Organizations

Tenants are Keycloak Organizations (Keycloak 26+). Membership, invitations and
per-tenant identity providers (e.g. a customer's own Entra ID) are managed in
Keycloak; the app reads the active tenant from the token.

## Keycloak

1. Realm settings → *Organizations* on.
2. Create organizations `acme` and `globex`, add users as members.
3. Optionally link an identity provider to an organization and set its domain, so
   `jane@acme.com` is routed to Acme's IdP automatically.

## Configuration

```php
// config/keycloak.php
'web' => [
    // all memberships in the token → in-app switcher without re-login
    'scopes' => ['openid', 'profile', 'email', 'organization:*'],
    // ...
],

'tenancy' => [
    'enabled' => true,
    'sources' => ['route', 'header', 'session', 'single'],
    // ...
],
```

## Local tenant table (optional)

Keep app data keyed on the stable organization **id** rather than the alias. Enable
*Add organization id* on the Organization Membership mapper, then:

```php
Schema::create('tenants', function (Blueprint $table) {
    $table->id();
    $table->string('keycloak_organization_id')->unique();
    $table->string('alias');
    $table->timestamps();
});
```

```php
// app/Http/Middleware/BindTenant.php
use NicoDeBoer\Keycloak\Facades\Keycloak;

public function handle(Request $request, Closure $next)
{
    $organization = Keycloak::organization(); // already verified against the token

    $tenant = Tenant::firstOrCreate(
        ['keycloak_organization_id' => $organization->id()],
        ['alias' => $organization->alias],
    );

    app()->instance(Tenant::class, $tenant);
    Project::addGlobalScope('tenant', fn ($q) => $q->where('tenant_id', $tenant->id));

    return $next($request);
}
```

## Routes

```php
// Web: tenant chosen with the switcher (session), or the only membership
Route::middleware(['auth', 'keycloak.web', 'keycloak.organization', BindTenant::class])->group(function () {
    Route::get('/projects', [ProjectController::class, 'index']);
});

// Web: tenant in the URL – /t/acme/projects
Route::middleware(['auth', 'keycloak.web', 'keycloak.organization', BindTenant::class])
    ->prefix('t/{organization}')
    ->group(function () {
        Route::get('/projects', [ProjectController::class, 'index']);
    });

// API: tenant in a header – X-Organization: acme
Route::middleware(['auth:api', 'keycloak.organization', BindTenant::class])->group(function () {
    Route::apiResource('projects', Api\ProjectController::class);
});
```

A request for an organization that is not in the token gets `403`, whatever the
header, URL or session says.

## Organization switcher (Blade)

```blade
@php($current = auth()->user()->currentOrganization()?->alias)

<form method="POST" action="{{ route('keycloak.organization.switch') }}">
    @csrf
    <input type="hidden" name="redirect" value="/projects">
    <select name="organization" onchange="this.form.submit()">
        @foreach (array_keys(auth()->user()->keycloakOrganizations()) as $alias)
            <option value="{{ $alias }}" @selected($alias === $current)>{{ $alias }}</option>
        @endforeach
    </select>
</form>
```

If the user picks an organization that is not in the current token (e.g. a membership
added after login), the switcher sends them through Keycloak with
`organization:<alias>`; Keycloak checks the membership and returns a fresh token.

## Vue switcher (BFF)

```ts
// src/composables/useOrganization.ts
import { ref } from 'vue'

export function useOrganization(initial: string | null) {
  const current = ref(initial)

  async function switchTo(alias: string) {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')!.content
    await fetch('/auth/keycloak/organization', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({ organization: alias, redirect: location.pathname }),
      redirect: 'manual',
    })
    current.value = alias
    location.reload()
  }

  return { current, switchTo }
}
```

## Authorization per tenant

```blade
@can('org:acme') … @endcan
```

Roles that differ per tenant are best modelled as **organization-scoped groups** or
as client roles named per tenant; or keep tenant-level roles in your own
`tenant_user` pivot and use Keycloak only for membership.
