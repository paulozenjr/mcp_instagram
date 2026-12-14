<?php

namespace App\Providers;

use App\Services\InstagramClient;
use App\Services\Rascunhos;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->ensureAppKey();

        $this->app->bind(InstagramClient::class, fn () => InstagramClient::fromConfig());
        $this->app->bind(Rascunhos::class, fn () => Rascunhos::padrao());
    }

    public function boot(): void
    {
        // Os endereços de descoberta OAuth precisam sair sempre em https,
        // mesmo que a hospedagem entregue a requisição ao PHP como http.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }

        Passport::authorizationView('mcp.authorize');
        Passport::tokensExpireIn(now()->addHours(8));
        Passport::refreshTokensExpireIn(now()->addDays(60));

        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('instalar', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }

    /**
     * O cPanel desta hospedagem não tem terminal, então não dá para rodar
     * "php artisan key:generate". Na primeira visita, se o APP_KEY estiver
     * vazio, a chave é gerada aqui e gravada no .env do próprio servidor.
     */
    protected function ensureAppKey(): void
    {
        if (filled(config('app.key')) || $this->app->runningUnitTests() || $this->app->runningInConsole()) {
            return;
        }

        $envPath = $this->app->environmentFilePath();
        if (! is_file($envPath) || ! is_writable($envPath)) {
            return;
        }

        $key = 'base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher', 'AES-256-CBC')));
        $contents = (string) file_get_contents($envPath);

        if (preg_match('/^APP_KEY=\s*$/m', $contents)) {
            $contents = (string) preg_replace('/^APP_KEY=\s*$/m', 'APP_KEY='.$key, $contents, 1);
        } elseif (! preg_match('/^APP_KEY=/m', $contents)) {
            $contents = 'APP_KEY='.$key.PHP_EOL.$contents;
        } else {
            return;
        }

        file_put_contents($envPath, $contents, LOCK_EX);
        config(['app.key' => $key]);
    }
}
