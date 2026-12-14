<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente mínimo da Instagram API com login unificado (graph.facebook.com):
 * leitura (GET) e, a partir da Fase 3, publicação (POST).
 *
 * Regras de segurança:
 * - o token só sai daqui como parâmetro da chamada à Meta;
 * - links de paginação da Meta (que levam o token) nunca são devolvidos,
 *   só os cursores;
 * - toda mensagem de erro passa por sanitize() antes de sair.
 */
class InstagramClient
{
    public function __construct(
        protected ?string $token,
        protected string $accountId,
        protected string $baseUrl,
        protected string $version,
        protected int $timeout = 15,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            token: config('instagram.token'),
            accountId: (string) config('instagram.account_id'),
            baseUrl: rtrim((string) config('instagram.graph_base_url'), '/'),
            version: (string) config('instagram.graph_version'),
            timeout: (int) config('instagram.timeout', 15),
        );
    }

    public function accountId(): string
    {
        return $this->accountId;
    }

    /**
     * GET em um nó da Graph API. $path é relativo à versão, ex.: "{id}/media".
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        $this->ensureConfigured();

        try {
            $response = $this->request()->get($this->url($path), $this->withToken($query));
        } catch (ConnectionException $e) {
            throw new InstagramException('Não consegui falar com a Meta: '.$this->sanitize($e->getMessage()));
        }

        return $this->decode($response);
    }

    /**
     * POST (formulário) em um nó da Graph API, ex.: "{id}/media".
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function post(string $path, array $params = []): array
    {
        $this->ensureConfigured();

        try {
            $response = $this->request()->asForm()->post($this->url($path), $this->withToken($this->formParams($params)));
        } catch (ConnectionException $e) {
            throw new InstagramException('Não consegui falar com a Meta: '.$this->sanitize($e->getMessage()));
        }

        return $this->decode($response);
    }

    /**
     * Vários POSTs em paralelo (ex.: os itens de um carrossel), no mesmo
     * formato de resultado de getMany().
     *
     * @param  array<string, array{0: string, 1: array<string, mixed>}>  $calls
     * @return array<string, array{ok: bool, data?: array<string, mixed>, error?: string}>
     */
    public function postMany(array $calls): array
    {
        return $this->many($calls, 'post');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    protected function formParams(array $params): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $out[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return $out;
    }

    /**
     * Várias chamadas GET em paralelo. Uma falha não derruba as outras:
     * cada chave volta com ['ok' => true, 'data' => ...] ou
     * ['ok' => false, 'error' => '...'].
     *
     * @param  array<string, array{0: string, 1: array<string, mixed>}>  $calls
     * @return array<string, array{ok: bool, data?: array<string, mixed>, error?: string}>
     */
    public function getMany(array $calls): array
    {
        return $this->many($calls, 'get');
    }

    /**
     * @param  array<string, array{0: string, 1: array<string, mixed>}>  $calls
     * @return array<string, array{ok: bool, data?: array<string, mixed>, error?: string}>
     */
    protected function many(array $calls, string $method): array
    {
        $this->ensureConfigured();

        $responses = Http::pool(function (Pool $pool) use ($calls, $method) {
            $requests = [];
            foreach ($calls as $key => [$path, $query]) {
                $pending = $pool->as((string) $key)->timeout($this->timeout)->acceptJson();
                $requests[] = $method === 'post'
                    ? $pending->asForm()->post($this->url($path), $this->withToken($this->formParams($query)))
                    : $pending->get($this->url($path), $this->withToken($query));
            }

            return $requests;
        });

        $results = [];
        foreach ($calls as $key => $_) {
            $response = $responses[(string) $key] ?? null;

            try {
                if ($response instanceof Throwable) {
                    throw new InstagramException('Não consegui falar com a Meta: '.$this->sanitize($response->getMessage()));
                }
                if (! $response instanceof Response) {
                    throw new InstagramException('Sem resposta da Meta.');
                }
                $results[$key] = ['ok' => true, 'data' => $this->decode($response)];
            } catch (InstagramException $e) {
                $results[$key] = ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        return $results;
    }

    protected function request(): PendingRequest
    {
        return Http::timeout($this->timeout)->acceptJson();
    }

    protected function url(string $path): string
    {
        return $this->baseUrl.'/'.$this->version.'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    protected function withToken(array $query): array
    {
        return [...$query, 'access_token' => $this->token];
    }

    /**
     * @return array<string, mixed>
     */
    protected function decode(Response $response): array
    {
        $json = $response->json();

        if ($response->successful() && is_array($json)) {
            return $json;
        }

        $error = is_array($json) ? ($json['error'] ?? null) : null;

        if (is_array($error)) {
            $message = (string) ($error['error_user_msg'] ?? $error['message'] ?? 'erro desconhecido');
            $code = isset($error['code']) ? (int) $error['code'] : null;

            throw new InstagramException(
                $this->sanitize('A Meta recusou a chamada (código '.($code ?? '?').'): '.$message),
                $code,
            );
        }

        throw new InstagramException('A Meta respondeu com HTTP '.$response->status().'.');
    }

    protected function ensureConfigured(): void
    {
        if (blank($this->token)) {
            throw new InstagramException('O token do Instagram não está configurado no servidor (INSTAGRAM_TOKEN no .env).');
        }
        if (blank($this->accountId)) {
            throw new InstagramException('O ID da conta do Instagram não está configurado (INSTAGRAM_ACCOUNT_ID no .env).');
        }
    }

    /**
     * Tira o token de qualquer texto antes de ele sair do servidor.
     */
    public function sanitize(string $text): string
    {
        $text = preg_replace('/access_token=[^&\s"\']+/i', 'access_token=[oculto]', $text) ?? $text;

        if (filled($this->token)) {
            $text = str_replace((string) $this->token, '[oculto]', $text);
        }

        return $text;
    }
}
