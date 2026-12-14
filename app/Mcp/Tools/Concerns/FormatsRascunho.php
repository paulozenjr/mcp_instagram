<?php

namespace App\Mcp\Tools\Concerns;

use App\Services\Publicador;
use App\Services\Rascunhos;

trait FormatsRascunho
{
    protected function publicador(): Publicador
    {
        return app(Publicador::class);
    }

    protected function rascunhos(): Rascunhos
    {
        return app(Rascunhos::class);
    }

    /**
     * O que o Claude mostra ao usuário: tudo o que vai ao ar, exatamente.
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    protected function formatRascunho(array $r): array
    {
        return array_filter([
            'rascunho_id' => $r['id'],
            'status' => $r['status'],
            'tipo' => $r['tipo'],
            'legenda' => $r['legenda'],
            'midias' => array_map(fn (array $i): array => array_filter([
                'tipo' => $i['tipo'],
                'url' => $i['url'],
                'texto_alternativo' => $i['texto_alternativo'] ?? null,
                'status_meta' => $i['status'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''), $r['itens']),
            'opcoes' => $r['opcoes'] ?: null,
            'erro' => $r['erro'] ?? null,
            'aviso' => $r['aviso'] ?? null,
            'criado_em' => $r['criado_em'],
            'expira_em' => in_array($r['status'], ['preparando', 'pronto'], true) ? $r['expira_em'] : null,
            'aprovado_no_painel' => ($r['aprovado_impressao'] ?? null) === $r['impressao'] ? ($r['aprovado_em'] ?? true) : null,
            'pagina_do_rascunho' => url('/rascunhos/'.$r['id']),
            'publicado_em' => $r['publicado_em'] ?? null,
            'post_id' => $r['post_id'] ?? null,
            'link' => $r['link'] ?? null,
            'ja_estava_publicado' => $r['ja_estava_publicado'] ?? null,
            'proximo_passo' => $this->proximoPasso($r),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, mixed>  $r
     */
    protected function proximoPasso(array $r): string
    {
        $painel = config('instagram.aprovacao_no_painel')
            ? ' Este servidor também exige o botão Aprovar na pagina_do_rascunho antes de publicar.'
            : '';

        return match ($r['status']) {
            'pronto' => 'Mostre ao usuário a legenda completa e cada mídia exatamente como estão aqui e pergunte se pode publicar este post. '
                .'Só chame ig_publicar_post com este rascunho_id depois de um sim explícito do usuário para este post; nunca publique por conta própria nem para testar.'.$painel,
            'preparando' => 'A Meta ainda está processando (vídeos levam alguns minutos). Confira com ig_status_post em cerca de 1 minuto, no máximo 5 vezes. Nada foi publicado.',
            'erro' => 'Nada foi publicado. Corrija a mídia ou a legenda e prepare outro rascunho com ig_preparar_post.',
            'expirado' => 'Nada foi publicado e o rascunho expirou. Prepare de novo com ig_preparar_post.',
            'descartado' => 'Rascunho descartado. Nada foi publicado.',
            'publicado' => 'Post publicado. Passe o link ao usuário.',
            default => '',
        };
    }
}
