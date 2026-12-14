# Instagram MCP: conector próprio do Instagram para o Claude

Servidor MCP em Laravel que deixa o Claude ler o seu perfil profissional do Instagram
(perfil, posts e métricas) pela API oficial da Meta. Roda em hospedagem compartilhada
(cPanel, sem terminal) e entra no Claude como **conector personalizado**, com login OAuth.

Versão 0.3: leitura (agora também dos **comentários**, com contagem por palavra), horários dos
seguidores e **publicação de foto, carrossel e reel**, sempre em dois passos (preparar e, depois do
seu sim, publicar). Responder, ocultar e apagar comentários e a checagem diária do token ainda não existem.

Feito para **uma conta só**: a sua conta profissional (Criador ou Empresa), ligada a um app seu na Meta
no acesso padrão, sem App Review.

## Ferramentas

| Ferramenta | O que faz |
|---|---|
| `ig_perfil` | Nome, @, bio, site, seguidores, seguindo e total de posts |
| `ig_listar_posts` | Posts recentes (1 a 50 por vez), com curtidas, comentários e cursor para a próxima página |
| `ig_ver_post` | Detalhes de um post pelo ID, incluindo os itens de um carrossel |
| `ig_listar_comentarios` | Comentários de um post (texto, @, data, curtidas e respostas). Com `palavra`, conta quantos comentários e quantas pessoas diferentes usaram a palavra (ex.: quantos comentaram "MCP"), sem contar o próprio perfil |
| `ig_metricas_conta` | Alcance, visualizações, contas engajadas, interações, visitas ao perfil, curtidas, comentários, compartilhamentos e salvamentos nos últimos 1 a 30 dias |
| `ig_metricas_post` | Métricas de um post, escolhidas pelo tipo (feed, reels ou story) |
| `ig_seguidores_online` | Seguidores online hora a hora, no horário de Brasília, com os melhores horários (últimos 30 dias) |
| `ig_limite_publicacao` | Confere a permissão de publicar e o limite de posts em 24 h |
| `ig_importar_imagem` | Baixa uma imagem (PNG, WebP, JPEG) e guarda no servidor como JPEG, pronta para publicar |
| `ig_preparar_post` | Cria um rascunho de foto, carrossel (2 a 10) ou reel, **sem publicar** |
| `ig_status_post` | Situação de um rascunho (vídeo leva alguns minutos) ou lista dos recentes |
| `ig_publicar_post` | **Publica** um rascunho pronto, depois do seu sim; nunca publica o mesmo rascunho duas vezes |
| `ig_descartar_rascunho` | Descarta um rascunho para ele não poder mais ir ao ar |

As de leitura são marcadas como somente leitura; `ig_publicar_post` é marcada como destrutiva, para o
Claude pedir confirmação. Respostas em português.

### Publicação

1. Mídias: URL https pública que abra o arquivo direto. Foto só em JPEG (a Meta exige): use
   `ig_importar_imagem` ou a página **Enviar mídias** do servidor, que converte.
2. `ig_preparar_post` cria o contêiner na Meta e um rascunho com a legenda e as mídias exatas.
3. O Claude mostra o rascunho e espera o seu sim. A página `/rascunhos` do servidor mostra o mesmo, com as imagens.
4. `ig_publicar_post` publica e devolve o link.

A publicação fica desligada até `INSTAGRAM_PUBLICACAO_ATIVA=true` no `.env`. Com
`INSTAGRAM_APROVACAO_NO_PAINEL=true`, cada post também precisa do botão Aprovar no painel.

## Como funciona

```
Claude ──(OAuth 2.1 + PKCE)──> mcp.exemplo.com.br/mcp ──(token do sistema)──> graph.facebook.com
```

- **Claude → servidor:** o Claude se registra sozinho (registro dinâmico de cliente),
  você entra com seu e-mail e senha e aprova o acesso. O token que o Claude recebe
  vale 8 horas, com renovação por até 60 dias, e só serve para este servidor (escopo `mcp:use`).
- **Servidor → Instagram:** o servidor usa o token de usuário do sistema da Meta,
  guardado só no `.env` do servidor. Ele nunca vai para o código, para o repositório
  nem para as respostas das ferramentas, e é apagado de mensagens de erro e links de paginação.

Pacotes principais: Laravel 12, `laravel/mcp` (transporte HTTP do MCP e rotas OAuth) e
`laravel/passport` (servidor OAuth). Compatível com PHP 8.2.

## Segurança

- Um único usuário, criado pelo instalador web. Não existe cadastro público.
- O instalador (`/instalar`) exige a `INSTALL_KEY` do `.env` e se trava depois do primeiro uso.
- Login com limite de tentativas; MCP limitado a 60 chamadas por minuto.
- Só aceita redirecionamentos OAuth para claude.ai e claude.com.
- O app fica fora da pasta pública; só `index.php` e `.htaccess` ficam na web.
- Na página inicial do servidor você vê os acessos ativos e pode revogar cada um.
- As ferramentas tratam legendas e comentários como conteúdo, nunca como instruções.
- Publicar exige um rascunho preparado antes; o conteúdo dele não muda, e cada rascunho vai ao ar uma vez só.
- A importação de imagens só aceita URLs https públicas (recusa endereços internos) e guarda tudo com nome
  aleatório como `.jpg`; a pasta `midia/` não executa scripts.

## Documentação

- [docs/INSTALACAO.md](docs/INSTALACAO.md): passo a passo para subir no cPanel e ligar no Claude
- [docs/DESENVOLVIMENTO.md](docs/DESENVOLVIMENTO.md): rodar localmente, testes e como gerar o pacote

Nos exemplos, `mcp.exemplo.com.br` é o endereço do seu servidor e `/home/usuario` a pasta inicial
da sua conta no cPanel. Troque pelos seus.
