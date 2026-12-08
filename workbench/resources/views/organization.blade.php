@extends('demo::layout')

@section('content')
    <h1>{{ $organization->alias }}</h1>
    <p>This page uses the <code>keycloak.organization</code> middleware: it only opens with an active organization the token says you belong to.</p>
    <div class="card">
        <table>
            <tr><th>Alias</th><td>{{ $organization->alias }}</td></tr>
            <tr><th>Id</th><td>{{ $organization->id() ?? '– (enable "Add organization id" on the mapper)' }}</td></tr>
        </table>
    </div>
@endsection
