<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Mídias guardadas na pasta pública do servidor (mcp.exemplo.com.br/midia),
 * para a Meta buscar pela URL na hora de criar o contêiner.
 *
 * Imagens sempre viram JPEG (a Meta só aceita JPEG), com no máximo 1440 px
 * de largura. Vídeos (MP4/MOV) são guardados como vieram. Os nomes são
 * aleatórios e só com extensões .jpg, .mp4 e .mov.
 */
class Midias
{
    public const LARGURA_MAX = 1440;

    public const EXTENSOES = ['jpg', 'mp4', 'mov'];

    public function pasta(): string
    {
        return public_path((string) config('instagram.pasta_midia', 'midia'));
    }

    public function url(string $arquivo): string
    {
        return rtrim((string) config('app.url'), '/').'/'.config('instagram.pasta_midia', 'midia').'/'.$arquivo;
    }

    /**
     * Baixa uma imagem de uma URL pública https, converte para JPEG e guarda.
     *
     * @return array{arquivo: string, url: string, largura: int, altura: int, proporcao: float, avisos: list<string>}
     */
    public function importarImagem(string $url): array
    {
        $bytes = $this->baixar($url, (int) config('instagram.imagem_max_mb', 15) * 1024 * 1024);

        return $this->salvarImagem($bytes);
    }

    /**
     * Guarda um arquivo enviado pela página /midias.
     *
     * @return array<string, mixed>
     */
    public function salvarUpload(UploadedFile $arquivo): array
    {
        $mime = (string) $arquivo->getMimeType();

        if (str_starts_with($mime, 'image/')) {
            return $this->salvarImagem((string) file_get_contents($arquivo->getRealPath()));
        }

        $extensao = match ($mime) {
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            default => throw new InstagramException('Tipo de arquivo não aceito ('.$mime.'). Envie JPEG, PNG, WebP, MP4 ou MOV.'),
        };

        $nome = $this->novoNome($extensao);
        $this->garantirPasta();
        $arquivo->move($this->pasta(), $nome);

        return ['arquivo' => $nome, 'url' => $this->url($nome), 'avisos' => []];
    }

    /**
     * @return list<array{arquivo: string, url: string, tamanho_kb: int, modificado: int}>
     */
    public function listar(): array
    {
        $lista = [];
        foreach (glob($this->pasta().'/*') ?: [] as $caminho) {
            $nome = basename($caminho);
            if (! $this->nomeValido($nome)) {
                continue;
            }
            $lista[] = [
                'arquivo' => $nome,
                'url' => $this->url($nome),
                'tamanho_kb' => (int) ceil(filesize($caminho) / 1024),
                'modificado' => (int) filemtime($caminho),
            ];
        }
        usort($lista, fn ($a, $b) => $b['modificado'] <=> $a['modificado']);

        return $lista;
    }

    public function apagar(string $nome): bool
    {
        if (! $this->nomeValido($nome)) {
            return false;
        }
        $caminho = $this->pasta().'/'.$nome;

        return is_file($caminho) && unlink($caminho);
    }

    public function nomeValido(string $nome): bool
    {
        return (bool) preg_match('/^[a-z0-9]{24}\.('.implode('|', self::EXTENSOES).')$/', $nome);
    }

    /**
     * @return array{arquivo: string, url: string, largura: int, altura: int, proporcao: float, avisos: list<string>}
     */
    protected function salvarImagem(string $bytes): array
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new InstagramException('A extensão GD do PHP não está ativa no servidor. Ative em MultiPHP INI Editor ou Selecionar versão do PHP no cPanel.');
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw new InstagramException('O arquivo não é uma imagem que eu consiga ler.');
        }

        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw new InstagramException('Não consegui abrir a imagem (formato não suportado pelo servidor).');
        }

        $img = $this->corrigirOrientacao($img, $bytes);

        $largura = imagesx($img);
        $altura = imagesy($img);

        if ($largura > self::LARGURA_MAX) {
            $novaAltura = (int) round($altura * self::LARGURA_MAX / $largura);
            $menor = imagescale($img, self::LARGURA_MAX, $novaAltura, IMG_BICUBIC);
            if ($menor !== false) {
                imagedestroy($img);
                $img = $menor;
                $largura = self::LARGURA_MAX;
                $altura = $novaAltura;
            }
        }

        // Fundo branco para imagens com transparência (PNG/WebP).
        $tela = imagecreatetruecolor($largura, $altura);
        imagefill($tela, 0, 0, (int) imagecolorallocate($tela, 255, 255, 255));
        imagecopy($tela, $img, 0, 0, 0, 0, $largura, $altura);
        imagedestroy($img);

        $this->garantirPasta();
        $nome = $this->novoNome('jpg');
        imagejpeg($tela, $this->pasta().'/'.$nome, 90);
        imagedestroy($tela);

        $proporcao = round($largura / max(1, $altura), 3);
        $avisos = [];
        if ($proporcao < 0.8 || $proporcao > 1.91) {
            $avisos[] = 'A proporção '.$largura.'x'.$altura.' fica fora do aceito no feed (de 4:5 a 1,91:1). Serve para capa de reel; para foto ou carrossel, recorte antes.';
        }
        if ($largura < 320) {
            $avisos[] = 'A imagem tem menos de 320 px de largura; o Instagram vai ampliar e pode ficar borrada.';
        }

        return [
            'arquivo' => $nome,
            'url' => $this->url($nome),
            'largura' => $largura,
            'altura' => $altura,
            'proporcao' => $proporcao,
            'avisos' => $avisos,
        ];
    }

    /**
     * Fotos de celular guardam a rotação no EXIF; o GD ignora isso.
     */
    protected function corrigirOrientacao(\GdImage $img, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angulo = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angulo === 0) {
            return $img;
        }

        $girada = imagerotate($img, $angulo, 0);
        if ($girada === false) {
            return $img;
        }
        imagedestroy($img);

        return $girada;
    }

    /**
     * Baixa uma URL https pública, recusando endereços internos (inclusive
     * depois de redirecionamentos) e arquivos grandes demais.
     */
    protected function baixar(string $url, int $maxBytes): string
    {
        for ($saltos = 0; $saltos <= 3; $saltos++) {
            $this->exigirUrlPublica($url);

            try {
                $resposta = Http::timeout(20)
                    ->withOptions(['allow_redirects' => false, 'stream' => false])
                    ->withHeaders(['User-Agent' => 'InstagramMCP/1.0'])
                    ->get($url);
            } catch (ConnectionException) {
                throw new InstagramException('Não consegui baixar a imagem dessa URL.');
            }

            if ($resposta->redirect()) {
                $destino = (string) $resposta->header('Location');
                if ($destino === '') {
                    break;
                }
                $url = str_starts_with($destino, 'http') ? $destino : $this->resolverRelativa($url, $destino);

                continue;
            }

            if (! $resposta->successful()) {
                throw new InstagramException('A URL respondeu HTTP '.$resposta->status().'.');
            }

            $corpo = $resposta->body();
            if (strlen($corpo) > $maxBytes) {
                throw new InstagramException('A imagem passa de '.intdiv($maxBytes, 1024 * 1024).' MB.');
            }

            return $corpo;
        }

        throw new InstagramException('Redirecionamentos demais na URL.');
    }

    protected function exigirUrlPublica(string $url): void
    {
        $partes = parse_url($url);
        if (($partes['scheme'] ?? '') !== 'https' || empty($partes['host'])) {
            throw new InstagramException('Use uma URL https pública.');
        }

        $host = $partes['host'];
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new InstagramException('Não encontrei o endereço '.$host.'.');
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new InstagramException('Essa URL aponta para um endereço interno e foi recusada.');
            }
        }
    }

    protected function resolverRelativa(string $base, string $relativa): string
    {
        $p = parse_url($base);

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').'/'.ltrim($relativa, '/');
    }

    protected function novoNome(string $extensao): string
    {
        do {
            $nome = strtolower(Str::random(24));
            $nome = preg_replace('/[^a-z0-9]/', 'x', $nome).'.'.$extensao;
        } while (is_file($this->pasta().'/'.$nome));

        return $nome;
    }

    protected function garantirPasta(): void
    {
        $pasta = $this->pasta();
        if (! is_dir($pasta)) {
            mkdir($pasta, 0755, true);
        }
        $htaccess = $pasta.'/.htaccess';
        if (! is_file($htaccess)) {
            file_put_contents($htaccess, self::htaccess());
        }
    }

    public static function htaccess(): string
    {
        return "# Só serve as mídias; nada aqui é executado.\nOptions -Indexes\n<FilesMatch \"\\.(?i:php\\d?|phtml|phar|pl|py|cgi|sh|htaccess)$\">\n    Require all denied\n</FilesMatch>\n";
    }
}
