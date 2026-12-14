<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Publicação pela Content Publishing API da Meta, em dois passos:
 *
 *  1. preparar(): cria o(s) contêiner(es) na Meta e guarda um rascunho.
 *     Nada aparece no Instagram.
 *  2. publicar(): publica o contêiner pronto (media_publish). Só aqui o post
 *     vai ao ar.
 *
 * Entre os dois passos o Claude mostra a legenda e as mídias exatas e espera
 * o seu sim. O conteúdo do rascunho não muda depois de criado.
 */
class Publicador
{
    /** Códigos de erro da Meta que significam falta de permissão no token. */
    public const CODIGOS_PERMISSAO = [3, 10, 200, 210];

    public function __construct(
        protected InstagramClient $ig,
        protected Rascunhos $rascunhos,
    ) {}

    public static function avisoPermissao(): string
    {
        return 'O token da Meta não tem a permissão de publicar (instagram_content_publish). '
            .'No seu app da Meta, abra a configuração "API do Instagram (login unificado)", marque instagram_content_publish '
            .'em Editar permissões, gere o token de novo e troque INSTAGRAM_TOKEN no .env do servidor.';
    }

    public function exigirPublicacaoAtiva(): void
    {
        if (! config('instagram.publicacao_ativa')) {
            throw new InstagramException(
                'A publicação está desligada no servidor. Para ligar, mude INSTAGRAM_PUBLICACAO_ATIVA=true no .env (veja docs/INSTALACAO.md).'
            );
        }
    }

    /**
     * Uso do limite de publicação nas últimas 24 h. Também serve de teste da
     * permissão: a Meta só responde com instagram_content_publish no token.
     *
     * @return array{usados: int, limite: int|null, janela_horas: int|null, restantes: int|null}
     */
    public function limite(): array
    {
        try {
            $dados = $this->ig->get($this->ig->accountId().'/content_publishing_limit', [
                'fields' => 'quota_usage,config',
            ]);
        } catch (InstagramException $e) {
            if (in_array($e->metaCode, self::CODIGOS_PERMISSAO, true)) {
                throw new InstagramException(self::avisoPermissao().' (Resposta da Meta: '.$e->getMessage().')', $e->metaCode);
            }
            throw $e;
        }

        $linha = $dados['data'][0] ?? [];
        $usados = (int) ($linha['quota_usage'] ?? 0);
        $limite = isset($linha['config']['quota_total']) ? (int) $linha['config']['quota_total'] : null;
        $janela = isset($linha['config']['quota_duration']) ? intdiv((int) $linha['config']['quota_duration'], 3600) : null;

        return [
            'usados' => $usados,
            'limite' => $limite,
            'janela_horas' => $janela,
            'restantes' => $limite !== null ? max(0, $limite - $usados) : null,
        ];
    }

    /**
     * Cria os contêineres e o rascunho.
     *
     * @param  array{tipo: string, legenda: string, itens: list<array<string, mixed>>, opcoes?: array<string, mixed>}  $conteudo
     * @return array<string, mixed>
     */
    public function preparar(array $conteudo): array
    {
        $this->exigirPublicacaoAtiva();

        $rascunho = $this->rascunhos->criar($conteudo);
        $conta = $this->ig->accountId();

        try {
            if ($rascunho['tipo'] === 'carrossel') {
                $chamadas = [];
                foreach ($rascunho['itens'] as $i => $item) {
                    $chamadas[(string) $i] = [$conta.'/media', $item['tipo'] === 'video'
                        ? ['media_type' => 'VIDEO', 'video_url' => $item['url'], 'is_carousel_item' => true]
                        : ['image_url' => $item['url'], 'is_carousel_item' => true, 'alt_text' => $item['texto_alternativo'] ?? null]];
                }

                $erros = [];
                foreach ($this->ig->postMany($chamadas) as $i => $res) {
                    if ($res['ok'] && isset($res['data']['id'])) {
                        $rascunho['itens'][(int) $i]['container_id'] = (string) $res['data']['id'];
                    } else {
                        $erros[] = 'item '.((int) $i + 1).': '.($res['error'] ?? 'sem ID na resposta');
                    }
                }

                if ($erros !== []) {
                    throw new InstagramException('A Meta recusou itens do carrossel. '.implode(' | ', $erros));
                }
            } else {
                $item = $rascunho['itens'][0];
                $params = $rascunho['tipo'] === 'reel'
                    ? [
                        'media_type' => 'REELS',
                        'video_url' => $item['url'],
                        'caption' => $rascunho['legenda'],
                        'share_to_feed' => (bool) ($rascunho['opcoes']['compartilhar_no_feed'] ?? true),
                        'cover_url' => $rascunho['opcoes']['capa_url'] ?? null,
                    ]
                    : [
                        'image_url' => $item['url'],
                        'caption' => $rascunho['legenda'],
                        'alt_text' => $item['texto_alternativo'] ?? null,
                    ];

                $res = $this->ig->post($conta.'/media', $params);
                $rascunho['container_id'] = (string) ($res['id'] ?? '');
                if ($rascunho['container_id'] === '') {
                    throw new InstagramException('A Meta não devolveu o ID do contêiner.');
                }
            }
        } catch (InstagramException $e) {
            $rascunho['status'] = 'erro';
            $rascunho['erro'] = $this->mensagemErro($e);
            $this->rascunhos->salvar($rascunho);

            return $rascunho;
        }

        $this->rascunhos->salvar($rascunho);

        return $this->atualizar($rascunho);
    }

    /**
     * Consulta a Meta e avança o rascunho: carrossel ganha o contêiner
     * principal quando todos os itens ficam prontos; o status vira
     * pronto, erro ou expirado conforme a Meta.
     *
     * @param  array<string, mixed>  $rascunho
     * @return array<string, mixed>
     */
    public function atualizar(array $rascunho): array
    {
        if (! in_array($rascunho['status'], ['preparando', 'pronto'], true)) {
            return $rascunho;
        }

        if (Carbon::parse($rascunho['expira_em'])->isPast()) {
            $rascunho['status'] = 'expirado';
            $this->rascunhos->salvar($rascunho);

            return $rascunho;
        }

        try {
            if ($rascunho['tipo'] === 'carrossel' && empty($rascunho['container_id'])) {
                $rascunho = $this->avancarCarrossel($rascunho);
                if (empty($rascunho['container_id'])) {
                    $this->rascunhos->salvar($rascunho);

                    return $rascunho;
                }
            }

            $estado = $this->ig->get((string) $rascunho['container_id'], ['fields' => 'status_code,status']);
            $rascunho = $this->aplicarStatus($rascunho, (string) ($estado['status_code'] ?? ''), $estado['status'] ?? null);
        } catch (InstagramException $e) {
            // Falha ao consultar não estraga o rascunho: fica como estava.
            $rascunho['aviso'] = $this->mensagemErro($e);

            return $rascunho;
        }

        $this->rascunhos->salvar($rascunho);

        return $rascunho;
    }

    /**
     * @param  array<string, mixed>  $rascunho
     * @return array<string, mixed>
     */
    protected function avancarCarrossel(array $rascunho): array
    {
        $chamadas = [];
        foreach ($rascunho['itens'] as $i => $item) {
            $chamadas[(string) $i] = [(string) $item['container_id'], ['fields' => 'status_code,status']];
        }

        $todosProntos = true;
        foreach ($this->ig->getMany($chamadas) as $i => $res) {
            $i = (int) $i;
            if (! $res['ok']) {
                $todosProntos = false;
                $rascunho['aviso'] = 'item '.($i + 1).': '.$res['error'];

                continue;
            }

            $codigo = (string) ($res['data']['status_code'] ?? '');
            $rascunho['itens'][$i]['status'] = $codigo;

            if (in_array($codigo, ['ERROR', 'EXPIRED'], true)) {
                $rascunho['status'] = $codigo === 'ERROR' ? 'erro' : 'expirado';
                $rascunho['erro'] = 'A Meta não conseguiu processar o item '.($i + 1)
                    .($codigo === 'ERROR' ? ' (código '.($res['data']['status'] ?? '?').'). Confira se a URL abre direto o arquivo e se a imagem é JPEG.' : ' (expirou).');

                return $rascunho;
            }
            if ($codigo !== 'FINISHED') {
                $todosProntos = false;
            }
        }

        if ($todosProntos) {
            $ids = array_map(fn (array $i): string => (string) $i['container_id'], $rascunho['itens']);
            $res = $this->ig->post($this->ig->accountId().'/media', [
                'media_type' => 'CAROUSEL',
                'children' => implode(',', $ids),
                'caption' => $rascunho['legenda'],
            ]);
            $rascunho['container_id'] = (string) ($res['id'] ?? '');
            if ($rascunho['container_id'] === '') {
                throw new InstagramException('A Meta não devolveu o ID do carrossel.');
            }
            $this->rascunhos->salvar($rascunho);
        }

        return $rascunho;
    }

    /**
     * @param  array<string, mixed>  $rascunho
     * @return array<string, mixed>
     */
    protected function aplicarStatus(array $rascunho, string $codigo, mixed $detalhe): array
    {
        $rascunho['status_meta'] = $codigo;
        unset($rascunho['aviso']);

        switch ($codigo) {
            case 'FINISHED':
                $rascunho['status'] = 'pronto';
                break;
            case 'IN_PROGRESS':
            case '':
                $rascunho['status'] = 'preparando';
                break;
            case 'ERROR':
                $rascunho['status'] = 'erro';
                $rascunho['erro'] = 'A Meta não conseguiu processar a mídia (código '.($detalhe ?? '?').'). '
                    .'Confira se a URL abre direto o arquivo, se a foto é JPEG e se o vídeo segue as especificações de reels.';
                break;
            case 'EXPIRED':
                $rascunho['status'] = 'expirado';
                break;
            case 'PUBLISHED':
                // Publicado (por exemplo, numa chamada anterior que caiu antes de responder).
                $rascunho['status'] = 'publicado';
                $rascunho['publicado_em'] ??= Carbon::now()->toIso8601String();
                break;
        }

        return $rascunho;
    }

    /**
     * Publica o rascunho. Nunca publica duas vezes o mesmo rascunho.
     *
     * @return array<string, mixed>
     */
    public function publicar(string $id): array
    {
        return $this->rascunhos->comTrava($id, function () use ($id): array {
            $rascunho = $this->rascunhos->achar($id)
                ?? throw new InstagramException('Rascunho '.$id.' não encontrado.');

            if ($rascunho['status'] === 'publicado') {
                $rascunho['ja_estava_publicado'] = true;

                return $rascunho;
            }

            $this->exigirPublicacaoAtiva();

            if ($rascunho['status'] === 'descartado') {
                throw new InstagramException('Esse rascunho foi descartado. Prepare outro com ig_preparar_post.');
            }

            if (Rascunhos::impressao($rascunho) !== $rascunho['impressao']) {
                throw new InstagramException('O conteúdo do rascunho não confere com o que foi preparado. Prepare de novo.');
            }

            if (config('instagram.aprovacao_no_painel') && ($rascunho['aprovado_impressao'] ?? null) !== $rascunho['impressao']) {
                throw new InstagramException(
                    'Este servidor exige aprovação no painel. Abra '.url('/rascunhos/'.$id).', confira e toque em Aprovar; depois peça para publicar de novo.'
                );
            }

            $rascunho = $this->atualizar($rascunho);

            if ($rascunho['status'] === 'publicado') {
                $rascunho['ja_estava_publicado'] = true;

                return $rascunho;
            }
            if ($rascunho['status'] !== 'pronto') {
                $motivo = match ($rascunho['status']) {
                    'preparando' => 'A Meta ainda está processando a mídia. Confira com ig_status_post em cerca de 1 minuto.',
                    'expirado' => 'O rascunho expirou (a Meta guarda o contêiner por 24 horas). Prepare de novo.',
                    default => 'O rascunho está com erro: '.($rascunho['erro'] ?? 'sem detalhe').'.',
                };
                throw new InstagramException($motivo.(isset($rascunho['aviso']) ? ' ('.$rascunho['aviso'].')' : ''));
            }

            $limite = $this->limite();
            if ($limite['restantes'] !== null && $limite['restantes'] <= 0) {
                throw new InstagramException(
                    'O limite de publicação da Meta foi atingido ('.$limite['usados'].' de '.$limite['limite'].' em '.$limite['janela_horas'].' h). Tente mais tarde.'
                );
            }

            try {
                $res = $this->ig->post($this->ig->accountId().'/media_publish', [
                    'creation_id' => $rascunho['container_id'],
                ]);
            } catch (InstagramException $e) {
                throw new InstagramException($this->mensagemErro($e), $e->metaCode);
            }

            $rascunho['status'] = 'publicado';
            $rascunho['publicado_em'] = Carbon::now()->toIso8601String();
            $rascunho['post_id'] = isset($res['id']) ? (string) $res['id'] : null;
            $this->rascunhos->salvar($rascunho);

            if ($rascunho['post_id']) {
                try {
                    $post = $this->ig->get($rascunho['post_id'], ['fields' => 'permalink']);
                    $rascunho['link'] = $post['permalink'] ?? null;
                    $this->rascunhos->salvar($rascunho);
                } catch (InstagramException) {
                    // O post já está no ar; o link aparece depois em ig_listar_posts.
                }
            }

            return $rascunho;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function descartar(string $id): array
    {
        return $this->rascunhos->comTrava($id, function () use ($id): array {
            $rascunho = $this->rascunhos->achar($id)
                ?? throw new InstagramException('Rascunho '.$id.' não encontrado.');

            if ($rascunho['status'] !== 'publicado') {
                $rascunho['status'] = 'descartado';
                $this->rascunhos->salvar($rascunho);
            }

            return $rascunho;
        });
    }

    /**
     * Aprovação pelo botão do painel: vale só para o conteúdo visto.
     *
     * @return array<string, mixed>
     */
    public function aprovarNoPainel(string $id, string $impressaoVista): array
    {
        return $this->rascunhos->comTrava($id, function () use ($id, $impressaoVista): array {
            $rascunho = $this->rascunhos->achar($id)
                ?? throw new InstagramException('Rascunho '.$id.' não encontrado.');

            if (! hash_equals($rascunho['impressao'], $impressaoVista) || Rascunhos::impressao($rascunho) !== $rascunho['impressao']) {
                throw new InstagramException('O rascunho mudou desde que a página foi aberta. Recarregue e confira de novo.');
            }

            $rascunho['aprovado_em'] = Carbon::now()->toIso8601String();
            $rascunho['aprovado_impressao'] = $rascunho['impressao'];
            $this->rascunhos->salvar($rascunho);

            return $rascunho;
        });
    }

    protected function mensagemErro(InstagramException $e): string
    {
        if (in_array($e->metaCode, self::CODIGOS_PERMISSAO, true)) {
            return self::avisoPermissao().' (Resposta da Meta: '.$e->getMessage().')';
        }

        return $e->getMessage();
    }
}
