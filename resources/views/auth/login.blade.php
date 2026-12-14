@extends('layout')
@section('titulo', 'Entrar')
@section('conteudo')
    <h1>Entrar</h1>
    <p class="muted">Acesso restrito ao dono deste conector.</p>
    <form method="POST" action="{{ url('/login') }}">
        @csrf
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        <label for="password">Senha</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <div class="row"><button type="submit">Entrar</button></div>
    </form>
@endsection
