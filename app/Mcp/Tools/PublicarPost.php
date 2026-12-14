<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\FormatsRascunho;
use App\Services\InstagramClient;
use App\Services\Rascunhos;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('ig_publicar_post')]
#[Title('Publicar um post no Instagram')]
#[Description('PUBLICA no perfil do Instagram, de forma pública, um rascunho pronto de ig_preparar_post. Use só depois que o usuário viu a legenda e as mídias exatas desse rascunho e disse sim para publicar este post, nesta conversa. Nunca use para testar nem por iniciativa própria. Um rascunho nunca é publicado duas vezes: se já estava publicado, devolve o link existente.')]
#[IsDestructive]
#[IsOpenWorld]
class PublicarPost extends InstagramTool
{
    use FormatsRascunho;

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'rascunho_id' => ['required', 'string', 'regex:'.Rascunhos::ID_REGEX],
            ], [
                'rascunho_id.regex' => 'rascunho_id inválido.',
            ]);

            return $this->formatRascunho($this->publicador()->publicar($input['rascunho_id']));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rascunho_id' => $schema->string()->required()
                ->description('O rascunho_id que o usuário aprovou.'),
        ];
    }
}
