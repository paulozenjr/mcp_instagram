<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\FormatsRascunho;
use App\Services\InstagramClient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('ig_preparar_post')]
#[Title('Preparar um post do Instagram (sem publicar)')]
#[Description('Prepara um post (foto, carrossel ou reel) e devolve um rascunho com a legenda e as mídias exatas. NÃO publica: o post só vai ao ar com ig_publicar_post, depois que o usuário aprovar este rascunho. As mídias precisam estar em URLs https públicas que abram o arquivo direto; foto só em JPEG (use ig_importar_imagem para converter). Carrossel: 2 a 10 itens, imagens e vídeos misturados, cortados na proporção do primeiro. Reel: 1 vídeo MP4/MOV de 3 s a 15 min. Legenda: até 2.200 caracteres, 30 hashtags e 20 menções.')]
#[IsOpenWorld]
class PrepararPost extends InstagramTool
{
    use FormatsRascunho;

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'tipo' => ['required', 'string', 'in:foto,carrossel,reel'],
                'legenda' => ['nullable', 'string', 'max:2200'],
                'midias' => ['required', 'array', 'min:1', 'max:10'],
                'midias.*' => ['array'],
                'midias.*.url' => ['required', 'string', 'max:2000', 'url', 'starts_with:https://'],
                'midias.*.tipo' => ['required', 'string', 'in:imagem,video'],
                'midias.*.texto_alternativo' => ['nullable', 'string', 'max:1000'],
                'capa_url' => ['nullable', 'string', 'max:2000', 'url', 'starts_with:https://'],
                'compartilhar_no_feed' => ['nullable', 'boolean'],
            ], [
                'midias.*.url.starts_with' => 'Cada mídia precisa de uma URL https.',
                'capa_url.starts_with' => 'A capa precisa de uma URL https.',
            ]);

            $legenda = (string) ($input['legenda'] ?? '');
            $midias = array_values($input['midias']);
            $this->conferir($input['tipo'], $legenda, $midias, $input);

            $itens = array_map(fn (array $m): array => array_filter([
                'tipo' => $m['tipo'],
                'url' => $m['url'],
                'texto_alternativo' => $m['tipo'] === 'imagem' ? ($m['texto_alternativo'] ?? null) : null,
            ], fn ($v) => $v !== null && $v !== ''), $midias);

            $opcoes = $input['tipo'] === 'reel' ? array_filter([
                'compartilhar_no_feed' => (bool) ($input['compartilhar_no_feed'] ?? true),
                'capa_url' => $input['capa_url'] ?? null,
            ], fn ($v) => $v !== null) : [];

            $rascunho = $this->publicador()->preparar([
                'tipo' => $input['tipo'],
                'legenda' => $legenda,
                'itens' => $itens,
                'opcoes' => $opcoes,
            ]);

            return $this->formatRascunho($rascunho);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $midias
     * @param  array<string, mixed>  $input
     */
    protected function conferir(string $tipo, string $legenda, array $midias, array $input): void
    {
        $erros = [];
        $tipos = array_column($midias, 'tipo');

        if ($tipo === 'foto' && $tipos !== ['imagem']) {
            $erros[] = 'Foto leva exatamente 1 mídia do tipo imagem.';
        }
        if ($tipo === 'reel' && $tipos !== ['video']) {
            $erros[] = 'Reel leva exatamente 1 mídia do tipo video.';
        }
        if ($tipo === 'carrossel' && count($midias) < 2) {
            $erros[] = 'Carrossel leva de 2 a 10 mídias.';
        }
        if ($tipo !== 'reel' && (isset($input['capa_url']) || isset($input['compartilhar_no_feed']))) {
            $erros[] = 'capa_url e compartilhar_no_feed só valem para reel.';
        }
        if (preg_match_all('/(?<![\w&])#[\p{L}\p{N}_]+/u', $legenda) > 30) {
            $erros[] = 'A legenda passa de 30 hashtags.';
        }
        if (preg_match_all('/(?<![\w.])@[A-Za-z0-9_.]+/', $legenda) > 20) {
            $erros[] = 'A legenda passa de 20 menções.';
        }

        if ($erros !== []) {
            throw ValidationException::withMessages(['midias' => $erros]);
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->enum(['foto', 'carrossel', 'reel'])->required()
                ->description('foto (1 imagem), carrossel (2 a 10 mídias) ou reel (1 vídeo).'),
            'legenda' => $schema->string()
                ->description('Legenda exata do post, como deve aparecer no Instagram (até 2.200 caracteres).'),
            'midias' => $schema->array()->min(1)->max(10)->required()
                ->items($schema->object([
                    'url' => $schema->string()->required()->description('URL https pública que abre o arquivo direto.'),
                    'tipo' => $schema->string()->enum(['imagem', 'video'])->required(),
                    'texto_alternativo' => $schema->string()->description('Descrição da imagem para acessibilidade (até 1.000 caracteres). Só para imagens.'),
                ]))
                ->description('As mídias, na ordem em que aparecem.'),
            'capa_url' => $schema->string()
                ->description('Só reel: URL https de uma imagem JPEG para a capa.'),
            'compartilhar_no_feed' => $schema->boolean()
                ->description('Só reel: também mostrar no feed do perfil. Padrão: sim.'),
        ];
    }
}
