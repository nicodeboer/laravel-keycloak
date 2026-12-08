@extends('demo::layout')

@section('content')
    <h1>Hello {{ $user->name }}</h1>

    <div class="card">
        <table>
            <tr><th>Local user id</th><td>{{ $user->id }}</td></tr>
            <tr><th>Keycloak subject</th><td><code>{{ $user->keycloak_id }}</code></td></tr>
            <tr><th>E-mail</th><td>{{ $user->email }}</td></tr>
            <tr><th>Keycloak session (sid)</th><td><code>{{ $token?->sessionId() }}</code></td></tr>
            <tr><th>Access token expires</th><td>{{ $token?->expiresAt()?->diffForHumans() }} <span class="muted">(refreshed automatically 30 s before)</span></td></tr>
        </table>
    </div>

    <h2>Roles &amp; scopes</h2>
    <div class="card">
        <table>
            <tr><th>Realm roles</th><td>@forelse ($token?->realmRoles() ?? [] as $role)<span class="tag">{{ $role }}</span>@empty <span class="muted">none</span> @endforelse</td></tr>
            <tr><th>Client roles</th><td>@forelse ($token?->allClientRoles() ?? [] as $client => $roles) @foreach ($roles as $role)<span class="tag">{{ $client }}:{{ $role }}</span>@endforeach @empty <span class="muted">none</span> @endforelse</td></tr>
            <tr><th>Scopes</th><td>@foreach ($token?->scopes() ?? [] as $scope)<span class="tag">{{ $scope }}</span>@endforeach</td></tr>
        </table>
    </div>

    <h2>Gate checks</h2>
    <div class="card">
        <table>
            @foreach (['role:admin', 'role:user', 'client-role:editor', 'scope:email', 'org:acme', 'org:globex'] as $ability)
                <tr><th><code>@@can('{{ $ability }}')</code></th><td>@can($ability)<span class="yes">allowed</span>@else<span class="no">denied</span>@endcan</td></tr>
            @endforeach
        </table>
    </div>

    <h2>Organization</h2>
    <div class="card">
        <p>Active: <strong>{{ $organization?->alias ?? 'none selected' }}</strong></p>
        @if ($user->keycloakOrganizations())
            <form method="POST" action="{{ route('keycloak.organization.switch') }}">
                @csrf
                <input type="hidden" name="redirect" value="/dashboard">
                <select name="organization">
                    @foreach (array_keys($user->keycloakOrganizations()) as $alias)
                        <option value="{{ $alias }}" @selected($alias === $organization?->alias)>{{ $alias }}</option>
                    @endforeach
                </select>
                <button class="btn">Switch</button>
            </form>
        @else
            <p class="muted">The token has no organizations. Run <code>composer demo:setup</code> and log in again.</p>
        @endif
    </div>
@endsection
