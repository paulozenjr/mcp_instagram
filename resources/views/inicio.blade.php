@extends('layout')
@section('titulo', 'Início')
@section('conteudo')
    <h1>Conector MCP do Instagram</h1>
    <p>Endereço para adicionar no Claude como conector personalizado:</p>
    <p><code>{{ $mcpUrl }}</code></p>

    @auth
        <h2>Situação</h2>
        <p>Token do Instagram:
            @if ($tokenConfigurado)<span class="ok">configurado</span>@else<span class="bad">faltando (INSTAGRAM_TOKEN no .env)</span>@endif
        </p>

        <p>Publicação:
            @if (config('instagram.publicacao_ativa'))<span class="ok">ligada</span>@else<span class="muted">desligada (INSTAGRAM_PUBLICACAO_ATIVA no .env)</span>@endif
        </p>
        <p><a href="{{ route('rascunhos.index') }}">Rascunhos de post</a> · <a href="{{ route('midias.index') }}">Enviar mídias</a></p>

        <h2>Acessos liberados</h2>
        @if ($sessoes->isEmpty())
            <p class="muted">Nenhum aplicativo conectado ainda.</p>
        @else
            <table>
                @foreach ($sessoes as $s)
                    <tr>
                        <td><strong>{{ $s->client?->name ?? 'Cliente' }}</strong><br>
                            <span class="muted">desde {{ $s->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</span></td>
                        <td style="text-align:right">
                            <form method="POST" action="{{ route('sessoes.revogar', $s->getKey()) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="sec">Revogar</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </table>
            <form method="POST" action="{{ route('sessoes.revogar-todas') }}" style="margin-top:12px">
                @csrf @method('DELETE')
                <button type="submit" class="sec">Revogar todos</button>
            </form>
        @endif

        <form method="POST" action="{{ route('logout') }}" style="margin-top:24px">
            @csrf
            <button type="submit" class="sec">Sair</button>
        </form>
    @else
        <p><a class="btn" href="{{ route('login') }}">Entrar</a></p>
    @endauth
@endsection
