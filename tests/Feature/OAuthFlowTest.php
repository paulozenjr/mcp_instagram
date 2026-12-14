<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

class OAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(Passport::keyPath('oauth-private.key'))) {
            Artisan::call('passport:keys');
        }

        config(['app.url' => 'https://mcp.exemplo.com.br', 'instagram.token' => 'TOKEN-SECRETO-123', 'instagram.account_id' => '17841400000000000']);
    }

    public function test_descoberta_oauth_aponta_para_o_proprio_servidor(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertJsonPath('resource', 'https://mcp.exemplo.com.br/mcp')
            ->assertJsonPath('authorization_servers.0', 'https://mcp.exemplo.com.br');

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('authorization_endpoint', 'https://mcp.exemplo.com.br/oauth/authorize')
            ->assertJsonPath('token_endpoint', 'https://mcp.exemplo.com.br/oauth/token')
            ->assertJsonPath('registration_endpoint', 'https://mcp.exemplo.com.br/oauth/register')
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256');
    }

    public function test_mcp_sem_token_responde_401_com_www_authenticate(): void
    {
        $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

        $response->assertStatus(401);
        $this->assertStringContainsString(
            'resource_metadata="https://mcp.exemplo.com.br/.well-known/oauth-protected-resource/mcp"',
            (string) $response->headers->get('WWW-Authenticate'),
        );
    }

    public function test_get_no_mcp_responde_405(): void
    {
        $this->get('/mcp')->assertStatus(405);
    }

    public function test_registro_recusa_redirecionamento_fora_do_claude(): void
    {
        $this->postJson('/oauth/register', [
            'client_name' => 'Malicioso',
            'redirect_uris' => ['https://evil.example.com/callback'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
    }

    public function test_fluxo_completo_do_claude_ate_chamar_uma_ferramenta(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.com', 'password' => bcrypt('senha-muito-forte')]);

        // 1. Claude registra o cliente automaticamente (DCR).
        $redirect = 'https://claude.ai/api/mcp/auth_callback';
        $client = $this->postJson('/oauth/register', [
            'client_name' => 'Claude',
            'redirect_uris' => [$redirect],
        ])->assertStatus(201)->json();

        // 2. Claude abre a tela de autorização; sem login, vai para /login.
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $client['client_id'],
            'redirect_uri' => $redirect,
            'scope' => 'mcp:use',
            'state' => 'xyz',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        $this->get('/oauth/authorize?'.$query)->assertRedirect(route('login'));

        // 3. Login e volta para a autorização.
        $voltou = (string) $this->post('/login', ['email' => 'admin@example.com', 'password' => 'senha-muito-forte'])
            ->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://mcp.exemplo.com.br/oauth/authorize?', $voltou);

        $page = $this->get('/oauth/authorize?'.$query)->assertOk()->assertSee('Autorizar Claude?');
        preg_match('/name="auth_token" value="([^"]+)"/', $page->getContent(), $m);

        // 4. Aprovação devolve o código ao Claude.
        $approve = $this->post('/oauth/authorize', [
            'state' => '',
            'client_id' => $client['client_id'],
            'auth_token' => $m[1],
        ]);
        $location = (string) $approve->headers->get('Location');
        $this->assertStringStartsWith($redirect.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('xyz', $params['state']);

        // 5. Troca do código por token, com PKCE.
        $token = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client['client_id'],
            'redirect_uri' => $redirect,
            'code_verifier' => $verifier,
            'code' => $params['code'],
        ])->assertOk()->json();

        $this->assertArrayHasKey('access_token', $token);
        $this->assertArrayHasKey('refresh_token', $token);

        // 6. Chamadas MCP com o token (nova "sessão" de teste, sem cookie).
        $this->app['auth']->forgetGuards();
        $headers = ['Authorization' => 'Bearer '.$token['access_token'], 'Accept' => 'application/json, text/event-stream'];

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'teste', 'version' => '1']],
        ], $headers)->assertOk()->assertJsonPath('result.serverInfo.name', 'Instagram MCP');

        $tools = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $headers)
            ->assertOk()->json('result.tools');
        $nomes = array_column($tools, 'name');
        sort($nomes);
        $this->assertSame([
            'ig_descartar_rascunho', 'ig_importar_imagem', 'ig_limite_publicacao', 'ig_listar_comentarios', 'ig_listar_posts', 'ig_metricas_conta',
            'ig_metricas_post', 'ig_perfil', 'ig_preparar_post', 'ig_publicar_post', 'ig_seguidores_online', 'ig_status_post', 'ig_ver_post',
        ], $nomes);

        $leitura = ['ig_limite_publicacao', 'ig_listar_comentarios', 'ig_listar_posts', 'ig_metricas_conta', 'ig_metricas_post', 'ig_perfil', 'ig_seguidores_online', 'ig_ver_post'];
        foreach ($tools as $tool) {
            $somenteLeitura = (bool) ($tool['annotations']['readOnlyHint'] ?? false);
            $this->assertSame(in_array($tool['name'], $leitura, true), $somenteLeitura, $tool['name'].': readOnlyHint errado');
        }
        $publicar = collect($tools)->firstWhere('name', 'ig_publicar_post');
        $this->assertTrue($publicar['annotations']['destructiveHint']);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '17841400000000000', 'username' => 'minhaconta', 'media_count' => 1007, 'followers_count' => 500]),
        ]);

        $call = $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
            'params' => ['name' => 'ig_perfil', 'arguments' => (object) []],
        ], $headers)->assertOk();

        $texto = $call->json('result.content.0.text');
        $this->assertStringContainsString('"usuario":"minhaconta"', $texto);
        $this->assertStringNotContainsString('TOKEN-SECRETO-123', $call->getContent());

        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://graph.facebook.com/v27.0/17841400000000000?')
            && $r['access_token'] === 'TOKEN-SECRETO-123');
    }

    public function test_token_sem_escopo_mcp_e_recusado(): void
    {
        $user = User::factory()->create();
        Passport::actingAs($user, ['outro']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(403);
    }
}
