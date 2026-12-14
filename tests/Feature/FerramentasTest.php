<?php

namespace Tests\Feature;

use App\Mcp\Servers\InstagramServer;
use App\Mcp\Tools\ListarPosts;
use App\Mcp\Tools\MetricasConta;
use App\Mcp\Tools\MetricasPost;
use App\Mcp\Tools\Perfil;
use App\Mcp\Tools\VerPost;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FerramentasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['instagram.token' => 'TOKEN-SECRETO-123', 'instagram.account_id' => '17841400000000000']);
    }

    public function test_listar_posts_devolve_cursor_e_nunca_o_link_com_token(): void
    {
        Http::fake([
            'graph.facebook.com/v27.0/17841400000000000/media*' => Http::response([
                'data' => [[
                    'id' => '18000000000000001', 'caption' => 'Olá', 'media_type' => 'IMAGE', 'media_product_type' => 'FEED',
                    'permalink' => 'https://www.instagram.com/p/abc/', 'timestamp' => '2026-12-10T12:00:00+0000',
                    'like_count' => 12, 'comments_count' => 3,
                ]],
                'paging' => [
                    'cursors' => ['before' => 'B', 'after' => 'CURSOR-A'],
                    'next' => 'https://graph.facebook.com/v27.0/17841400000000000/media?access_token=TOKEN-SECRETO-123&after=CURSOR-A',
                ],
            ]),
        ]);

        $response = InstagramServer::tool(ListarPosts::class, ['limite' => 1]);

        $response->assertOk()
            ->assertSee('"proximo_cursor":"CURSOR-A"')
            ->assertSee('"curtidas":12')
            ->assertDontSee('TOKEN-SECRETO-123')
            ->assertDontSee('access_token');

        Http::assertSent(fn (Request $r) => $r['limit'] == 1 && $r['access_token'] === 'TOKEN-SECRETO-123');
    }

    public function test_listar_posts_valida_o_limite(): void
    {
        Http::fake();

        InstagramServer::tool(ListarPosts::class, ['limite' => 500])->assertHasErrors();
        Http::assertNothingSent();
    }

    public function test_ver_post_recusa_id_que_nao_e_numerico(): void
    {
        Http::fake();

        InstagramServer::tool(VerPost::class, ['post_id' => '../me/accounts'])->assertHasErrors(['post_id deve ser o ID numérico do post.']);
        Http::assertNothingSent();
    }

    public function test_ver_post_traz_itens_do_carrossel(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'id' => '18000000000000002', 'media_type' => 'CAROUSEL_ALBUM', 'media_product_type' => 'FEED',
                'children' => ['data' => [['id' => '1', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.example/1.jpg']]],
            ]),
        ]);

        InstagramServer::tool(VerPost::class, ['post_id' => '18000000000000002'])
            ->assertOk()->assertSee('"itens":[{"id":"1","tipo":"IMAGE","midia_url":"https://cdn.example/1.jpg"}]');
    }

    public function test_erro_da_meta_chega_limpo_sem_o_token(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Invalid OAuth access token - Cannot parse access token TOKEN-SECRETO-123', 'code' => 190],
            ], 400),
        ]);

        InstagramServer::tool(Perfil::class)
            ->assertHasErrors(['A Meta recusou a chamada (código 190)'])
            ->assertDontSee('TOKEN-SECRETO-123');
    }

    public function test_sem_token_configurado_explica_o_que_falta(): void
    {
        config(['instagram.token' => null]);
        Http::fake();

        InstagramServer::tool(Perfil::class)->assertHasErrors(['INSTAGRAM_TOKEN']);
        Http::assertNothingSent();
    }

    public function test_metricas_da_conta_separa_as_indisponiveis(): void
    {
        Http::fake(function (Request $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            if ($q['metric'] === 'profile_views') {
                return Http::response(['error' => ['message' => 'metric not supported', 'code' => 100]], 400);
            }

            return Http::response(['data' => [['name' => $q['metric'], 'total_value' => ['value' => 42]]]]);
        });

        InstagramServer::tool(MetricasConta::class, ['dias' => 7])
            ->assertOk()
            ->assertSee('"alcance":42')
            ->assertSee('"salvamentos":42')
            ->assertSee('"visitas_ao_perfil":"A Meta recusou a chamada (código 100): metric not supported"');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'metric_type=total_value') && str_contains($r->url(), 'period=day'));
        Http::assertSentCount(count(MetricasConta::METRICAS));
    }

    public function test_metricas_de_reels_incluem_tempo_assistido(): void
    {
        Http::fake(function (Request $r) {
            if (! str_contains($r->url(), '/insights')) {
                return Http::response(['id' => '18000000000000003', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS']);
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return Http::response(['data' => [['name' => $q['metric'], 'values' => [['value' => 7]]]]]);
        });

        InstagramServer::tool(MetricasPost::class, ['post_id' => '18000000000000003'])
            ->assertOk()
            ->assertSee('"formato":"REELS"')
            ->assertSee('"tempo_medio_assistido_ms":7')
            ->assertSee('"curtidas":7');
    }
}
