<?php

namespace App\Http\Controllers;

use App\Services\InstagramException;
use App\Services\Publicador;
use App\Services\Rascunhos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Painel dos rascunhos: ver exatamente o que vai ao ar, aprovar (quando o
 * servidor exige aprovação no painel) ou descartar. Publicar continua sendo
 * pelo Claude, com ig_publicar_post.
 */
class RascunhosController extends Controller
{
    public function __construct(protected Rascunhos $rascunhos) {}

    public function index(): View
    {
        return view('rascunhos.index', ['rascunhos' => $this->rascunhos->listar(30)]);
    }

    public function show(string $id): View
    {
        $rascunho = $this->rascunhos->achar($id) ?? abort(404);

        return view('rascunhos.show', [
            'r' => $rascunho,
            'exigeAprovacao' => (bool) config('instagram.aprovacao_no_painel'),
            'aprovado' => ($rascunho['aprovado_impressao'] ?? null) === $rascunho['impressao'],
        ]);
    }

    public function aprovar(Request $request, string $id, Publicador $publicador): RedirectResponse
    {
        abort_unless(config('instagram.aprovacao_no_painel'), 404);
        $this->rascunhos->achar($id) ?? abort(404);

        $request->validate(['impressao' => ['required', 'string', 'size:64']]);

        try {
            $publicador->aprovarNoPainel($id, (string) $request->input('impressao'));
        } catch (InstagramException $e) {
            return back()->withErrors(['impressao' => $e->getMessage()]);
        }

        return back()->with('status', 'Aprovado. Agora peça ao Claude para publicar este rascunho.');
    }

    public function descartar(string $id, Publicador $publicador): RedirectResponse
    {
        $this->rascunhos->achar($id) ?? abort(404);
        $publicador->descartar($id);

        return back()->with('status', 'Rascunho descartado. Ele não pode mais ser publicado.');
    }
}
