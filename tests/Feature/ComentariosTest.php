<?php

namespace Tests\Feature;

use App\Mcp\Servers\InstagramServer;
use App\Mcp\Tools\ListarComentarios;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComentariosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['instagram.token' => 'TOKEN-SECRETO-123', 'instagram.account_id' => '17841400000000000']);
    }

    /**
     * @param  list<array<string, mixed>>  $data
     * @return array<string, mixed>
     */
    protected function pagina(array $data, ?string $after = null): array
    {
        $out = ['data' => $data];
        if ($after !== null) {
            $out['paging'] = [
                'cursors' => ['before' => 'B', 'after' => $after],
                'next' => 'https://graph.facebook.com/v27.0/18100000000000123/comments?access_token=TOKEN-SECRETO-123&after='.$after,
            ];
        }

        return $out;
    }

    protected function fakeMeta(): void
    {
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), '/17841400000000000?')) {
                return Http::response(['id' => '17841400000000000', 'username' => 'minhaconta']);
            }

            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            if (($q['after'] ?? null) === 'PAG2') {
                return Http::response($this->pagina([
                    ['id' => '4', 'text' => 'mcp', 'username' => 'ana', 'timestamp' => '2026-12-13T10:00:00+0000', 'like_count' => 0],
                    ['id' => '5', 'text' => 'MCPs são legais', 'username' => 'caio', 'timestamp' => '2026-12-13T09:00:00+0000', 'like_count' => 0],
                ]));
            }

            return Http::response($this->pagina([
                ['id' => '1', 'text' => 'MCP!', 'username' => 'ana', 'timestamp' => '2026-12-14T10:00:00+0000', 'like_count' => 2,
                    'replies' => ['data' => [
                        ['id' => '1a', 'text' => 'Enviado no direct, MCP', 'username' => 'minhaconta', 'timestamp' => '2026-12-14T10:05:00+0000'],
                    ]]],
                ['id' => '2', 'text' => 'Quero! mçp', 'username' => 'Bruno', 'timestamp' => '2026-12-14T09:00:00+0000', 'like_count' => 0,
                    'replies' => ['data' => [
                        ['id' => '2a', 'text' => 'mcp também', 'username' => 'dani', 'timestamp' => '2026-12-14T09:10:00+0000'],
                    ]]],
                ['id' => '3', 'text' => 'Que carro lindo', 'username' => 'eva', 'timestamp' => '2026-12-14T08:00:00+0000', 'like_count' => 1],
            ], 'PAG2'));
        });
    }

    public function test_conta_a_palavra_em_todas_as_paginas_e_ignora_o_proprio_perfil(): void
    {
        $this->fakeMeta();

        InstagramServer::tool(ListarComentarios::class, ['post_id' => '18100000000000123', 'palavra' => 'MCP'])
            ->assertOk()
            ->assertSee('"comentarios_lidos":5')
            ->assertSee('"respostas_lidas":2')
            ->assertSee('"leu_todos":true')
            // ana (2x), Bruno (mçp), dani (resposta). "MCPs" não conta; o dono é ignorado.
            ->assertSee('"comentarios_com_a_palavra":4')
            ->assertSee('"pessoas_diferentes":3')
            ->assertSee('"ignorados_do_proprio_perfil":1')
            ->assertSee('"usernames_disponiveis":true')
            ->assertDontSee('TOKEN-SECRETO-123')
            ->assertDontSee('access_token');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/comments') && $r['limit'] == 50
            && str_contains($r['fields'], 'username') && str_contains($r['fields'], 'replies{'));
    }

    public function test_sem_respostas_conta_so_primeiro_nivel(): void
    {
        $this->fakeMeta();

        InstagramServer::tool(ListarComentarios::class, [
            'post_id' => '18100000000000123', 'palavra' => 'mcp', 'incluir_respostas' => false, 'mostrar_comentarios' => false,
        ])
            ->assertOk()
            ->assertSee('"comentarios_com_a_palavra":3')
            ->assertSee('"pessoas":["ana","Bruno"]')
            ->assertSee('"ignorados_do_proprio_perfil":0')
            ->assertDontSee('"comentarios_achados"')
            ->assertDontSee('Que carro lindo');
    }

    public function test_sem_palavra_le_uma_pagina_e_devolve_o_cursor(): void
    {
        $this->fakeMeta();

        InstagramServer::tool(ListarComentarios::class, ['post_id' => '18100000000000123', 'maximo' => 3])
            ->assertOk()
            ->assertSee('"comentarios_lidos":3')
            ->assertSee('"proximo_cursor":"PAG2"')
            ->assertSee('"leu_todos":false')
            ->assertSee('Que carro lindo')
            ->assertSee('"respostas":[{"id":"1a"');

        Http::assertSentCount(1);
    }

    public function test_avisa_quando_a_meta_nao_devolve_username(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['data' => [['id' => '9', 'text' => 'MCP', 'timestamp' => '2026-12-14T10:00:00+0000']]]),
        ]);

        InstagramServer::tool(ListarComentarios::class, ['post_id' => '18100000000000123', 'palavra' => 'MCP'])
            ->assertOk()
            ->assertSee('"usernames_disponiveis":false')
            ->assertSee('"comentarios_com_a_palavra":1')
            ->assertSee('"sem_username":1');
    }

    public function test_recusa_id_invalido_sem_chamar_a_meta(): void
    {
        Http::fake();

        InstagramServer::tool(ListarComentarios::class, ['post_id' => '../me/accounts'])
            ->assertHasErrors(['post_id deve ser o ID numérico do post.']);
        Http::assertNothingSent();
    }

    public function test_e_so_leitura(): void
    {
        $this->fakeMeta();

        InstagramServer::tool(ListarComentarios::class, ['post_id' => '18100000000000123', 'palavra' => 'MCP'])->assertOk();

        Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET');
    }
}
