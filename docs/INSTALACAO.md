# Instalação em hospedagem com cPanel

Este passo a passo sobe o servidor numa hospedagem compartilhada com cPanel, sem precisar de terminal.
Nos exemplos, o servidor fica em **https://mcp.exemplo.com.br** e a pasta inicial da conta é
`/home/usuario`. Troque pelos seus.

Você vai precisar de:

- uma conta profissional do Instagram (Criador ou Empresa);
- um subdomínio com HTTPS e PHP 8.2 ou mais novo;
- o arquivo `instagram-mcp-pacote.zip`, gerado por `scripts/empacotar.sh` (veja [DESENVOLVIMENTO.md](DESENVOLVIMENTO.md)).

> O token da Meta só vai no arquivo `.env` do servidor, digitado por você.
> Não coloque o token em chat, e-mail, código ou no GitHub.

## 1. Criar o app na Meta e gerar o token

O conector usa a API do Instagram com login unificado (Login do Facebook para Empresas). Como ele serve só
para a sua própria conta, o app fica no acesso padrão, sem App Review nem verificação da empresa.

1. Em developers.facebook.com, crie um app com o caso de uso de gerenciar mensagens e conteúdo no Instagram.
2. Coloque a sua conta do Instagram como testadora do app e aceite o convite no Instagram.
3. Na Etapa 1 do caso de uso, crie a configuração sugerida, com token de usuário do sistema que não vence e a
   sua conta do Instagram como ativo.
4. Em **Editar permissões**, marque `instagram_basic`, `instagram_manage_insights`, `instagram_manage_comments`
   e, se for publicar, `instagram_content_publish`.
5. Na Etapa 2, gere o token. A Meta mostra o token uma vez só: guarde em lugar seguro até colar no `.env`.
6. Anote o ID da conta profissional do Instagram: um número longo que começa com `17841`, não o @.
   Ele aparece no app da Meta, junto da conta do Instagram ligada ao caso de uso.

## 2. Criar o banco de dados

1. No cPanel, abra **Assistente de banco de dados MySQL** (MySQL Database Wizard).
2. Crie um banco, por exemplo `igmcp`. O cPanel põe o prefixo da conta: fica `usuario_igmcp`.
3. Crie um usuário, por exemplo `igmcp`, com uma senha forte (use o gerador do cPanel). Fica `usuario_igmcp`.
4. Marque **Todos os privilégios** e conclua.
5. Anote os três nomes completos (banco, usuário e senha).

## 3. Enviar e extrair os arquivos

1. Abra o **Gerenciador de arquivos** e vá para a pasta inicial da conta (`/home/usuario`),
   a pasta que já tem a pasta do subdomínio (`mcp.exemplo.com.br`) dentro.
2. Clique em **Carregar** e envie `instagram-mcp-pacote.zip`.
3. Clique com o botão direito no zip e escolha **Extrair**, mantendo a pasta `/home/usuario`.
   Isso cria a pasta `instagram-mcp` (o app, fora da web) e coloca `index.php` e `.htaccess`
   dentro da pasta do subdomínio. Se perguntar, aceite substituir.
4. Apague o zip.

No fim, a pasta inicial fica assim:

```
/home/usuario/
├── instagram-mcp/          ← o app (não fica acessível pela web)
└── mcp.exemplo.com.br/     ← só index.php, .htaccess, favicon.ico e robots.txt
```

Gere o pacote com `SUBDOMINIO` igual ao nome da pasta do seu subdomínio, e deixe `instagram-mcp` ao lado
dela: o `index.php` procura o app em `../instagram-mcp`.

## 4. Preencher o .env

1. No Gerenciador de arquivos, clique em **Configurações** (canto superior direito) e marque
   **Mostrar arquivos ocultos**.
2. Dentro de `instagram-mcp`, copie `.env.example` para o mesmo lugar com o nome `.env`
   (ou crie o `.env` e cole o conteúdo).
3. Abra `instagram-mcp/.env` com **Editar**.
4. Preencha:

   | Linha | O que pôr |
   |---|---|
   | `APP_URL=` | o endereço do servidor, ex. `https://mcp.exemplo.com.br` |
   | `DB_DATABASE=` | o nome completo do banco, ex. `usuario_igmcp` |
   | `DB_USERNAME=` | o nome completo do usuário do banco |
   | `DB_PASSWORD=` | a senha do usuário do banco |
   | `INSTALL_KEY=` | uma frase longa só sua, usada uma vez no instalador |
   | `INSTAGRAM_TOKEN=` | o token de usuário do sistema da Meta (passo 1) |
   | `INSTAGRAM_ACCOUNT_ID=` | o ID da conta profissional do Instagram (passo 1) |

5. Deixe `APP_KEY=` vazio: o servidor gera sozinho no primeiro acesso.
6. Salve.

## 5. Conferir a versão do PHP

A extração pode trocar o `.htaccess` do subdomínio, que guarda a escolha do PHP.

1. Abra **MultiPHP Manager** no cPanel.
2. Marque o subdomínio, escolha **PHP 8.2** (ou mais novo) e clique em **Aplicar**.

## 6. Rodar o instalador

1. Abra **https://mcp.exemplo.com.br/instalar**.
2. A página mostra uma lista de checagens (PHP, banco, pastas, token). Todas devem estar em verde.
3. Preencha a chave de instalação (a mesma `INSTALL_KEY`), seu nome, seu e-mail e uma senha
   de pelo menos 12 caracteres. Essa é a senha que você vai usar para aprovar o Claude.
4. Clique em **Instalar**. O instalador cria as tabelas, as chaves do OAuth e o seu usuário,
   e depois se tranca (a página `/instalar` passa a dar 404).
5. Entre em **https://mcp.exemplo.com.br** com o e-mail e a senha. A página mostra se o token
   do Instagram está configurado e lista os acessos do Claude.

Depois disso você pode apagar o valor de `INSTALL_KEY` no `.env`.

## 7. Ligar no Claude

1. No Claude, abra **Configurações → Conectores → Adicionar conector personalizado**.
2. Nome: `Instagram`. URL: `https://mcp.exemplo.com.br/mcp`. Deixe os campos de OAuth em branco.
3. Clique em **Conectar**. Vai abrir a tela de login do seu servidor: entre e clique em **Aprovar**.
4. Teste pedindo ao Claude: "mostre meu perfil do Instagram" ou "como foi o alcance da última semana?".

## 8. Ligar a publicação (opcional)

A publicação vem desligada. Para ligar:

1. Confira se o token tem `instagram_content_publish` (passo 1). Se você marcar a permissão agora, gere o token
   de novo e troque a linha `INSTAGRAM_TOKEN=` no `.env`.
2. No `.env`, mude para:

   ```
   INSTAGRAM_PUBLICACAO_ATIVA=true
   INSTAGRAM_APROVACAO_NO_PAINEL=false
   ```

   Com `INSTAGRAM_APROVACAO_NO_PAINEL=true`, além do seu sim no Claude, cada post também precisa do botão
   **Aprovar** na página do rascunho (https://mcp.exemplo.com.br/rascunhos). Para desligar a publicação
   a qualquer momento, volte `INSTAGRAM_PUBLICACAO_ATIVA` para `false`.
3. **Vídeos pela página (opcional).** Para subir reels pela página **Enviar mídias**, abra **MultiPHP INI Editor**,
   escolha o subdomínio e aumente `upload_max_filesize` (ex.: `300M`), `post_max_size` (ex.: `310M`)
   e `max_execution_time` (ex.: `300`). A página mostra o limite atual. Fotos pequenas já passam no limite padrão.
4. **Testar sem publicar.** Peça ao Claude: "confira minha permissão de publicar no Instagram" (usa
   `ig_limite_publicacao`). Para o primeiro post de verdade, peça para preparar e confira a legenda e as mídias
   antes de dizer sim.

### Como a publicação protege você

- Preparar não publica nada. O post só vai ao ar em `ig_publicar_post`, e o Claude é instruído a chamar essa
  ferramenta só depois de mostrar a legenda e as mídias exatas e receber o seu sim para aquele post.
- O conteúdo de um rascunho não muda depois de preparado. Para mudar a legenda, o Claude prepara outro.
- Um rascunho nunca é publicado duas vezes, e o servidor confere o limite de 24 horas da Meta antes de publicar.
- A publicação fica desligada até você pôr `INSTAGRAM_PUBLICACAO_ATIVA=true`, e você pode exigir também o botão
  Aprovar no painel.
- A Meta guarda o rascunho por 24 horas; depois disso ele expira sem ir ao ar.

## Comentários

`ig_listar_comentarios` lê os comentários de um post (texto, @ de quem comentou, data, curtidas e respostas).
Com uma palavra, por exemplo `MCP`, conta quantos comentários e quantas pessoas diferentes usaram essa palavra,
sem contar os comentários do seu próprio perfil. A ferramenta só lê: não responde, não oculta e não apaga nada.
O @ de quem comentou só vem se o token tiver `instagram_manage_comments`.

A Meta devolve no máximo 50 comentários por página; a ferramenta junta as páginas sozinha (até 1.000
comentários de primeiro nível por chamada) e devolve um cursor se ainda houver mais.

## Se algo der errado

| Sintoma | O que fazer |
|---|---|
| Erro 500 | Abra `instagram-mcp/storage/logs/laravel.log` e veja a última linha |
| Página em branco ou versão do PHP errada | Repita o passo 5 |
| Checagem do banco em vermelho | Confira os nomes completos, com o prefixo da conta, e a senha |
| Checagem de pastas em vermelho | As pastas `instagram-mcp/storage` e `instagram-mcp/bootstrap/cache` precisam de permissão 755 |
| O Claude diz que o token ou o ID da conta não está configurado | Confira as linhas `INSTAGRAM_TOKEN=` e `INSTAGRAM_ACCOUNT_ID=` no `.env`, sem espaços nem aspas |
| A Meta recusou a chamada | O token venceu ou perdeu permissão: gere outro no app da Meta |
| Quer tirar o acesso do Claude | Entre em https://mcp.exemplo.com.br e clique em **Revogar** |
| O Claude diz que a publicação está desligada | Mude `INSTAGRAM_PUBLICACAO_ATIVA=true` no `.env` (passo 8) |
| "O token da Meta não tem a permissão de publicar" | Marque `instagram_content_publish` na configuração do app e gere o token de novo (passo 8) |
| Rascunho com erro de mídia | A URL precisa abrir o arquivo direto, por https. Foto só em JPEG: use a página **Enviar mídias** ou peça ao Claude para importar a imagem. Se nem as mídias enviadas pelo servidor funcionarem, o firewall da hospedagem (ModSecurity) pode estar bloqueando a Meta: peça ao suporte da hospedagem para liberar o acesso do robô `facebookexternalhit` ao seu subdomínio |
| O envio de vídeo pela página falha | O arquivo passa do limite de envio do PHP: aumente `upload_max_filesize` e `post_max_size` (passo 8) |
| Ferramenta nova não aparece no Claude | Abra uma conversa nova; se ainda faltar, desconecte e conecte o conector de novo |

## Atualizar depois

Para subir uma versão nova: gere o zip de novo, envie e extraia por cima, aceitando substituir.
O pacote não traz `.env`, então o seu continua igual. Não apague a pasta `instagram-mcp/storage`:
lá ficam as chaves do OAuth, os rascunhos e a trava do instalador. Depois, repita o passo 5 (versão do PHP).
