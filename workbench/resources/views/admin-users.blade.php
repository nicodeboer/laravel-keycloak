@extends('demo::layout')

@section('content')
    <h1>Admin API</h1>
    <p>Data fetched live with <code>Keycloak::admin()</code> using the client's service account. Only users with the <span class="tag">admin</span> realm role get here (<code>keycloak.role:admin</code>).</p>

    <h2>Users</h2>
    <div class="card">
        <table>
            <tr><th>Username</th><td><strong>E-mail</strong></td></tr>
            @foreach ($users as $u)
                <tr><th>{{ $u['username'] }}</th><td>{{ $u['email'] ?? '–' }}</td></tr>
            @endforeach
        </table>
    </div>

    <h2>Organizations</h2>
    <div class="card">
        <table>
            @forelse ($organizations as $o)
                <tr><th>{{ $o['alias'] ?? '' }}</th><td>{{ $o['name'] }}</td></tr>
            @empty
                <tr><td class="muted">No organizations yet – run <code>composer demo:setup</code>.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
