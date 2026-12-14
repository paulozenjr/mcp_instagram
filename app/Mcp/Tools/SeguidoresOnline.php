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

#[Name('ig_seguidores_online')]
#[Title('Horários em que os seguidores estão online')]
#[Description('Mostra, hora a hora no horário de Brasília (America/Sao_Paulo), quantos seguidores costumam estar online, pela métrica online_followers da Meta (só existe para os últimos 30 dias e para contas com 100+ seguidores). Traz a média por hora e os melhores horários, para escolher quando postar.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class SeguidoresOnline extends InstagramTool
{
    public const FUSO = 'America/Sao_Paulo';

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'dias' => ['nullable', 'integer', 'min:1', 'max:30'],
                'por_dia' => ['nullable', 'boolean'],
            ]);

            $dias = (int) ($input['dias'] ?? 30);
            $ate = Carbon::now();
            $desde = $ate->copy()->subDays($dias);

            $dados = $ig->get($ig->accountId().'/insights', [
                'metric' => 'online_followers',
                'period' => 'lifetime',
                'since' => $desde->getTimestamp(),
                'until' => $ate->getTimestamp(),
            ]);

            return $this->resumir($dados, ! empty($input['por_dia']));
        });
    }

    /**
     * Cada valor da Meta é um dia: um mapa hora (0 a 23) => seguidores online,
     * com end_time no fim do dia. Converte cada hora para o horário de
     * Brasília contando a partir do início do dia (end_time menos 24 h).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function resumir(array $dados, bool $porDia = false): array
    {
        $valores = $dados['data'][0]['values'] ?? [];

        $somas = array_fill(0, 24, 0);
        $contagens = array_fill(0, 24, 0);
        $diasComDados = 0;
        $detalhe = [];

        foreach ($valores as $dia) {
            $horas = $dia['value'] ?? null;
            if (! is_array($horas) || $horas === [] || empty($dia['end_time'])) {
                continue;
            }

            $inicio = Carbon::parse($dia['end_time'])->subDay();
            $diasComDados++;
            $linha = [];

            foreach ($horas as $hora => $qtd) {
                $local = $inicio->copy()->addHours((int) $hora)->setTimezone(self::FUSO);
                $h = (int) $local->format('G');
                $somas[$h] += (int) $qtd;
                $contagens[$h]++;
                $linha[sprintf('%02dh', $h)] = (int) $qtd;
            }

            if ($porDia) {
                ksort($linha);
                $detalhe[] = ['dia' => $inicio->copy()->setTimezone(self::FUSO)->toDateString(), 'por_hora' => $linha];
            }
        }

        if ($diasComDados === 0) {
            return [
                'dias_com_dados' => 0,
                'aviso' => 'A Meta não devolveu dados de seguidores online nesse período. Ela só guarda os últimos 30 dias, exige 100+ seguidores e às vezes demora a liberar os dias mais recentes.',
            ];
        }

        $medias = [];
        for ($h = 0; $h < 24; $h++) {
            if ($contagens[$h] > 0) {
                $medias[sprintf('%02dh', $h)] = (int) round($somas[$h] / $contagens[$h]);
            }
        }

        $ordenado = $medias;
        arsort($ordenado);

        return array_filter([
            'fuso' => self::FUSO,
            'dias_com_dados' => $diasComDados,
            'media_por_hora' => $medias,
            'melhores_horarios' => array_slice(array_keys($ordenado), 0, 3),
            'piores_horarios' => array_slice(array_reverse(array_keys($ordenado)), 0, 3),
            'por_dia' => $porDia ? $detalhe : null,
            'observacao' => 'Horas convertidas para Brasília a partir do fim de cada dia informado pela Meta. Os números são seguidores online naquela hora, não alcance.',
        ], fn ($v) => $v !== null);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'dias' => $schema->integer()->min(1)->max(30)->default(30)
                ->description('Quantos dias para trás considerar (1 a 30). Padrão: 30.'),
            'por_dia' => $schema->boolean()
                ->description('Também trazer a tabela de cada dia. Padrão: não.'),
        ];
    }
}
