<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Passport\Passport;
use phpseclib3\Crypt\RSA as LegacyRSA;
use phpseclib4\Crypt\RSA;
use Throwable;

/**
 * Instalação pelo navegador, porque o cPanel não tem terminal.
 * Roda as migrações, gera as chaves do OAuth e cria o único usuário.
 * Depois de usada, grava um arquivo de trava e nunca mais abre.
 */
class InstaladorController extends Controller
{
    public static function travado(): bool
    {
        return is_file(storage_path('app/instalado.lock'));
    }

    public function form(): View
    {
        abort_if(self::travado(), 404);

        return view('instalar', ['checagens' => $this->checagens()]);
    }

    public function instalar(Request $request): RedirectResponse
    {
        abort_if(self::travado(), 404);

        $chave = (string) config('app.install_key');
        if (strlen($chave) < 12) {
            throw ValidationException::withMessages(['chave' => 'Defina INSTALL_KEY no .env (12 caracteres ou mais) antes de instalar.']);
        }

        $dados = $request->validate([
            'chave' => ['required', 'string'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        if (! hash_equals($chave, $dados['chave'])) {
            throw ValidationException::withMessages(['chave' => 'Chave de instalação incorreta.']);
        }

        try {
            Artisan::call('migrate', ['--force' => true]);

            if (! is_file(Passport::keyPath('oauth-private.key'))) {
                $this->gerarChavesOAuth();
            }
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['banco' => 'Falhou ao preparar o banco ou as chaves: '.$e->getMessage()]);
        }

        if (User::query()->count() > 0) {
            throw ValidationException::withMessages(['email' => 'Já existe um usuário. A instalação foi feita antes.']);
        }

        User::create([
            'name' => $dados['name'],
            'email' => $dados['email'],
            'password' => Hash::make($dados['password']),
        ]);

        file_put_contents(storage_path('app/instalado.lock'), now()->toIso8601String());

        return redirect()->route('login')->with('status', 'Instalação concluída. Entre com o e-mail e a senha que você acabou de criar.');
    }

    /**
     * @return array<int, array{0: string, 1: bool, 2: string}>
     */
    protected function checagens(): array
    {
        $banco = false;
        $erroBanco = '';
        try {
            DB::connection()->getPdo();
            $banco = true;
        } catch (Throwable $e) {
            $erroBanco = $e->getMessage();
        }

        return [
            ['PHP 8.2 ou mais novo', version_compare(PHP_VERSION, '8.2.0', '>='), 'Versão '.PHP_VERSION],
            ['Extensões openssl, pdo_mysql, mbstring', extension_loaded('openssl') && extension_loaded('pdo_mysql') && extension_loaded('mbstring'), ''],
            ['Pasta storage gravável', is_writable(storage_path()) && is_writable(storage_path('app')), ''],
            ['APP_KEY gerada', filled(config('app.key')), 'Gerada sozinha na primeira visita, se o .env puder ser gravado'],
            ['APP_URL em https', str_starts_with((string) config('app.url'), 'https://'), (string) config('app.url')],
            ['INSTALL_KEY definida no .env', strlen((string) config('app.install_key')) >= 12, ''],
            ['Conexão com o banco MySQL', $banco, $banco ? '' : 'Confira DB_DATABASE, DB_USERNAME e DB_PASSWORD no .env'],
            ['Token do Instagram no .env', filled(config('instagram.token')), 'INSTAGRAM_TOKEN (pode preencher depois)'],
        ];
    }

    /**
     * Gera o par de chaves RSA do OAuth, como faz o comando passport:keys.
     * O comando só existe no terminal, e esta hospedagem não tem terminal.
     */
    private function gerarChavesOAuth(): void
    {
        $privada = Passport::keyPath('oauth-private.key');
        $publica = Passport::keyPath('oauth-public.key');

        @set_time_limit(180); // sem a extensão gmp, gerar a chave em PHP puro pode demorar.
        $chave = class_exists(LegacyRSA::class) ? LegacyRSA::createKey(4096) : RSA::createKey(4096);

        file_put_contents($publica, (string) $chave->getPublicKey());
        file_put_contents($privada, (string) $chave);

        if (! windows_os()) {
            @chmod($publica, 0660);
            @chmod($privada, 0600);
        }
    }
}
