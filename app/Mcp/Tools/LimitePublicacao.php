<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\FormatsRascunho;
use App\Services\InstagramClient;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ig_limite_publicacao')]
#[Title('Limite e permissão de publicação')]
#[Description('Confere se o token da Meta tem a permissão de publicar (instagram_content_publish), se a publicação está ligada neste servidor e quantos posts ainda cabem no limite de 24 horas. Não publica nada.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class LimitePublicacao extends InstagramTool
{
    use FormatsRascunho;

    public function handle(Request $request): Response
    {
        return $this->run(fn (InstagramClient $ig): array => [
            'permissao_de_publicar' => 'ok',
            'publicacao_ligada_no_servidor' => (bool) config('instagram.publicacao_ativa'),
            'exige_aprovacao_no_painel' => (bool) config('instagram.aprovacao_no_painel'),
            'limite_24h' => $this->publicador()->limite(),
        ]);
    }
}
