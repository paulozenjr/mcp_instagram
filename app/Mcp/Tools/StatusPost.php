<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\FormatsRascunho;
use App\Services\InstagramClient;
use App\Services\InstagramException;
use App\Services\Rascunhos;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('ig_status_post')]
#[Title('Situação de um rascunho de post')]
#[Description('Mostra a situação de um rascunho criado por ig_preparar_post (preparando, pronto, erro, expirado, descartado ou publicado), consultando a Meta. Vídeos ficam em "preparando" por alguns minutos. Sem rascunho_id, lista os rascunhos recentes. Não publica nada.')]
#[IsIdempotent]
#[IsOpenWorld]
class StatusPost extends InstagramTool
{
    use FormatsRascunho;

    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig) use ($request): array {
            $input = $request->validate([
                'rascunho_id' => ['nullable', 'string', 'regex:'.Rascunhos::ID_REGEX],
            ], [
                'rascunho_id.regex' => 'rascunho_id inválido.',
            ]);

            if (empty($input['rascunho_id'])) {
                return ['rascunhos' => array_map(fn (array $r): array => array_filter([
                    'rascunho_id' => $r['id'],
                    'status' => $r['status'],
                    'tipo' => $r['tipo'],
                    'legenda_inicio' => mb_substr((string) $r['legenda'], 0, 80),
                    'criado_em' => $r['criado_em'],
                    'link' => $r['link'] ?? null,
                ]), $this->rascunhos()->listar(10))];
            }

            $rascunho = $this->rascunhos()->achar($input['rascunho_id'])
                ?? throw new InstagramException('Rascunho '.$input['rascunho_id'].' não encontrado.');

            return $this->formatRascunho($this->publicador()->atualizar($rascunho));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rascunho_id' => $schema->string()
                ->description('O rascunho_id devolvido por ig_preparar_post. Omita para listar os recentes.'),
        ];
    }
}
