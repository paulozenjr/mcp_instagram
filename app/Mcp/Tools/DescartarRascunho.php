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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('ig_descartar_rascunho')]
#[Title('Descartar um rascunho de post')]
#[Description('Descarta um rascunho que não vai ser publicado, para ele não poder mais ir ao ar. Não mexe em posts já publicados.')]
#[IsIdempotent]
class DescartarRascunho extends InstagramTool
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

            return $this->formatRascunho($this->publicador()->descartar($input['rascunho_id']));
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rascunho_id' => $schema->string()->required(),
        ];
    }
}
