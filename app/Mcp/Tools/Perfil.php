<?php

namespace App\Mcp\Tools;

use App\Services\InstagramClient;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ig_perfil')]
#[Title('Perfil do Instagram')]
#[Description('Mostra o perfil do Instagram conectado: usuário, nome, bio, site, seguidores, seguindo e total de posts.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld]
class Perfil extends InstagramTool
{
    public function handle(Request $request): Response
    {
        return $this->run(function (InstagramClient $ig): array {
            $data = $ig->get($ig->accountId(), [
                'fields' => 'id,username,name,biography,website,followers_count,follows_count,media_count,profile_picture_url',
            ]);

            return [
                'id' => $data['id'] ?? null,
                'usuario' => $data['username'] ?? null,
                'nome' => $data['name'] ?? null,
                'bio' => $data['biography'] ?? null,
                'site' => $data['website'] ?? null,
                'seguidores' => $data['followers_count'] ?? null,
                'seguindo' => $data['follows_count'] ?? null,
                'total_posts' => $data['media_count'] ?? null,
                'foto_perfil' => $data['profile_picture_url'] ?? null,
            ];
        });
    }
}
