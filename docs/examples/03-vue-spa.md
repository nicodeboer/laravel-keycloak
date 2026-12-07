# Example 3 – Vue SPA + Laravel API

Two common architectures. **Option A (BFF)** is recommended: no tokens in the browser.

## Option A – Backend-for-frontend (session cookie)

The Vue app is served by (or same-site with) Laravel. Login happens through the
package's web flow; the SPA calls Laravel with the session cookie, and Laravel calls
downstream APIs with the user's token.

```php
// routes/web.php
Route::get('/login', fn () => redirect()->route('keycloak.login'))->name('login');

Route::middleware(['auth', 'keycloak.web'])->group(function () {
    Route::get('/app/{any?}', fn () => view('spa'))->where('any', '.*');

    Route::prefix('bff')->group(function () {
        Route::get('/me', fn () => [
            'name' => auth()->user()->name,
            'roles' => Keycloak::token()->realmRoles(),
            'organization' => Keycloak::organization()?->alias,
        ]);

        // Proxy to a downstream API on behalf of the user
        Route::get('/invoices', fn () => Keycloak::onBehalfOf('invoices-api')
            ->get('https://invoices.internal/api/invoices')->json());
    });
});
```

```ts
// src/api.ts
export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const res = await fetch(`/bff${path}`, {
    ...init,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...init.headers },
  })

  if (res.status === 401) {
    window.location.href = `/auth/keycloak/login?redirect=${encodeURIComponent(location.pathname)}`
    throw new Error('Session expired')
  }

  if (!res.ok) throw new Error(`HTTP ${res.status}`)
  return res.json() as Promise<T>
}
```

`keycloak.web` returns `401` JSON for XHR requests when the Keycloak session ended,
which the helper above turns into a re-login.

## Option B – SPA holds the tokens (public client + PKCE)

The SPA logs in itself with `keycloak-js` (public client `frontend`, PKCE) and sends
the access token as a bearer token. Laravel only validates (`keycloak` guard).

```ts
// src/auth.ts
import Keycloak from 'keycloak-js'

export const keycloak = new Keycloak({
  url: import.meta.env.VITE_KEYCLOAK_URL,
  realm: 'my-realm',
  clientId: 'frontend',
})

export async function initAuth() {
  await keycloak.init({ onLoad: 'login-required', pkceMethod: 'S256', checkLoginIframe: false })
  setInterval(() => keycloak.updateToken(30), 10_000)
}

export async function authFetch(input: string, init: RequestInit = {}) {
  await keycloak.updateToken(30)
  return fetch(input, {
    ...init,
    headers: { Accept: 'application/json', Authorization: `Bearer ${keycloak.token}`, ...init.headers },
  })
}
```

```ts
// src/composables/useAuth.ts
import { computed } from 'vue'
import { keycloak } from '@/auth'

export function useAuth() {
  const roles = computed(() => keycloak.tokenParsed?.realm_access?.roles ?? [])
  return {
    user: computed(() => keycloak.tokenParsed),
    hasRole: (role: string) => roles.value.includes(role),
    logout: () => keycloak.logout({ redirectUri: window.location.origin }),
  }
}
```

Laravel side: see [Example 2](02-api.md); add an Audience mapper so tokens of
`frontend` contain the API's client id.

### Which one?

| | BFF (A) | Tokens in SPA (B) |
|---|---|---|
| Tokens exposed to XSS | no | yes |
| Works cross-domain | needs same-site | yes |
| Back-channel logout | yes | no (SPA must poll / handle) |
| Mobile apps reuse the API | via separate guard | yes |

Many teams combine them: the web app uses A, mobile apps and integrations use B
against the same `auth:api` routes.
