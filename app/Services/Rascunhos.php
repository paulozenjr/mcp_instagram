<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Rascunhos de post guardados como arquivos JSON em storage/app/rascunhos.
 *
 * Arquivo em vez de tabela: é um usuário só, poucos rascunhos, e assim a
 * atualização no servidor não precisa rodar migração (o cPanel não tem terminal).
 *
 * O conteúdo de um rascunho (tipo, legenda, mídias, opções) não muda depois
 * de criado. A "impressão" é o SHA-256 desse conteúdo: a aprovação no painel
 * vale só para aquela impressão.
 */
class Rascunhos
{
    public const ID_REGEX = '/^[a-z0-9]{12}$/';

    public function __construct(protected string $pasta) {}

    public static function padrao(): self
    {
        return new self(storage_path('app/rascunhos'));
    }

    /**
     * @param  array<string, mixed>  $conteudo  tipo, legenda, itens, opcoes
     * @return array<string, mixed>
     */
    public function criar(array $conteudo): array
    {
        $agora = Carbon::now();

        $rascunho = [
            'id' => $this->novoId(),
            'tipo' => $conteudo['tipo'],
            'legenda' => $conteudo['legenda'],
            'itens' => $conteudo['itens'],
            'opcoes' => $conteudo['opcoes'] ?? [],
            'container_id' => null,
            'status' => 'preparando',
            'erro' => null,
            'criado_em' => $agora->toIso8601String(),
            // A Meta descarta o contêiner 24 h depois de criado.
            'expira_em' => $agora->copy()->addHours(24)->toIso8601String(),
            'aprovado_em' => null,
            'aprovado_impressao' => null,
            'publicado_em' => null,
            'post_id' => null,
            'link' => null,
        ];
        $rascunho['impressao'] = self::impressao($rascunho);

        $this->salvar($rascunho);

        return $rascunho;
    }

    /**
     * @param  array<string, mixed>  $r
     */
    public static function impressao(array $r): string
    {
        $itens = array_map(fn (array $i): array => [
            'tipo' => $i['tipo'] ?? null,
            'url' => $i['url'] ?? null,
            'texto_alternativo' => $i['texto_alternativo'] ?? null,
        ], $r['itens'] ?? []);

        return hash('sha256', (string) json_encode([
            $r['tipo'] ?? null, $r['legenda'] ?? null, $itens, $r['opcoes'] ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function achar(string $id): ?array
    {
        if (! preg_match(self::ID_REGEX, $id)) {
            return null;
        }

        $arquivo = $this->arquivo($id);
        if (! is_file($arquivo)) {
            return null;
        }

        $dados = json_decode((string) file_get_contents($arquivo), true);

        return is_array($dados) ? $dados : null;
    }

    /**
     * @param  array<string, mixed>  $rascunho
     */
    public function salvar(array $rascunho): void
    {
        $this->garantirPasta();

        $arquivo = $this->arquivo($rascunho['id']);
        $tmp = $arquivo.'.tmp';
        file_put_contents($tmp, json_encode($rascunho, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        rename($tmp, $arquivo);
    }

    /**
     * Rascunhos mais recentes primeiro.
     *
     * @return list<array<string, mixed>>
     */
    public function listar(int $limite = 20): array
    {
        if (! is_dir($this->pasta)) {
            return [];
        }

        $todos = [];
        foreach (glob($this->pasta.'/*.json') ?: [] as $arquivo) {
            $dados = json_decode((string) file_get_contents($arquivo), true);
            if (is_array($dados) && isset($dados['id'])) {
                $todos[] = $dados;
            }
        }

        usort($todos, fn ($a, $b) => strcmp((string) $b['criado_em'], (string) $a['criado_em']));

        return array_slice($todos, 0, $limite);
    }

    /**
     * Roda $callback com uma trava exclusiva do rascunho, para duas chamadas
     * ao mesmo tempo nunca publicarem o mesmo post duas vezes.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function comTrava(string $id, Closure $callback): mixed
    {
        $this->garantirPasta();

        $handle = fopen($this->pasta.'/'.$id.'.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Não consegui travar o rascunho.');
        }

        try {
            flock($handle, LOCK_EX);

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    protected function novoId(): string
    {
        do {
            $id = strtolower(Str::random(12));
            $id = preg_replace('/[^a-z0-9]/', 'x', $id) ?? $id;
        } while (is_file($this->arquivo($id)));

        return $id;
    }

    protected function arquivo(string $id): string
    {
        return $this->pasta.'/'.$id.'.json';
    }

    protected function garantirPasta(): void
    {
        if (! is_dir($this->pasta)) {
            mkdir($this->pasta, 0755, true);
        }
    }
}
