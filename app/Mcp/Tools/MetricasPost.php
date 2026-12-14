<?php

namespace App\Mcp\Tools;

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

#[Name('ig_metricas_post')]
#[Title('Métricas de um post do Instagram')]
#[Description('Mostra as métricas de um post pelo ID: alcance, visualizações, curtidas, comentários, compartilhamentos, salvamentos e interações; em reels, também o tempo médio e total assistido; em stories, respostas. As que a Meta não liberar vêm em "indisponiveis" com o motivo.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class MetricasPost extends InstagramTool
{
    public const NOMES = [
        'reach' => 'alcance',
        'views' => 'visualizacoes',
        'likes' => 'curtidas',
        'comments' => 'comentarios',
        'shares' => 'compartilhamentos',
        'saved' => 'salvamentos',
        'total_interactions' => 'interacoes',
        'replies' => 'respostas',
        'ig_reels_avg_watch_time' => 'tempo_medio_assistido_ms',
        'ig_reels_video_view_total_time' => 'tempo_total_assistido_ms',
    ];

    /**
     * @return list<string>
     */
    public static function metricasPara(string $formato): array
    {
        return match ($formato) {
            'STORY' => ['reach', 'views', 'replies', 'shares', 'total_interactions'],
            'REELS' => ['reach', 'views', 'likes', 'comments', 'shares', 'saved', 'total_interactions', 'ig_reels_avg_watch_time', 'ig_reels_video_view_total_time'],
            default => ['reach', 'views', 'likes', 'comments', 'shares', 'saved', 'total_interactions'],
        };
    }

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'post_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            ], [
                'post_id.regex' => 'post_id deve ser o ID numérico do post.',
            ]);

            $post = $ig->get($input['post_id'], [
                'fields' => 'id,media_type,media_product_type,permalink,timestamp',
            ]);

            $formato = (string) ($post['media_product_type'] ?? 'FEED');

            $calls = [];
            foreach (self::metricasPara($formato) as $metrica) {
                $calls[$metrica] = [$input['post_id'].'/insights', ['metric' => $metrica]];
            }

            $metricas = [];
            $indisponiveis = [];
            foreach ($ig->getMany($calls) as $metrica => $r) {
                $nome = self::NOMES[$metrica] ?? $metrica;
                if (! $r['ok']) {
                    $indisponiveis[$nome] = $r['error'];

                    continue;
                }
                $item = $r['data']['data'][0] ?? null;
                $metricas[$nome] = $item['values'][0]['value'] ?? $item['total_value']['value'] ?? null;
            }

            return array_filter([
                'post' => [
                    'id' => $post['id'] ?? $input['post_id'],
                    'formato' => $formato,
                    'tipo' => $post['media_type'] ?? null,
                    'data' => $post['timestamp'] ?? null,
                    'link' => $post['permalink'] ?? null,
                ],
                'metricas' => $metricas,
                'indisponiveis' => $indisponiveis ?: null,
            ], fn ($v) => $v !== null);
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
