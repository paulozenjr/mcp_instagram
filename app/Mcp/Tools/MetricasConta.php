<?php

namespace App\Mcp\Tools;

use App\Services\InstagramClient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ig_metricas_conta')]
#[Title('Métricas da conta do Instagram')]
#[Description('Mostra as métricas da conta num período de 1 a 30 dias até hoje: alcance, visualizações, contas engajadas, interações, visitas ao perfil, curtidas, comentários, compartilhamentos e salvamentos. Cada métrica vem com o total do período; as que a Meta não liberar vêm em "indisponiveis" com o motivo.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class MetricasConta extends InstagramTool
{
    /** Métricas com total do período (metric_type=total_value). */
    public const METRICAS = [
        'reach' => 'alcance',
        'views' => 'visualizacoes',
        'accounts_engaged' => 'contas_engajadas',
        'total_interactions' => 'interacoes',
        'profile_views' => 'visitas_ao_perfil',
        'likes' => 'curtidas',
        'comments' => 'comentarios',
        'shares' => 'compartilhamentos',
        'saves' => 'salvamentos',
    ];

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'dias' => ['nullable', 'integer', 'min:1', 'max:30'],
                'metricas' => ['nullable', 'array', 'min:1'],
                'metricas.*' => ['string', 'in:'.implode(',', array_keys(self::METRICAS))],
            ]);

            $dias = (int) ($input['dias'] ?? 7);
            $metricas = $input['metricas'] ?? array_keys(self::METRICAS);

            $ate = Carbon::now();
            $desde = $ate->copy()->subDays($dias);

            $calls = [];
            foreach ($metricas as $metrica) {
                $calls[$metrica] = [$ig->accountId().'/insights', [
                    'metric' => $metrica,
                    'period' => 'day',
                    'metric_type' => 'total_value',
                    'since' => $desde->getTimestamp(),
                    'until' => $ate->getTimestamp(),
                ]];
            }

            $resultados = [];
            $indisponiveis = [];
            foreach ($ig->getMany($calls) as $metrica => $r) {
                $nome = self::METRICAS[$metrica] ?? $metrica;
                if (! $r['ok']) {
                    $indisponiveis[$nome] = $r['error'];

                    continue;
                }
                $item = $r['data']['data'][0] ?? null;
                $resultados[$nome] = $item['total_value']['value'] ?? null;
            }

            return array_filter([
                'periodo' => [
                    'dias' => $dias,
                    'desde' => $desde->toIso8601String(),
                    'ate' => $ate->toIso8601String(),
                ],
                'metricas' => $resultados,
                'indisponiveis' => $indisponiveis ?: null,
                'observacao' => 'Algumas métricas exigem pelo menos 100 seguidores e a Meta guarda até 90 dias de histórico da conta.',
            ], fn ($v) => $v !== null);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'dias' => $schema->integer()->min(1)->max(30)->default(7)
                ->description('Tamanho do período em dias, terminando agora (1 a 30). Padrão: 7.'),
            'metricas' => $schema->array()
                ->items($schema->string()->enum(array_keys(self::METRICAS)))
                ->description('Quais métricas trazer, pelos nomes da Meta. Se omitido, traz todas.'),
        ];
    }
}
