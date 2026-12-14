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

#[Name('ig_listar_posts')]
#[Title('Listar posts do Instagram')]
#[Description('Lista os posts mais recentes do perfil, do mais novo para o mais antigo, com legenda, tipo, link, data, curtidas e comentários. Para ver mais, chame de novo passando o proximo_cursor recebido no campo depois.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class ListarPosts extends InstagramTool
{
    use FormatsMedia;

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'limite' => ['nullable', 'integer', 'min:1', 'max:50'],
                'depois' => ['nullable', 'string', 'max:512'],
            ]);

            $query = [
                'fields' => self::MEDIA_FIELDS,
                'limit' => $input['limite'] ?? 10,
            ];
            if (filled($input['depois'] ?? null)) {
                $query['after'] = $input['depois'];
            }

            $data = $ig->get($ig->accountId().'/media', $query);

            $posts = array_map(fn (array $m): array => $this->formatMedia($m), $data['data'] ?? []);
            $hasNext = isset($data['paging']['next']);

            return [
                'quantidade' => count($posts),
                'posts' => $posts,
                // Só o cursor: o link "next" da Meta leva o token.
                'proximo_cursor' => $hasNext ? ($data['paging']['cursors']['after'] ?? null) : null,
            ];
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'limite' => $schema->integer()->min(1)->max(50)->default(10)
                ->description('Quantos posts trazer (1 a 50). Padrão: 10.'),
            'depois' => $schema->string()
                ->description('Cursor de paginação (proximo_cursor de uma chamada anterior) para trazer os posts seguintes.'),
        ];
    }
}
