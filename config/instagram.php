<?php

return [

    /*
    | Token de acesso da Meta (token do usuário do sistema, login unificado).
    | Fica só no .env do servidor. Nunca vai para o código, para o Git
    | nem para as respostas das ferramentas.
    */
    'token' => env('INSTAGRAM_TOKEN'),

    /*
    | ID da conta profissional do Instagram (veja docs/INSTALACAO.md, passo 1).
    */
    'account_id' => env('INSTAGRAM_ACCOUNT_ID'),

    /*
    | Versão da Graph API. As respostas de 12/12/2026 apontavam para v27.0.
    */
    'graph_version' => env('INSTAGRAM_GRAPH_VERSION', 'v27.0'),

    'graph_base_url' => env('INSTAGRAM_GRAPH_BASE_URL', 'https://graph.facebook.com'),

    /*
    | Tempo máximo de cada chamada à Meta, em segundos. A hospedagem corta
    | scripts longos, então fica bem abaixo do limite.
    */
    'timeout' => (int) env('INSTAGRAM_TIMEOUT', 15),

    /*
    | Publicação (Fase 3). Desligada até você ligar no .env do servidor.
    | Com ela desligada, as ferramentas de preparar e publicar recusam tudo.
    */
    'publicacao_ativa' => (bool) env('INSTAGRAM_PUBLICACAO_ATIVA', false),

    /*
    | Trava extra: com true, ig_publicar_post só publica um rascunho que você
    | aprovou com o botão "Aprovar" na página do rascunho no servidor
    | (https://mcp.exemplo.com.br/rascunhos), além da aprovação no Claude.
    */
    'aprovacao_no_painel' => (bool) env('INSTAGRAM_APROVACAO_NO_PAINEL', false),

    /*
    | Pasta pública (dentro da raiz do subdomínio) onde ficam as mídias
    | enviadas ou importadas, para a Meta buscar pela URL.
    */
    'pasta_midia' => 'midia',

    /*
    | Tamanho máximo de uma imagem importada por URL, em MB.
    */
    'imagem_max_mb' => 15,

];
