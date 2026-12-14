@extends('layout')
@section('titulo', 'Instalar')
@section('conteudo')
    <h1>Instalação</h1>
    <p class="muted">Prepara o banco, gera as chaves do login e cria o seu usuário. Esta página some depois de usada.</p>

    <h2>Conferência</h2>
    <table>
        @foreach ($checagens as [$nome, $ok, $detalhe])
            <tr>
                <td>{!! $ok ? '<span class="ok">✔</span>' : '<span class="bad">✘</span>' !!} {{ $nome }}</td>
                <td class="muted" style="font-size:13px">{{ $detalhe }}</td>
            </tr>
        @endforeach
    </table>

    <form method="POST" action="{{ url('/instalar') }}">
        @csrf
        <label for="chave">Chave de instalação (INSTALL_KEY do .env)</label>
        <input id="chave" name="chave" type="password" required>
        <label for="name">Seu nome</label>
        <input id="name" name="name" value="{{ old('name') }}" required>
        <label for="email">E-mail para entrar</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">
        <label for="password">Senha (12 caracteres ou mais)</label>
        <input id="password" name="password" type="password" required autocomplete="new-password">
        <label for="password_confirmation">Repita a senha</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
        <div class="row"><button type="submit">Instalar</button></div>
    </form>
@endsection
