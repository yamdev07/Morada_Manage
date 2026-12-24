<?php

/*
|--------------------------------------------------------------------------
| Point d'entree du SERVEUR — a deposer dans /web/index.php
|--------------------------------------------------------------------------
|
| NE PAS confondre avec public/index.php, qui sert en local.
|
| Sur l'hebergement, le dossier public et l'application sont separes :
|
|     /var/www/clients/client1/web21/web              <- dossier public
|     /var/www/clients/client1/web21/private/laravel  <- l'application
|
| Le index.php standard de Laravel fait require __DIR__.'/../vendor/...',
| ce qui pointe ici vers la racine du compte, ou il n'y a pas de vendor.
| Resultat : erreur fatale avant tout, 500 a corps vide, aucun journal.
|
| Ce fichier cherche donc la racine de l'application au lieu de la supposer.
|
*/

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/* Emplacements possibles de l'application, du plus probable au moins. */
$candidats = [
    dirname(__DIR__).'/private/laravel',
    '/var/www/clients/client1/web21/private/laravel',
    dirname(__DIR__, 2).'/private/laravel',
    dirname(__DIR__),
];

$racine = null;
foreach ($candidats as $chemin) {
    if (@is_file($chemin.'/vendor/autoload.php') && @is_file($chemin.'/bootstrap/app.php')) {
        $racine = $chemin;
        break;
    }
}

if ($racine === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Application introuvable.\n\n";
    echo 'Ce fichier : '.__DIR__."\n\n";
    echo "Emplacements essayes :\n";
    foreach ($candidats as $chemin) {
        echo '  '.$chemin."\n";
    }
    exit(1);
}

/* Mode maintenance, s'il a ete active par php artisan down. */
if (file_exists($maintenance = $racine.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $racine.'/vendor/autoload.php';

$app = require_once $racine.'/bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$response = tap($kernel->handle(
    $request = Request::capture()
))->send();

$kernel->terminate($request, $response);
