<?php

namespace App\Mcp\Tools;

use App\Services\InstagramClient;
use App\Services\InstagramException;
use Closure;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Base das ferramentas: transforma erros da Meta e de validação em
 * respostas de erro legíveis para o Claude, sem vazar o token.
 */
abstract class InstagramTool extends Tool
{
    protected function client(): InstagramClient
    {
        return app(InstagramClient::class);
    }

    /**
     * @param  Closure(InstagramClient): array<string, mixed>  $callback
     */
    protected function run(Closure $callback): Response
    {
        $client = $this->client();

        try {
            return Response::json($callback($client));
        } catch (ValidationException $e) {
            return Response::error(implode(' ', $e->validator->errors()->all()));
        } catch (InstagramException $e) {
            return Response::error($client->sanitize($e->getMessage()));
        }
    }
}
