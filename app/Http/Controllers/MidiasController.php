<?php

namespace App\Http\Controllers;

use App\Services\InstagramException;
use App\Services\Midias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Envio de fotos e vídeos do seu computador ou celular para a pasta pública
 * do servidor, para usar a URL em ig_preparar_post.
 */
class MidiasController extends Controller
{
    public function __construct(protected Midias $midias) {}

    public function index(): View
    {
        return view('midias', [
            'arquivos' => $this->midias->listar(),
            'limiteUpload' => ini_get('upload_max_filesize') ?: '?',
            'limitePost' => ini_get('post_max_size') ?: '?',
            'gd' => function_exists('imagecreatefromstring'),
        ]);
    }

    public function enviar(Request $request): RedirectResponse
    {
        $request->validate([
            'arquivo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime', 'max:307200'],
        ], [
            'arquivo.required' => 'Escolha um arquivo. Se escolheu e mesmo assim apareceu este aviso, ele passa do limite de envio do PHP no servidor.',
            'arquivo.uploaded' => 'O envio falhou: o arquivo deve passar do limite de envio do PHP no servidor.',
            'arquivo.mimetypes' => 'Envie JPEG, PNG, WebP, MP4 ou MOV.',
        ]);

        try {
            $res = $this->midias->salvarUpload($request->file('arquivo'));
        } catch (InstagramException $e) {
            return back()->withErrors(['arquivo' => $e->getMessage()]);
        }

        return back()->with('status', 'Enviado. URL para o Claude: '.$res['url'])
            ->with('avisos', $res['avisos'] ?? []);
    }

    public function apagar(string $arquivo): RedirectResponse
    {
        abort_unless($this->midias->apagar($arquivo), 404);

        return back()->with('status', 'Arquivo apagado.');
    }
}
