# Demo app

The repository contains a small demo application (built with
[Orchestra Workbench](https://github.com/orchestral/workbench)) and a Docker setup for
Keycloak 26 with a ready-made realm. It shows every feature of the package against a
real Keycloak in a few minutes, without creating a Laravel project.

The demo app is not part of the Composer package (`export-ignore`).

## Requirements

- Docker (Docker Desktop, OrbStack, Colima or Docker Engine)
- PHP 8.3+ with the `pdo_sqlite` extension, and Composer

## Start

```bash
git clone https://github.com/nicodeboer/laravel-keycloak.git
cd laravel-keycloak
composer install

docker compose up -d     # Keycloak on http://localhost:8080, realm "demo" imported
composer demo:setup      # organizations Acme and Globex + memberships (via the Admin API)
composer serve           # demo app on http://localhost:8000
```

Keycloak needs about 15–30 seconds to start; `composer demo:setup` fails until it is up.
`composer demo:check` runs `keycloak:check --admin` against it.

## Accounts

| Login | Realm roles | Client role | Organizations |
|---|---|---|---|
| `alice` / `alice` | admin, user | laravel-demo:editor | acme, globex |
| `bob` / `bob` | user | – | acme |

Keycloak admin console: <http://localhost:8080/admin> – `admin` / `admin`.

## What to try

| Feature | How |
|---|---|
| Login (PKCE) | *Log in* on the home page. With Organizations enabled Keycloak asks for the username first, then the password |
| Roles, scopes, Gate checks | Dashboard |
| Organization switcher | Dashboard → *Switch* (alice) |
| Tenant protection | Log in as bob and switch to `globex`. Keycloak asks bob to sign in again and then issues a token **without** organizations: bob never gets Globex. Switch back to `acme` to restore it |
| Admin API | *Admin* (alice: users and organizations; bob: 403) |
| Login straight into an organization | Home → *Log in to Globex* |
| Silent SSO | Home → *Silent SSO check* (logged in at Keycloak: no login page) |
| Token refresh | Stay on the dashboard for 5 minutes and reload: the expiry time is renewed |
| Back-channel logout | Admin console → *Users → alice → Sessions → Sign out*, then reload the dashboard |
| Raw token | *Token* in the menu |

### API

```bash
TOKEN=$(curl -s http://localhost:8080/realms/demo/protocol/openid-connect/token \
  -d grant_type=password -d client_id=laravel-demo -d client_secret=demo-secret \
  -d username=bob -d password=bob -d "scope=openid organization:*" | jq -r .access_token)

curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" http://localhost:8000/api/me
curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" http://localhost:8000/api/admin-only          # 403 for bob
curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" http://localhost:8000/api/organization        # acme
curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" -H "X-Organization: globex" \
     http://localhost:8000/api/organization                                                                       # 403
```

The demo client has *Direct access grants* enabled only so these curl examples work.
Do not enable it on production clients.

## How it is put together

| File | Purpose |
|---|---|
| `docker-compose.yml` | Keycloak 26.4 in dev mode, imports `docker/keycloak/demo-realm.json` |
| `docker/keycloak/demo-realm.json` | Realm `demo`: client `laravel-demo` (PKCE S256, back-channel logout, service account with realm-management roles, token exchange), roles and users |
| `testbench.yaml` | Demo app configuration (`.env` values, providers, migrations) |
| `workbench/app/Providers/WorkbenchServiceProvider.php` | Guards, user model, `organization:*` scope, routes and views |
| `workbench/routes/web.php`, `api.php` | Demo routes |
| `workbench/app/Console/SetupKeycloakCommand.php` | Creates organizations and memberships with `Keycloak::admin()` |

Organizations and memberships are created by a command instead of the realm import, so
the demo also exercises the Admin API client.

## Troubleshooting

| Symptom | Fix |
|---|---|
| `composer demo:setup` connection refused | Keycloak is still starting: `docker compose logs -f keycloak` until "started" |
| Back-channel logout has no effect | Keycloak must reach the app on `http://host.docker.internal:8000`. `composer serve` binds `0.0.0.0` for this; check a firewall, or on Linux that Docker supports `host-gateway` |
| Login loops or "Cookie not found" | Use `http://localhost:8000`, not `127.0.0.1`: cookies and redirect URIs are bound to `localhost` |
| Port 8080 or 8000 in use | Change the ports in `docker-compose.yml` / the serve script and the URLs in the realm file and `testbench.yaml` |
| Start from scratch | `docker compose down -v && docker compose up -d && composer demo:setup` |
