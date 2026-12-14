@extends('layout')
@section('titulo', 'Mídias')
@section('conteudo')
    <p><a href="{{ route('inicio') }}">← Início</a></p>
    <h1>Mídias para publicar</h1>
    <p class="muted">Envie uma foto ou vídeo e passe a URL para o Claude preparar o post. Fotos viram JPEG com até 1440 px de largura.</p>

    @foreach ((array) session('avisos', []) as $aviso)<div class="erro">{{ $aviso }}</div>@endforeach
    @unless ($gd)<div class="erro">A extensão GD do PHP está desligada: fotos não podem ser convertidas. Ative em Selecionar versão do PHP no cPanel.</div>@endunless

    <form method="POST" action="{{ route('midias.enviar') }}" enctype="multipart/form-data">
        @csrf
        <label for="arquivo">Arquivo (JPEG, PNG, WebP, MP4 ou MOV)</label>
        <input id="arquivo" type="file" name="arquivo" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" required>
        <p class="muted" style="font-size:13px">Limite de envio do PHP neste servidor: {{ $limiteUpload }} por arquivo ({{ $limitePost }} por envio).</p>
        <button type="submit">Enviar</button>
    </form>

    <h2>Arquivos</h2>
    @if (empty($arquivos))
        <p class="muted">Nenhum arquivo.</p>
    @else
        <table>
            @foreach ($arquivos as $a)
                <tr>
                    <td><code>{{ $a['url'] }}</code><br><span class="muted">{{ $a['tamanho_kb'] }} KB · {{ date('d/m H:i', $a['modificado']) }}</span></td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route('midias.apagar', $a['arquivo']) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="sec">Apagar</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </table>
        <p class="muted" style="font-size:13px">Apague um arquivo só depois que o post dele estiver publicado ou descartado.</p>
    @endif
@endsection
