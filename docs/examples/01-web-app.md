# Example 1 – Server-rendered web app

A classic Blade/Livewire/Inertia application where users log in through Keycloak.

## Routes

```php
// routes/web.php
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\UserController;

Route::get('/login', fn () => redirect()->route('keycloak.login'))->name('login');

Route::middleware(['auth', 'keycloak.web'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('keycloak.role:admin')->prefix('admin')->group(function () {
        Route::resource('users', UserController::class);
    });
});
```

## Login links

```blade
{{-- Normal login, back to the current page afterwards --}}
<a href="{{ route('keycloak.login', ['redirect' => request()->getRequestUri()]) }}">Log in</a>

{{-- Straight to the Microsoft Entra ID identity provider (alias "entra") --}}
<a href="{{ route('keycloak.login', ['idp' => 'entra']) }}">Log in with Microsoft</a>

{{-- Force re-authentication before a sensitive action --}}
<a href="{{ route('keycloak.login', ['prompt' => 'login', 'redirect' => '/settings/security']) }}">Confirm identity</a>
```

## Using roles in views and controllers

```blade
@can('role:admin')
    <a href="{{ route('users.index') }}">User management</a>
@endcan

@can('role:billing:invoice-admin')
    <a href="/invoices">Invoices</a>
@endcan

Hello {{ auth()->user()->name }}
```

```php
class DashboardController
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        return view('dashboard', [
            'isAdmin' => $user->hasRole('admin'),
            'roles' => $user->keycloakToken()?->realmRoles() ?? [],
        ]);
    }
}
```

## Showing a login error

When the user cancels at Keycloak or a silent login (`prompt=none`) finds no session,
the callback redirects back with a flash value:

```blade
@if (session('keycloak_error'))
    <div class="alert">Login failed: {{ session('keycloak_error') }}</div>
@endif
```

## Silent SSO

Log users in automatically when they already have a Keycloak session (e.g. from another
app), without showing a login page when they do not:

```php
// app/Http/Middleware/SilentSso.php
public function handle(Request $request, Closure $next)
{
    if (auth()->guest() && ! $request->session()->has('sso_checked') && $request->isMethod('GET')) {
        $request->session()->put('sso_checked', true);

        return redirect()->route('keycloak.login', ['prompt' => 'none', 'redirect' => $request->getRequestUri()]);
    }

    return $next($request);
}
```

## Reacting to logins

```php
// app/Providers/AppServiceProvider.php
use NicoDeBoer\Keycloak\Events\LoggedIn;
use NicoDeBoer\Keycloak\Events\UserProvisioned;

Event::listen(UserProvisioned::class, function (UserProvisioned $event) {
    // first login: create a profile, send a welcome mail, ...
    $event->user->profile()->create();
});

Event::listen(LoggedIn::class, fn (LoggedIn $e) => activity()->log('login'));
```
