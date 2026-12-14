<?php

namespace App\Mcp\Tools;

use App\Services\InstagramClient;
use App\Services\Midias;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('ig_importar_imagem')]
#[Title('Importar imagem para publicar')]
#[Description('Baixa uma imagem de uma URL https pública (PNG, WebP ou JPEG, por exemplo uma exportação do Canva), converte para JPEG com até 1440 px de largura e guarda no servidor. Devolve a URL nova, que serve em ig_preparar_post (a Meta só aceita JPEG). Não publica nada. Avisa se a proporção não serve para o feed.')]
#[IsOpenWorld]
class ImportarImagem extends InstagramTool
{
    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'url' => ['required', 'string', 'max:2000', 'url', 'starts_with:https://'],
            ], [
                'url.starts_with' => 'Use uma URL https.',
            ]);

            return app(Midias::class)->importarImagem($input['url']);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->required()
                ->description('URL https pública da imagem, que abra o arquivo direto (não uma página).'),
        ];
    }
}
