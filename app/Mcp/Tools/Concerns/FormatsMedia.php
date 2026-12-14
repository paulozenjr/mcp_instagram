<?php

namespace App\Mcp\Tools\Concerns;

trait FormatsMedia
{
    protected const MEDIA_FIELDS = 'id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count';

    /**
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    protected function formatMedia(array $m): array
    {
        return array_filter([
            'id' => $m['id'] ?? null,
            'data' => $m['timestamp'] ?? null,
            'tipo' => $m['media_type'] ?? null,            // IMAGE, VIDEO, CAROUSEL_ALBUM
            'formato' => $m['media_product_type'] ?? null, // FEED, REELS, STORY
            'legenda' => $m['caption'] ?? null,
            'link' => $m['permalink'] ?? null,
            'curtidas' => $m['like_count'] ?? null,
            'comentarios' => $m['comments_count'] ?? null,
            'midia_url' => $m['media_url'] ?? null,
            'miniatura_url' => $m['thumbnail_url'] ?? null,
        ], fn ($v) => $v !== null);
    }
}
