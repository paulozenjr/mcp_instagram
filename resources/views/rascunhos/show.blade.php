@extends('layout')
@section('titulo', 'Rascunho')
@section('conteudo')
    <p><a href="{{ route('rascunhos.index') }}">← Rascunhos</a></p>
    <h1>{{ ucfirst($r['tipo']) }} · {{ \App\Http\Controllers\RascunhosView::status($r['status']) }}</h1>
    <p class="muted">Rascunho {{ $r['id'] }}, criado em {{ \Illuminate\Support\Carbon::parse($r['criado_em'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}.
        @if (in_array($r['status'], ['preparando', 'pronto'])) Expira em {{ \Illuminate\Support\Carbon::parse($r['expira_em'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}. @endif</p>

    @if (!empty($r['erro']))<div class="erro">{{ $r['erro'] }}</div>@endif
    @if ($r['status'] === 'publicado' && !empty($r['link']))
        <div class="status">Publicado: <a href="{{ $r['link'] }}" target="_blank" rel="noopener">{{ $r['link'] }}</a></div>
    @endif

    <h2>Legenda</h2>
    <div style="white-space:pre-wrap;border:1px solid var(--line);border-radius:8px;padding:12px">{{ $r['legenda'] !== '' ? $r['legenda'] : '(sem legenda)' }}</div>

    <h2>Mídias ({{ count($r['itens']) }})</h2>
    @foreach ($r['itens'] as $i => $item)
        <div style="margin:10px 0">
            <div class="muted">{{ $i + 1 }}. {{ $item['tipo'] }}</div>
            @if ($item['tipo'] === 'imagem')
                <img src="{{ $item['url'] }}" alt="{{ $item['texto_alternativo'] ?? '' }}" style="max-width:100%;border-radius:8px" referrerpolicy="no-referrer">
                @if (!empty($item['texto_alternativo']))<div class="muted">Texto alternativo: {{ $item['texto_alternativo'] }}</div>@endif
            @else
                <video src="{{ $item['url'] }}" controls preload="metadata" style="max-width:100%;border-radius:8px"></video>
            @endif
            <div><code>{{ $item['url'] }}</code></div>
        </div>
    @endforeach

    @if (!empty($r['opcoes']))
        <h2>Opções do reel</h2>
        <p>Mostrar também no feed: {{ ($r['opcoes']['compartilhar_no_feed'] ?? true) ? 'sim' : 'não' }}</p>
        @if (!empty($r['opcoes']['capa_url']))<p>Capa:<br><img src="{{ $r['opcoes']['capa_url'] }}" alt="Capa" style="max-width:200px;border-radius:8px" referrerpolicy="no-referrer"></p>@endif
    @endif

    @if (in_array($r['status'], ['preparando', 'pronto']))
        <div class="row">
            @if ($exigeAprovacao)
                @if ($aprovado)
                    <p class="ok" style="flex:1">Aprovado no painel. Peça ao Claude para publicar.</p>
                @else
                    <form method="POST" action="{{ route('rascunhos.aprovar', $r['id']) }}">
                        @csrf
                        <input type="hidden" name="impressao" value="{{ $r['impressao'] }}">
                        <button type="submit">Aprovar este post</button>
                    </form>
                @endif
            @endif
            <form method="POST" action="{{ route('rascunhos.descartar', $r['id']) }}">
                @csrf
                <button type="submit" class="sec">Descartar</button>
            </form>
        </div>
        @unless ($exigeAprovacao)
            <p class="muted" style="margin-top:12px">Quem publica é o Claude, depois do seu sim na conversa.</p>
        @endunless
    @endif
@endsection
