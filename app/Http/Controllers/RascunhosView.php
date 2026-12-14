<?php

namespace App\Http\Controllers;

/** Rótulos em português para as telas de rascunho. */
class RascunhosView
{
    public static function status(string $status): string
    {
        return match ($status) {
            'preparando' => 'a Meta está processando',
            'pronto' => 'pronto para publicar',
            'erro' => 'com erro',
            'expirado' => 'expirado',
            'descartado' => 'descartado',
            'publicado' => 'publicado',
            default => $status,
        };
    }
}
