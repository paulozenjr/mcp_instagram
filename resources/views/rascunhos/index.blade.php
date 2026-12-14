@extends('layout')
@section('titulo', 'Rascunhos')
@section('conteudo')
    <p><a href="{{ route('inicio') }}">← Início</a></p>
    <h1>Rascunhos de post</h1>
    <p class="muted">Criados pelo Claude com ig_preparar_post. Nada aqui vai ao ar sem o Claude chamar ig_publicar_post depois do seu sim.</p>
    @if (empty($rascunhos))
        <p class="muted">Nenhum rascunho ainda.</p>
    @else
        <table>
            @foreach ($rascunhos as $r)
                <tr>
                    <td><a href="{{ route('rascunhos.show', $r['id']) }}"><strong>{{ ucfirst($r['tipo']) }}</strong></a>
                        · {{ \App\Http\Controllers\RascunhosView::status($r['status']) }}<br>
                        <span class="muted">{{ \Illuminate\Support\Str::limit($r['legenda'], 90) ?: '(sem legenda)' }}</span></td>
                    <td class="muted" style="text-align:right;white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($r['criado_em'])->timezone('America/Sao_Paulo')->format('d/m H:i') }}</td>
                </tr>
            @endforeach
        </table>
    @endif
@endsection
