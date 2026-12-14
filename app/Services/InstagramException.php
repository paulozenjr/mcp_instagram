<?php

namespace App\Services;

use RuntimeException;

/**
 * Erro vindo da Graph API ou da conexão com ela. A mensagem já vem limpa,
 * sem o token, para poder ser mostrada ao Claude.
 */
class InstagramException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $metaCode = null)
    {
        parent::__construct($message);
    }
}
