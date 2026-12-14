<?php

use App\Mcp\Servers\InstagramServer;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
| Descoberta OAuth (/.well-known/...) e registro automático de cliente
| (/oauth/register), usados pelo Claude ao adicionar o conector.
*/
Mcp::oauthRoutes();

/*
| Endpoint MCP. Só aceita token emitido pelo próprio servidor (Passport)
| com o escopo mcp:use, e limita a 60 chamadas por minuto.
*/
Mcp::web('/mcp', InstagramServer::class)->middleware([
    'auth:api',
    CheckToken::using('mcp:use'),
    'throttle:mcp',
]);
