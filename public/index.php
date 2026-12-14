<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
| Funciona nos dois formatos:
| - padrão do Laravel: esta pasta é public/ dentro do projeto;
| - cPanel: esta pasta é a raiz do subdomínio (mcp.exemplo.com.br) e o
|   projeto fica ao lado, em ../instagram-mcp, fora do alcance da web.
*/
$base = is_file(__DIR__.'/../instagram-mcp/vendor/autoload.php')
    ? __DIR__.'/../instagram-mcp'
    : __DIR__.'/..';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $base.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
