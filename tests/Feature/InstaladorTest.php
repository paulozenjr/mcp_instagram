<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class InstaladorTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        @unlink(storage_path('app/instalado.lock'));
        parent::tearDown();
    }

    public function test_instala_uma_vez_e_depois_some(): void
    {
        @unlink(storage_path('app/instalado.lock'));
        config(['app.install_key' => 'chave-de-instalacao-123']);

        // Pasta de chaves vazia: o instalador precisa gerar as chaves sozinho.
        $pastaChaves = sys_get_temp_dir().'/chaves-'.uniqid();
        mkdir($pastaChaves);
        Passport::loadKeysFrom($pastaChaves);

        $this->get('/instalar')->assertOk()->assertSee('Instalação');

        $this->post('/instalar', [
            'chave' => 'errada', 'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => 'senha-muito-forte', 'password_confirmation' => 'senha-muito-forte',
        ])->assertSessionHasErrors('chave');
        $this->assertSame(0, User::count());

        $this->post('/instalar', [
            'chave' => 'chave-de-instalacao-123', 'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => 'senha-muito-forte', 'password_confirmation' => 'senha-muito-forte',
        ])->assertRedirect(route('login'));

        $this->assertSame(1, User::count());
        $this->assertFileExists(storage_path('app/instalado.lock'));
        $this->assertStringContainsString('PRIVATE KEY', (string) file_get_contents($pastaChaves.'/oauth-private.key'));
        $this->assertStringContainsString('PUBLIC KEY', (string) file_get_contents($pastaChaves.'/oauth-public.key'));
        array_map('unlink', glob($pastaChaves.'/*'));
        rmdir($pastaChaves);
        Passport::loadKeysFrom(storage_path());

        $this->get('/instalar')->assertNotFound();
        $this->post('/instalar', [])->assertNotFound();
    }

    public function test_sem_install_key_nao_instala(): void
    {
        @unlink(storage_path('app/instalado.lock'));
        config(['app.install_key' => null]);

        $this->post('/instalar', [
            'chave' => '', 'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => 'senha-muito-forte', 'password_confirmation' => 'senha-muito-forte',
        ])->assertSessionHasErrors('chave');
        $this->assertSame(0, User::count());
    }

    public function test_login_errado_nao_entra_e_cadastro_nao_existe(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => bcrypt('senha-muito-forte')]);

        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'errada'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get('/register')->assertNotFound();
    }
}
