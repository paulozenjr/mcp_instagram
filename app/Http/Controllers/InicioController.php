<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

class InicioController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $sessoes = $user
            ? $user->tokens()->with('client')->where('revoked', false)
                ->where('expires_at', '>', now()->subDays(60))
                ->latest()->limit(50)->get()
            : collect();

        return view('inicio', [
            'user' => $user,
            'sessoes' => $sessoes,
            'tokenConfigurado' => filled(config('instagram.token')),
            'mcpUrl' => url('/mcp'),
        ]);
    }

    public function revogar(Request $request, string $token): RedirectResponse
    {
        $registro = $request->user()->tokens()->whereKey($token)->firstOrFail();
        $this->revogarToken($registro);

        return back()->with('status', 'Acesso revogado.');
    }

    public function revogarTodas(Request $request): RedirectResponse
    {
        $request->user()->tokens()->where('revoked', false)->get()->each(fn (Token $t) => $this->revogarToken($t));

        return back()->with('status', 'Todos os acessos foram revogados. O Claude vai pedir login de novo.');
    }

    protected function revogarToken(Token $token): void
    {
        $token->revoke();
        RefreshToken::where('access_token_id', $token->getKey())->update(['revoked' => true]);
    }
}
