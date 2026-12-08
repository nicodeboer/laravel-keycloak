@extends('demo::layout')

@section('content')
    <h1>Laravel Keycloak demo</h1>
    <p>This app runs the <code>nicodeboer/laravel-keycloak</code> package against a local Keycloak 26 realm.</p>

    <div class="card">
        <h2 style="margin-top:0">Demo accounts</h2>
        <table>
            <tr><th>alice / alice</th><td>realm roles <span class="tag">admin</span><span class="tag">user</span>, client role <span class="tag">editor</span>, organizations <span class="tag">acme</span><span class="tag">globex</span></td></tr>
            <tr><th>bob / bob</th><td>realm role <span class="tag">user</span>, organization <span class="tag">acme</span></td></tr>
        </table>
    </div>

    @guest
        <p>
            <a class="btn primary" href="{{ route('keycloak.login', ['redirect' => '/dashboard']) }}">Log in with Keycloak</a>
            <a class="btn" href="{{ route('keycloak.login', ['redirect' => '/dashboard', 'organization' => 'globex']) }}">Log in to Globex</a>
            <a class="btn" href="{{ route('keycloak.login', ['redirect' => '/dashboard', 'prompt' => 'none']) }}">Silent SSO check</a>
        </p>
    @else
        <p><a class="btn primary" href="{{ route('dashboard') }}">Go to the dashboard</a></p>
    @endguest

    <h2>Things to try</h2>
    <ol>
        <li>Log in as alice and look at roles, scopes and organizations on the dashboard.</li>
        <li>Switch between Acme and Globex; log in as bob and see that Globex is not available.</li>
        <li>Open <em>Admin</em> as alice (Admin API) and as bob (403).</li>
        <li>Back-channel logout: in the Keycloak admin console end alice's session (<em>Users → alice → Sessions → Sign out</em>), then reload the dashboard.</li>
        <li>Call the API with a bearer token – see <code>docs/demo.md</code>.</li>
    </ol>
@endsection
