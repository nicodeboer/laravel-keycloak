# Laravel Keycloak

[![Tests](https://github.com/nicodeboer/laravel-keycloak/actions/workflows/tests.yml/badge.svg)](https://github.com/nicodeboer/laravel-keycloak/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/nicodeboer/laravel-keycloak.svg)](https://packagist.org/packages/nicodeboer/laravel-keycloak)
[![Total Downloads](https://img.shields.io/packagist/dt/nicodeboer/laravel-keycloak.svg)](https://packagist.org/packages/nicodeboer/laravel-keycloak)
![PHP](https://img.shields.io/badge/php-8.3%2B-777bb4)
![Laravel](https://img.shields.io/badge/laravel-12%20%7C%2013-ff2d20)
![License](https://img.shields.io/badge/license-MIT-green)

A complete, production-minded Keycloak integration for Laravel. One package for the
whole picture: browser login, API protection, authorization, service-to-service
calls, user provisioning, multi-tenancy and administration.

```php
// routes/api.php — offline JWT validation, no call to Keycloak per request
Route::middleware(['auth:api', 'keycloak.scope:orders.read'])->get('/orders', ...);

// Blade
@can('role:admin') ... @endcan

// Call a downstream API on behalf of the logged-in user (token exchange)
Keycloak::onBehalfOf('invoices-api')->get('https://invoices.internal/api/invoices');
```

## Features

| Area | What you get |
|---|---|
| **Web login** | Authorization Code + **PKCE (S256)**, state & nonce validation, open-redirect protection, IdP hint (`kc_idp_hint`), `prompt`, `login_hint` |
| **Logout** | RP-initiated logout (ends the SSO session) and **OIDC back-channel logout** that works with every session driver |
| **Session health** | Automatic access-token refresh before expiry; session ends cleanly when Keycloak ends it |
| **API guard** | Stateless `keycloak` guard: signature, `exp`/`nbf`, issuer, audience/`azp` and `typ` checks against **cached JWKS** with safe key-rotation handling |
| **Authorization** | Realm roles, client roles and scopes via middleware (`keycloak.role`, `keycloak.scope`) and Gate abilities (`role:`, `client-role:`, `scope:`, `org:`) |
| **Tokens** | Client-credentials tokens (cached), **token exchange** (RFC 8693), revocation, userinfo |
| **Users** | Just-in-time provisioning keyed on `sub`, attribute sync, optional linking of legacy accounts by verified e-mail, or a fully **stateless** mode |
| **Multi-tenancy** | **Keycloak Organizations** (26+): active organization from route, header, session or subdomain — always verified against the token; organization switcher |
| **Admin API** | Users, passwords, action e-mails, realm & client roles, groups, organizations, members and invitations |
| **DX** | `keycloak:install`, `keycloak:check` (diagnoses issuer/URL mistakes), events, and testing helpers that sign real RS256 tokens — no Keycloak needed in CI |

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- Keycloak 24+ (Organizations: 26+, standard token exchange: 26.2+)

## Quick start

```bash
composer require nicodeboer/laravel-keycloak
php artisan keycloak:install
php artisan migrate
```

```dotenv
KEYCLOAK_BASE_URL=https://auth.example.com
KEYCLOAK_REALM=my-realm
KEYCLOAK_CLIENT_ID=my-app
KEYCLOAK_CLIENT_SECRET=...
```

```php
// config/auth.php
'guards' => [
    'web' => ['driver' => 'session', 'provider' => 'users'],
    'api' => ['driver' => 'keycloak'],
],
```

```php
// app/Models/User.php
use NicoDeBoer\Keycloak\Concerns\HasKeycloakIdentity;

class User extends Authenticatable
{
    use HasKeycloakIdentity;
}
```

```php
// routes/web.php
Route::get('/login', fn () => redirect()->route('keycloak.login'))->name('login');

Route::middleware(['auth', 'keycloak.web'])->group(function () {
    Route::get('/dashboard', DashboardController::class);
});
```

```bash
php artisan keycloak:check
```

`keycloak:check` verifies the connection and prints the exact redirect, post-logout and
back-channel URLs to enter in the Keycloak client.

## Try it in five minutes

The repository includes a demo app and a Keycloak 26 realm with test users and
organizations:

```bash
git clone https://github.com/nicodeboer/laravel-keycloak.git && cd laravel-keycloak
composer install
docker compose up -d && composer demo:setup && composer serve
```

Open <http://localhost:8000> and log in as `alice` / `alice`. See [docs/demo.md](docs/demo.md).

## Documentation

- [Demo app](docs/demo.md)
- [Architecture](docs/architecture.md) — components, flows and security model
- [Installation & Keycloak setup](docs/installation.md)
- [Configuration reference](docs/configuration.md)
- Examples
  - [Server-rendered web app](docs/examples/01-web-app.md)
  - [Protecting an API](docs/examples/02-api.md)
  - [Vue SPA + Laravel API](docs/examples/03-vue-spa.md)
  - [Multi-tenant SaaS with Organizations](docs/examples/04-multi-tenant.md)
  - [Service-to-service & token exchange](docs/examples/05-service-to-service.md)
  - [Admin API: onboarding & invitations](docs/examples/06-admin-api.md)
  - [Testing your application](docs/examples/07-testing.md)
- [Security pipeline](docs/security-pipeline.md) — automated scans and verified fixes
- [Architecture Decision Records](docs/adr/)

## Testing

```bash
composer test
```

The suite covers token validation (including algorithm-confusion and tampering
attacks), the complete login/refresh/logout lifecycle, back-channel logout,
tenancy and the Admin API client.
`tests/Security/` holds proof-of-concept tests for fixed vulnerabilities and
verified false positives (see [docs/security-pipeline.md](docs/security-pipeline.md)).

## Security

Please report vulnerabilities privately via GitHub Security Advisories rather than in
public issues.

## License

MIT © Nico de Boer
