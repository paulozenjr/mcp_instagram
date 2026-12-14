<?php

namespace Tests\Feature;

use App\Mcp\Servers\InstagramServer;
use App\Mcp\Tools\DescartarRascunho;
use App\Mcp\Tools\ImportarImagem;
use App\Mcp\Tools\LimitePublicacao;
use App\Mcp\Tools\PrepararPost;
use App\Mcp\Tools\PublicarPost;
use App\Mcp\Tools\SeguidoresOnline;
use App\Mcp\Tools\StatusPost;
use App\Models\User;
use App\Services\Rascunhos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicacaoTest extends TestCase
{
    use RefreshDatabase;

    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/insta-teste-'.uniqid();
        File::ensureDirectoryExists($this->tmp.'/public');
        $this->app->usePublicPath($this->tmp.'/public');
        $this->app->bind(Rascunhos::class, fn () => new Rascunhos($this->tmp.'/rascunhos'));

        config([
            'instagram.token' => 'TOKEN-SECRETO-123',
            'instagram.account_id' => '17841400000000000',
            'instagram.publicacao_ativa' => true,
            'instagram.aprovacao_no_painel' => false,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /**
     * Meta simulada. $status: status_code dos contêineres; $publicar: resposta do media_publish.
     *
     * @param  array<string, string>  $status
     */
    protected function fakeMeta(array $status = [], int $quota = 3, ?array $limiteErro = null): void
    {
        $contador = 0;

        Http::fake(function (Request $r) use (&$contador, $status, $quota, $limiteErro) {
            $url = $r->url();

            if ($r->method() === 'POST' && str_ends_with(parse_url($url, PHP_URL_PATH), '/media_publish')) {
                return Http::response(['id' => '18099999999999999']);
            }
            if ($r->method() === 'POST' && str_ends_with(parse_url($url, PHP_URL_PATH), '/media')) {
                $contador++;
                $tipo = $r['media_type'] ?? 'IMG';

                return Http::response(['id' => $tipo === 'CAROUSEL' ? '1790000000000999' : '179000000000000'.$contador]);
            }
            if (str_contains($url, '/content_publishing_limit')) {
                return $limiteErro
                    ? Http::response(['error' => $limiteErro], 400)
                    : Http::response(['data' => [['quota_usage' => $quota, 'config' => ['quota_total' => 50, 'quota_duration' => 86400]]]]);
            }
            if (str_contains($url, '18099999999999999')) {
                return Http::response(['permalink' => 'https://www.instagram.com/p/NOVO/', 'id' => '18099999999999999']);
            }
            if (preg_match('#/v27\.0/(\d+)\?#', $url, $m) && str_contains($url, 'status_code')) {
                return Http::response(['id' => $m[1], 'status_code' => $status[$m[1]] ?? 'FINISHED', 'status' => 'Finished: Media has been uploaded and it is ready to be published.']);
            }

            return Http::response(['error' => ['message' => 'rota não simulada: '.$url, 'code' => 1]], 400);
        });
    }

    protected function prepararFoto(array $extra = []): string
    {
        $resposta = InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'foto',
            'legenda' => 'Bom dia! #cafe',
            'midias' => [['tipo' => 'imagem', 'url' => 'https://mcp.exemplo.com.br/midia/abc.jpg', 'texto_alternativo' => 'Xícara de café']],
            ...$extra,
        ]);
        $resposta->assertOk();

        return app(Rascunhos::class)->listar(1)[0]['id'];
    }

    public function test_com_publicacao_desligada_nada_e_enviado(): void
    {
        config(['instagram.publicacao_ativa' => false]);
        Http::fake();

        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'foto', 'legenda' => 'x',
            'midias' => [['tipo' => 'imagem', 'url' => 'https://exemplo.com/a.jpg']],
        ])->assertHasErrors(['INSTAGRAM_PUBLICACAO_ATIVA']);

        Http::assertNothingSent();
    }

    public function test_preparar_foto_cria_conteiner_e_nao_publica(): void
    {
        $this->fakeMeta();

        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'foto',
            'legenda' => 'Bom dia! #cafe',
            'midias' => [['tipo' => 'imagem', 'url' => 'https://mcp.exemplo.com.br/midia/abc.jpg', 'texto_alternativo' => 'Xícara de café']],
        ])->assertOk()
            ->assertSee('"status":"pronto"')
            ->assertSee('Bom dia! #cafe')
            ->assertSee('sim explícito')
            ->assertDontSee('TOKEN-SECRETO-123');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/17841400000000000/media')
            && $r['image_url'] === 'https://mcp.exemplo.com.br/midia/abc.jpg'
            && $r['caption'] === 'Bom dia! #cafe'
            && $r['alt_text'] === 'Xícara de café');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'media_publish'));
    }

    public function test_publicar_publica_uma_vez_e_devolve_o_link(): void
    {
        $this->fakeMeta();
        $id = $this->prepararFoto();

        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])
            ->assertOk()
            ->assertSee('"status":"publicado"')
            ->assertSee('https://www.instagram.com/p/NOVO/');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'media_publish') && $r['creation_id'] === '1790000000000001');

        // Segunda chamada: não publica de novo.
        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])
            ->assertOk()->assertSee('"ja_estava_publicado":true');

        $publicacoes = collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), 'media_publish'));
        $this->assertCount(1, $publicacoes);
    }

    public function test_carrossel_cria_itens_e_depois_o_conteiner_principal(): void
    {
        $this->fakeMeta();

        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'carrossel',
            'legenda' => 'Antes e depois',
            'midias' => [
                ['tipo' => 'imagem', 'url' => 'https://exemplo.com/1.jpg', 'texto_alternativo' => 'Antes'],
                ['tipo' => 'video', 'url' => 'https://exemplo.com/2.mp4'],
            ],
        ])->assertOk()->assertSee('"status":"pronto"');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && ($r['is_carousel_item'] ?? null) === 'true' && ($r['image_url'] ?? null) === 'https://exemplo.com/1.jpg' && ! isset($r['caption']));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && ($r['media_type'] ?? null) === 'VIDEO' && ($r['is_carousel_item'] ?? null) === 'true');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && ($r['media_type'] ?? null) === 'CAROUSEL'
            && $r['caption'] === 'Antes e depois'
            && count(explode(',', $r['children'])) === 2);
    }

    public function test_carrossel_espera_video_processar_antes_do_conteiner_principal(): void
    {
        $this->fakeMeta(['1790000000000002' => 'IN_PROGRESS']);

        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'carrossel', 'legenda' => 'x',
            'midias' => [['tipo' => 'imagem', 'url' => 'https://exemplo.com/1.jpg'], ['tipo' => 'video', 'url' => 'https://exemplo.com/2.mp4']],
        ])->assertOk()->assertSee('"status":"preparando"');

        Http::assertNotSent(fn (Request $r) => ($r['media_type'] ?? null) === 'CAROUSEL');
    }

    public function test_reel_em_processamento_nao_pode_ser_publicado(): void
    {
        $this->fakeMeta(['1790000000000001' => 'IN_PROGRESS']);

        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'reel', 'legenda' => 'Meu reel',
            'midias' => [['tipo' => 'video', 'url' => 'https://exemplo.com/v.mp4']],
            'compartilhar_no_feed' => false,
        ])->assertOk()->assertSee('"status":"preparando"');

        Http::assertSent(fn (Request $r) => ($r['media_type'] ?? null) === 'REELS' && $r['share_to_feed'] === 'false' && $r['video_url'] === 'https://exemplo.com/v.mp4');

        $id = app(Rascunhos::class)->listar(1)[0]['id'];

        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])->assertHasErrors(['processando']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'media_publish'));
    }

    public function test_aprovacao_no_painel_trava_ate_aprovar(): void
    {
        config(['instagram.aprovacao_no_painel' => true]);
        $this->fakeMeta();
        $id = $this->prepararFoto();

        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])->assertHasErrors(['aprovação no painel']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'media_publish'));

        $user = User::factory()->create();
        $r = app(Rascunhos::class)->achar($id);

        $this->actingAs($user)->get('/rascunhos/'.$id)->assertOk()->assertSee('Aprovar este post')->assertSee('Bom dia!');
        $this->actingAs($user)->post('/rascunhos/'.$id.'/aprovar', ['impressao' => str_repeat('0', 64)])->assertSessionHasErrors();
        $this->actingAs($user)->post('/rascunhos/'.$id.'/aprovar', ['impressao' => $r['impressao']])->assertSessionHasNoErrors();

        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])->assertOk()->assertSee('"status":"publicado"');
    }

    public function test_rascunho_descartado_nao_publica(): void
    {
        $this->fakeMeta();
        $id = $this->prepararFoto();

        InstagramServer::tool(DescartarRascunho::class, ['rascunho_id' => $id])->assertOk()->assertSee('"status":"descartado"');
        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])->assertHasErrors(['descartado']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'media_publish'));
    }

    public function test_limite_atingido_nao_publica(): void
    {
        $this->fakeMeta([], 50);
        $id = $this->prepararFoto();

        InstagramServer::tool(PublicarPost::class, ['rascunho_id' => $id])->assertHasErrors(['limite de publicação']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'media_publish'));
    }

    public function test_sem_permissao_de_publicar_explica_o_que_fazer(): void
    {
        $this->fakeMeta([], 0, ['message' => '(#10) Application does not have permission for this action', 'code' => 10]);

        InstagramServer::tool(LimitePublicacao::class)
            ->assertHasErrors(['instagram_content_publish'])
            ->assertDontSee('TOKEN-SECRETO-123');
    }

    public function test_limite_mostra_uso(): void
    {
        $this->fakeMeta([], 4);

        InstagramServer::tool(LimitePublicacao::class)->assertOk()
            ->assertSee('"usados":4')->assertSee('"restantes":46')->assertSee('"publicacao_ligada_no_servidor":true');
    }

    public function test_validacao_do_post(): void
    {
        Http::fake();

        InstagramServer::tool(PrepararPost::class, ['tipo' => 'foto', 'midias' => [['tipo' => 'video', 'url' => 'https://e.com/v.mp4']]])
            ->assertHasErrors(['Foto leva exatamente 1 mídia do tipo imagem.']);
        InstagramServer::tool(PrepararPost::class, ['tipo' => 'carrossel', 'midias' => [['tipo' => 'imagem', 'url' => 'https://e.com/a.jpg']]])
            ->assertHasErrors(['Carrossel leva de 2 a 10 mídias.']);
        InstagramServer::tool(PrepararPost::class, ['tipo' => 'foto', 'midias' => [['tipo' => 'imagem', 'url' => 'http://e.com/a.jpg']]])
            ->assertHasErrors(['Cada mídia precisa de uma URL https.']);
        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'foto', 'legenda' => str_repeat('#tag ', 31),
            'midias' => [['tipo' => 'imagem', 'url' => 'https://e.com/a.jpg']],
        ])->assertHasErrors(['A legenda passa de 30 hashtags.']);

        Http::assertNothingSent();
    }

    public function test_status_lista_rascunhos_e_recusa_id_invalido(): void
    {
        $this->fakeMeta();
        $this->prepararFoto();

        InstagramServer::tool(StatusPost::class)->assertOk()->assertSee('"rascunhos":[{"rascunho_id"');
        InstagramServer::tool(StatusPost::class, ['rascunho_id' => '../../.env'])->assertHasErrors(['rascunho_id inválido.']);
    }

    public function test_erro_da_meta_ao_preparar_vira_rascunho_com_erro(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Only photo or video can be accepted as media type.', 'code' => 9004, 'error_user_msg' => 'A imagem não é JPEG.']], 400)]);

        InstagramServer::tool(PrepararPost::class, [
            'tipo' => 'foto', 'midias' => [['tipo' => 'imagem', 'url' => 'https://e.com/a.png']],
        ])->assertOk()->assertSee('"status":"erro"')->assertSee('A imagem não é JPEG.');
    }

    public function test_importar_imagem_converte_png_para_jpeg(): void
    {
        $img = imagecreatetruecolor(2000, 1600);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        Http::fake(['93.184.215.14/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

        $resposta = InstagramServer::tool(ImportarImagem::class, ['url' => 'https://93.184.215.14/arte.png']);
        $resposta->assertOk()->assertSee('"largura":1440')->assertSee('"altura":1152')->assertSee('https://mcp.exemplo.com.br/midia/');

        $arquivos = glob($this->tmp.'/public/midia/*.jpg');
        $this->assertCount(1, $arquivos);
        $this->assertSame(IMAGETYPE_JPEG, getimagesize($arquivos[0])[2]);
        $this->assertFileExists($this->tmp.'/public/midia/.htaccess');
    }

    public function test_importar_imagem_recusa_endereco_interno(): void
    {
        Http::fake();

        InstagramServer::tool(ImportarImagem::class, ['url' => 'https://127.0.0.1/a.png'])->assertHasErrors(['endereço interno']);
        InstagramServer::tool(ImportarImagem::class, ['url' => 'https://10.0.0.5/a.png'])->assertHasErrors(['endereço interno']);
        Http::assertNothingSent();
    }

    public function test_seguidores_online_converte_para_horario_de_brasilia(): void
    {
        // Dia que começa 07:00 UTC (meia-noite no Pacífico, horário de verão).
        $horas = [];
        for ($h = 0; $h < 24; $h++) {
            $horas[(string) $h] = 100 + $h;
        }
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [[
            'name' => 'online_followers', 'period' => 'lifetime',
            'values' => [
                ['value' => $horas, 'end_time' => '2026-12-11T07:00:00+0000'],
                ['value' => [], 'end_time' => '2026-12-12T07:00:00+0000'],
            ],
        ]]])]);

        // Hora 0 da Meta = 07:00 UTC = 04h em Brasília; hora 23 = 06:00 UTC do dia seguinte = 03h.
        InstagramServer::tool(SeguidoresOnline::class, ['dias' => 7])
            ->assertOk()
            ->assertSee('"dias_com_dados":1')
            ->assertSee('"04h":100')
            ->assertSee('"03h":123')
            ->assertSee('"melhores_horarios":["03h","02h","01h"]');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'metric=online_followers') && str_contains($r->url(), 'period=lifetime'));
    }

    public function test_paginas_do_painel_exigem_login(): void
    {
        $this->get('/rascunhos')->assertRedirect('/login');
        $this->get('/midias')->assertRedirect('/login');
    }

    public function test_envio_de_midia_pelo_painel(): void
    {
        $user = User::factory()->create();
        $img = imagecreatetruecolor(1080, 1350);
        $caminho = $this->tmp.'/foto.png';
        imagepng($img, $caminho);

        $this->actingAs($user)->post('/midias', [
            'arquivo' => new UploadedFile($caminho, 'foto.png', 'image/png', null, true),
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertCount(1, glob($this->tmp.'/public/midia/*.jpg'));
        $this->actingAs($user)->get('/midias')->assertOk()->assertSee('/midia/');

        $this->actingAs($user)->post('/midias', [
            'arquivo' => UploadedFile::fake()->create('x.php', 1, 'application/x-php'),
        ])->assertSessionHasErrors('arquivo');
    }
}
