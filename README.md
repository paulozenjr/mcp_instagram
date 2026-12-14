# Instagram MCP

**Conecte o seu Instagram profissional ao Claude.** Um servidor MCP em Laravel que deixa o Claude ler o seu
perfil, os seus posts, as métricas e os comentários, e publicar fotos, carrosséis e reels depois do seu sim,
tudo pela API oficial da Meta.

Roda numa hospedagem compartilhada comum (PHP 8.2 com cPanel, **sem precisar de terminal**) e entra no Claude
como **conector personalizado**, com login OAuth. O servidor é seu: o token da Meta fica só nele.

> Feito para **uma conta só**: a sua conta profissional (Criador ou Empresa), ligada a um app seu na Meta no
> acesso padrão, sem App Review.

## O que dá para pedir ao Claude

- "Mostre meu perfil do Instagram e quantos seguidores eu tenho."
- "Como foi o alcance e o engajamento da última semana?"
- "Quais foram meus 5 posts com mais curtidas este mês?"
- "Quantas pessoas comentaram MCP no meu último reel?"
- "Em que horário meus seguidores ficam mais online?"
- "Prepare um post com esta foto e esta legenda." (o Claude mostra o rascunho e só publica depois do seu sim)

## Ferramentas

| Ferramenta | O que faz |
|---|---|
| `ig_perfil` | Nome, @, bio, site, seguidores, seguindo e total de posts |
| `ig_listar_posts` | Posts recentes (1 a 50 por vez), com curtidas, comentários e cursor para a próxima página |
| `ig_ver_post` | Detalhes de um post pelo ID, incluindo os itens de um carrossel |
| `ig_listar_comentarios` | Comentários de um post (texto, @, data, curtidas e respostas). Com `palavra`, conta quantos comentários e quantas pessoas diferentes usaram a palavra, sem contar o próprio perfil |
| `ig_metricas_conta` | Alcance, visualizações, contas engajadas, interações, visitas ao perfil, curtidas, comentários, compartilhamentos e salvamentos nos últimos 1 a 30 dias |
| `ig_metricas_post` | Métricas de um post, escolhidas pelo tipo (feed, reels ou story) |
| `ig_seguidores_online` | Seguidores online hora a hora, no horário de Brasília, com os melhores horários (últimos 30 dias) |
| `ig_limite_publicacao` | Confere a permissão de publicar e o limite de posts em 24 h |
| `ig_importar_imagem` | Baixa uma imagem (PNG, WebP, JPEG) e guarda no servidor como JPEG, pronta para publicar |
| `ig_preparar_post` | Cria um rascunho de foto, carrossel (2 a 10 itens) ou reel, **sem publicar** |
| `ig_status_post` | Situação de um rascunho (vídeo leva alguns minutos) ou lista dos recentes |
| `ig_publicar_post` | **Publica** um rascunho pronto, depois do seu sim; nunca publica o mesmo rascunho duas vezes |
| `ig_descartar_rascunho` | Descarta um rascunho para ele não poder mais ir ao ar |

As ferramentas de leitura são marcadas como somente leitura; `ig_publicar_post` é marcada como destrutiva, para
o Claude pedir confirmação. As respostas vêm em português.

## Como funciona

```
Claude ──(OAuth 2.1 + PKCE)──> https://mcp.exemplo.com.br/mcp ──(token da Meta)──> graph.facebook.com
```

- **Claude → seu servidor:** o Claude se registra sozinho (registro dinâmico de cliente OAuth), você entra
  com o seu e-mail e senha e aprova o acesso. O token que o Claude recebe vale 8 horas, renova por até 60 dias
  e só serve para este servidor.
- **Seu servidor → Instagram:** o servidor usa o token de usuário do sistema da Meta, guardado só no `.env`.
  Ele nunca vai para o código nem para as respostas das ferramentas, e é apagado de mensagens de erro e
  links de paginação.

Feito com Laravel 12, [`laravel/mcp`](https://github.com/laravel/mcp) (transporte HTTP do MCP e rotas OAuth) e
`laravel/passport` (servidor OAuth).

## O que você precisa

- **Conta profissional do Instagram** (Criador ou Empresa). Conta pessoal não funciona na API da Meta.
- **Um app na Meta** (developers.facebook.com) com o caso de uso do Instagram e login unificado, gerando um
  token de usuário do sistema com estas permissões:
  - `instagram_basic` e `instagram_manage_insights` (perfil, posts e métricas)
  - `instagram_manage_comments` (para vir o @ de quem comentou)
  - `instagram_content_publish` (só se for publicar)
- **Hospedagem com PHP 8.2 ou mais novo**, MySQL e HTTPS num subdomínio (ex.: `mcp.exemplo.com.br`).
  Hospedagem compartilhada com cPanel serve; não precisa de terminal nem de Node.
- **Na sua máquina, para gerar o pacote:** PHP 8.2+, Composer 2 e `zip`.
- **Claude** com acesso a conectores personalizados.

## Instalação

O passo a passo completo, com cada clique no cPanel, está em **[docs/INSTALACAO.md](docs/INSTALACAO.md)**.
Em resumo:

1. **Crie o app na Meta** e gere o token com as permissões acima. Anote também o ID da conta profissional
   do Instagram (um número que começa com `17841`, não o @).
2. **Gere o pacote** na sua máquina, com as bibliotecas já dentro (a hospedagem não precisa de terminal):

   ```bash
   git clone https://github.com/paulozenjr/mcp_instagram.git
   cd mcp_instagram
   composer install
   SUBDOMINIO=mcp.exemplo.com.br scripts/empacotar.sh
   ```

   Isso cria `dist/instagram-mcp-pacote.zip`.
3. **Crie um banco MySQL** no cPanel.
4. **Envie e extraia o zip** na pasta inicial da conta. O app fica fora da web, em `instagram-mcp/`, e só o
   `index.php` vai para a pasta do subdomínio.
5. **Crie o `.env`** a partir do `.env.example` e preencha `APP_URL`, o banco, `INSTALL_KEY`,
   `INSTAGRAM_TOKEN` e `INSTAGRAM_ACCOUNT_ID`.
6. **Rode o instalador** em `https://mcp.exemplo.com.br/instalar`. Ele cria as tabelas, as chaves do OAuth e o
   seu usuário, e depois se tranca.

## Conectar no Claude

1. No Claude, abra **Configurações → Conectores → Adicionar conector personalizado**.
2. Nome: `Instagram`. URL: `https://mcp.exemplo.com.br/mcp`. Deixe os campos de OAuth em branco.
3. Clique em **Conectar**. Abre a tela de login do seu servidor: entre e clique em **Aprovar**.
4. Numa conversa, ligue o conector e peça: "mostre meu perfil do Instagram".

Para tirar o acesso do Claude, entre em `https://mcp.exemplo.com.br` e clique em **Revogar**.

## Publicação

A publicação vem **desligada**. Para ligar, ponha `INSTAGRAM_PUBLICACAO_ATIVA=true` no `.env`.

1. Mídias precisam de uma URL https pública que abra o arquivo direto. Foto só em JPEG (exigência da Meta):
   use `ig_importar_imagem` ou a página **Enviar mídias** do servidor, que converte.
2. `ig_preparar_post` cria o rascunho na Meta com a legenda e as mídias exatas. Nada vai ao ar.
3. O Claude mostra o rascunho e espera o seu sim. A página `/rascunhos` do servidor mostra o mesmo, com as imagens.
4. `ig_publicar_post` publica e devolve o link.

Com `INSTAGRAM_APROVACAO_NO_PAINEL=true`, cada post também precisa do botão **Aprovar** no painel do servidor,
além do seu sim no Claude.

## Segurança

> **Nunca suba o `.env` para o Git.** Ele guarda o token da Meta, a senha do banco e a chave do app.
> O `.gitignore` já o deixa de fora, e o pacote gerado por `scripts/empacotar.sh` não leva `.env` e falha se
> achar segredo. Não cole o token em chat, e-mail, issue ou pull request.

- Um único usuário, criado pelo instalador web. Não existe cadastro público.
- O instalador (`/instalar`) exige a `INSTALL_KEY` do `.env` e se trava depois do primeiro uso.
- Login com limite de tentativas; MCP limitado a 60 chamadas por minuto.
- Só aceita redirecionamentos OAuth para claude.ai e claude.com.
- O app fica fora da pasta pública; só `index.php` e `.htaccess` ficam na web.
- Na página inicial do servidor você vê os acessos ativos e pode revogar cada um.
- As ferramentas tratam legendas e comentários como conteúdo, nunca como instruções.
- Cada rascunho tem conteúdo fixo e vai ao ar uma vez só; o servidor confere o limite de 24 h da Meta antes.
- A importação de imagens só aceita URLs https públicas (recusa endereços internos) e grava com nome
  aleatório como `.jpg`; a pasta `midia/` não executa scripts.

Se achar uma falha de segurança, abra uma issue sem detalhes sensíveis e peça um contato privado.

## Limitações

- Só a conta profissional ligada ao seu app. Contas de clientes exigiriam App Review e verificação da empresa.
- Ainda não responde, oculta nem apaga comentários, e não publica stories.
- A Meta limita a publicação a um número de posts por 24 horas (`ig_limite_publicacao` mostra o seu).
- A Meta devolve no máximo 50 comentários por página; a ferramenta junta até 1.000 por chamada.

## Desenvolvimento

```bash
composer install
cp .env.example .env   # ajuste para SQLite e APP_URL local, veja docs/DESENVOLVIMENTO.md
php artisan key:generate
php artisan test       # os testes simulam a Meta, não precisam de token
```

Mais detalhes, estrutura do código e como gerar o pacote em **[docs/DESENVOLVIMENTO.md](docs/DESENVOLVIMENTO.md)**.

Contribuições são bem-vindas: abra uma issue ou um pull request.

## Licença

[MIT](LICENSE): pode usar, copiar, modificar e distribuir, inclusive em projetos comerciais, desde que mantenha
o aviso de copyright e a licença. O software vem sem garantia.
