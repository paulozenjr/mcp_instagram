@extends('layout')
@section('titulo', 'Autorizar acesso')
@section('conteudo')
    @php($redirectUri = request()->query('redirect_uri', $client->redirect_uris[0] ?? null))
    <h1>Autorizar {{ $client->name }}?</h1>
    <p>Este aplicativo vai poder usar as ferramentas do conector do Instagram em seu nome.</p>
    @if ($redirectUri)
        <p class="muted" style="font-size:13px">Depois de autorizar, você volta para <code>{{ $redirectUri }}</code></p>
    @endif
    @if (count($scopes) > 0)
        <h2>Permissões</h2>
        <ul>@foreach ($scopes as $scope)<li>{{ $scope->id === 'mcp:use' ? 'Usar o conector MCP do Instagram' : $scope->description }}</li>@endforeach</ul>
    @endif
    <p class="muted" style="font-size:13px">Entrou como {{ $user->email }}.</p>
    <div class="row">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit" class="sec">Cancelar</button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button type="submit">Autorizar</button>
        </form>
    </div>
@endsection
