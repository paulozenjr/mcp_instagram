<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\FormatsMedia;
use App\Services\InstagramClient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ig_ver_post')]
#[Title('Ver um post do Instagram')]
#[Description('Mostra os detalhes de um post pelo ID (o campo id de ig_listar_posts): legenda, tipo, link, data, curtidas, comentários, URL da mídia e, em carrossel, os itens.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class VerPost extends InstagramTool
{
    use FormatsMedia;

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'post_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            ], [
                'post_id.regex' => 'post_id deve ser o ID numérico do post.',
            ]);

            $data = $ig->get($input['post_id'], [
                'fields' => self::MEDIA_FIELDS.',media_url,thumbnail_url,children{id,media_type,media_url,thumbnail_url}',
            ]);

            $post = $this->formatMedia($data);

            if (! empty($data['children']['data'])) {
                $post['itens'] = array_map(fn (array $c): array => array_filter([
                    'id' => $c['id'] ?? null,
                    'tipo' => $c['media_type'] ?? null,
                    'midia_url' => $c['media_url'] ?? null,
                    'miniatura_url' => $c['thumbnail_url'] ?? null,
                ]), $data['children']['data']);
            }

            return $post;
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->string()->required()
                ->description('ID numérico do post, como vem em ig_listar_posts.'),
        ];
    }
}
