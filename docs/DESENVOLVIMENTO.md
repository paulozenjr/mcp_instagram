# Desenvolvimento

## Requisitos

- PHP 8.2 ou mais novo, com as extensões padrão do Laravel (mbstring, openssl, pdo, tokenizer, xml, ctype, json, fileinfo)
- Composer 2
- `zip` para gerar o pacote

O `composer.json` fixa `config.platform.php = 8.2.36` (PHP 8.2). Assim o
Composer só instala bibliotecas que rodam numa hospedagem com PHP 8.2, mesmo que a sua máquina tenha um PHP mais novo.

## Rodar localmente

```bash
composer install
cp .env.example .env
# no .env: APP_URL=http://127.0.0.1:8000, SESSION_SECURE_COOKIE=false,
# DB_CONNECTION=sqlite e DB_DATABASE com o caminho de um arquivo .sqlite vazio,
# INSTALL_KEY com qualquer frase
php artisan key:generate
php artisan serve
```

Depois abra http://127.0.0.1:8000/instalar para criar o usuário e as chaves OAuth.
Para testar as ferramentas de verdade, coloque o token da Meta em `INSTAGRAM_TOKEN`
no seu `.env` local (ele está no `.gitignore`).

## Testes

```bash
php artisan test
```

Os testes não chamam a Meta (as respostas são simuladas). Eles cobrem:

- descoberta OAuth, registro dinâmico, login, aprovação, troca de código com PKCE e chamada MCP
- as 5 ferramentas de leitura, validação de entrada e que o token nunca aparece nas respostas
- comentários: leitura de várias páginas, contagem por palavra (sem acento, palavra inteira, sem o próprio perfil) e que a ferramenta só faz GET
- publicação: preparar não publica, publicar uma vez só, carrossel espera os vídeos, reel em processamento,
  aprovação no painel, rascunho descartado, limite atingido, falta de permissão, validação da legenda
- importação de imagem (PNG vira JPEG de 1440 px, endereços internos recusados) e envio pela página
- seguidores online convertidos para o horário de Brasília
- o instalador (gera as chaves, cria um usuário só, se trava) e o login

## Gerar o pacote para o cPanel

```bash
SUBDOMINIO=mcp.seudominio.com.br scripts/empacotar.sh
```

Use em `SUBDOMINIO` o nome da pasta que o cPanel criou para o subdomínio (normalmente o próprio endereço).

O script cria `dist/instagram-mcp-pacote.zip` com:

- `instagram-mcp/`: o projeto com `vendor/` de produção, o `.env.example` (sem `.env`, para uma atualização não apagar o seu) e um
  `.htaccess` que bloqueia a pasta inteira
- `<SUBDOMINIO>/`: o conteúdo de `public/`, que vai na raiz do subdomínio

O `public/index.php` procura o app em `../instagram-mcp` e, se não achar, usa a pasta
de cima (o jeito normal do Laravel). O script falha se encontrar segredo no pacote.

## Estrutura

| Caminho | O quê |
|---|---|
| `app/Mcp/Servers/InstagramServer.php` | O servidor MCP e a lista de ferramentas |
| `app/Mcp/Tools/` | As ferramentas (uma classe por ferramenta) |
| `app/Services/InstagramClient.php` | Chamadas à Graph API, erros e limpeza do token |
| `routes/ai.php` | Rotas OAuth do MCP e o endpoint `/mcp` |
| `app/Http/Controllers/InstaladorController.php` | Instalador web (sem terminal) |
| `resources/views/mcp/authorize.blade.php` | Tela de aprovar o acesso do Claude |
| `config/instagram.php` | Token, ID da conta e versão da Graph API |
