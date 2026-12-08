<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Laravel Keycloak demo')</title>
    <style>
        :root { --fg:#1f2328; --muted:#59636e; --line:#d1d9e0; --bg:#f6f8fa; --accent:#0969da; --ok:#1a7f37; --no:#cf222e; }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; color:var(--fg); background:#fff; }
        header { display:flex; gap:1rem; align-items:center; padding:.75rem 1.5rem; border-bottom:1px solid var(--line); background:var(--bg); flex-wrap:wrap; }
        header strong { margin-right:auto; }
        header a { color:var(--fg); text-decoration:none; }
        main { max-width:960px; margin:2rem auto; padding:0 1.5rem; }
        h1 { font-size:1.6rem; margin:0 0 1rem; } h2 { font-size:1.15rem; margin:2rem 0 .75rem; }
        .muted { color:var(--muted); }
        .card { border:1px solid var(--line); border-radius:8px; padding:1rem 1.25rem; margin-bottom:1rem; }
        table { width:100%; border-collapse:collapse; } td, th { text-align:left; padding:.4rem .5rem; border-bottom:1px solid var(--line); vertical-align:top; }
        th { width:30%; color:var(--muted); font-weight:500; }
        code, pre { font:13px ui-monospace, SFMono-Regular, Menlo, monospace; background:var(--bg); border-radius:4px; }
        code { padding:.1rem .3rem; } pre { padding:1rem; overflow-x:auto; }
        .tag { display:inline-block; padding:.05rem .5rem; margin:0 .25rem .25rem 0; border:1px solid var(--line); border-radius:999px; font-size:13px; }
        .yes { color:var(--ok); font-weight:600; } .no { color:var(--no); font-weight:600; }
        .btn { display:inline-block; padding:.45rem .9rem; border-radius:6px; border:1px solid var(--line); background:#fff; color:var(--fg); cursor:pointer; font:inherit; text-decoration:none; }
        .btn.primary { background:var(--accent); border-color:var(--accent); color:#fff; }
        .alert { padding:.75rem 1rem; border-radius:6px; background:#fff8c5; border:1px solid #d4a72c; margin-bottom:1rem; }
        form.inline { display:inline; } select { font:inherit; padding:.3rem; }
    </style>
</head>
<body>
<header>
    <strong>🔑 Laravel Keycloak demo</strong>
    <a href="{{ route('home') }}">Home</a>
    @auth
        <a href="{{ route('dashboard') }}">Dashboard</a>
        <a href="{{ route('organization') }}">Organization</a>
        @can('role:admin') <a href="{{ route('admin.users') }}">Admin</a> @endcan
        <a href="{{ route('token') }}">Token</a>
        <form class="inline" method="POST" action="{{ route('keycloak.logout') }}">@csrf <button class="btn">Log out</button></form>
    @else
        <a class="btn primary" href="{{ route('keycloak.login', ['redirect' => '/dashboard']) }}">Log in</a>
    @endauth
</header>
<main>
    @if (session('keycloak_error'))
        <div class="alert">Keycloak returned: <code>{{ session('keycloak_error') }}</code></div>
    @endif
    @yield('content')
</main>
</body>
</html>
