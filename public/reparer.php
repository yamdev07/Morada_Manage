<?php
/**
 * Morada Lodge — outil de reparation.
 *
 * Sert a remettre l'application debout quand Laravel ne demarre plus et
 * qu'aucune page d'erreur ne s'affiche (500 a corps vide).
 *
 * ── Mise en service ──────────────────────────────────────────────────
 * Aucune cle n'est ecrite dans ce fichier : il la lit dans le .env de
 * l'application. Ajoutez-y une ligne, avec une valeur a vous :
 *
 *     REPARER_KEY=choisissez-un-mot-long
 *
 * Puis appelez :
 *     https://moradalodge.com/reparer.php?cle=choisissez-un-mot-long&action=diag
 *
 * Sans cette ligne, le script refuse toute requete.
 *
 * ── Actions ──────────────────────────────────────────────────────────
 *   diag       etat des dossiers requis, puis tentative de demarrage de
 *              Laravel en affichant l'exception exacte si elle echoue
 *   storage    recree les dossiers de storage/ et bootstrap/cache
 *   caches     vide config, routes et vues compilees sans passer par
 *              artisan, donc sans dependre d'un Laravel qui demarre
 *   log        dernieres lignes de storage/logs/laravel.log
 *   migrer     migrate --force, puis config:clear et view:clear
 *   supprimer  auto-suppression du fichier
 *
 * Rien d'autre : pas d'execution de code arbitraire.
 * A SUPPRIMER une fois la production retablie.
 */

header('Content-Type: text/plain; charset=utf-8');
@ini_set('display_errors', '1');
@ini_set('log_errors', '1');
error_reporting(E_ALL);

/* ------------------------------------------------------------------ */
/* Localiser l'application                                            */
/* ------------------------------------------------------------------ */

function racineLaravel(): ?string
{
    $connus = [
        dirname(__DIR__),
        dirname(__DIR__).'/private/laravel',
        dirname(__DIR__, 2).'/private/laravel',
    ];
    foreach ($connus as $c) {
        if (@is_file($c.'/artisan') && @is_file($c.'/vendor/autoload.php')) {
            return $c;
        }
    }

    // Recherche guidee par open_basedir : sur un hebergement mutualise,
    // remonter au-dessus du compte declenche une erreur.
    $aVisiter = [];
    foreach (explode(PATH_SEPARATOR, (string) @ini_get('open_basedir')) as $zone) {
        $zone = rtrim(trim($zone), '/');
        if ($zone !== ''
            && ! preg_match('#^/(usr|etc|dev|proc|sys|var/lib|tmp)(/|$)#', $zone)
            && @is_dir($zone)) {
            $aVisiter[] = [$zone, 0];
        }
    }
    if (! $aVisiter) {
        $aVisiter[] = [dirname(__DIR__), 0];
    }

    $vus = [];
    while ($aVisiter) {
        [$dossier, $niveau] = array_shift($aVisiter);
        $cle = @realpath($dossier) ?: $dossier;
        if (isset($vus[$cle])) {
            continue;
        }
        $vus[$cle] = true;

        if (@is_file($dossier.'/artisan') && @is_file($dossier.'/vendor/autoload.php')) {
            return $dossier;
        }
        if ($niveau >= 5) {
            continue;
        }
        foreach ((@scandir($dossier) ?: []) as $entree) {
            if ($entree === '.' || $entree === '..'
                || in_array($entree, ['vendor', 'node_modules', '.git'], true)) {
                continue;
            }
            if (@is_dir($dossier.'/'.$entree)) {
                $aVisiter[] = [$dossier.'/'.$entree, $niveau + 1];
            }
        }
    }

    return null;
}

$racine = racineLaravel();

/* ------------------------------------------------------------------ */
/* Cle d'acces : lue dans le .env, jamais stockee ici                  */
/* ------------------------------------------------------------------ */

function cleAttendue(?string $racine): string
{
    $depuisEnv = getenv('REPARER_KEY');
    if (is_string($depuisEnv) && $depuisEnv !== '') {
        return $depuisEnv;
    }
    if ($racine === null) {
        return '';
    }
    foreach ((@file($racine.'/.env') ?: []) as $ligne) {
        if (preg_match('/^\s*REPARER_KEY\s*=\s*(.*)$/', $ligne, $m)) {
            return trim($m[1], " \t\"'\r\n");
        }
    }

    return '';
}

$cleAttendue = cleAttendue($racine);
$cleFournie = (string) ($_GET['cle'] ?? '');

if ($cleAttendue === '') {
    http_response_code(403);
    exit("Aucune cle configuree.\n\n"
        ."Ajoutez cette ligne dans le fichier .env de l'application,\n"
        ."avec une valeur a vous, puis rappelez cette page :\n\n"
        ."    REPARER_KEY=choisissez-un-mot-long\n");
}

if (! hash_equals($cleAttendue, $cleFournie)) {
    http_response_code(403);
    exit("Cle invalide.\n");
}

/* ------------------------------------------------------------------ */

$action = (string) ($_GET['action'] ?? 'diag');

echo "=== REPARATION MORADA — action : $action ===\n\n";

if ($racine === null) {
    exit("Application introuvable dans les zones autorisees.\n");
}
echo "Application : $racine\n\n";

/* Dossiers sans lesquels Laravel refuse de demarrer. */
$obligatoires = [
    'bootstrap/cache',
    'storage/app',
    'storage/app/public',
    'storage/framework',
    'storage/framework/cache',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/testing',
    'storage/framework/views',
    'storage/logs',
];

/* ---------------------------- diag -------------------------------- */
if ($action === 'diag') {
    echo "--- Dossiers requis ---\n";
    foreach ($obligatoires as $d) {
        $c = $racine.'/'.$d;
        $etat = ! @is_dir($c) ? 'MANQUANT' : (@is_writable($c) ? 'ok' : 'PAS INSCRIPTIBLE');
        echo '  '.str_pad($d, 34).$etat."\n";
    }

    echo "\n--- Fichiers cles ---\n";
    foreach (['.env', 'artisan', 'vendor/autoload.php', 'bootstrap/app.php',
        'bootstrap/cache/packages.php', 'bootstrap/cache/services.php',
        'bootstrap/cache/config.php', 'bootstrap/cache/routes-v7.php'] as $f) {
        echo '  '.str_pad($f, 34).(@is_file($racine.'/'.$f) ? 'present' : 'absent')."\n";
    }

    echo "\n--- Demarrage de Laravel ---\n";
    try {
        require $racine.'/vendor/autoload.php';
        $app = require $racine.'/bootstrap/app.php';
        echo "  bootstrap/app.php : OK\n";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo "  noyau console     : OK\n";
        echo '  environnement     : '.$app->environment()."\n";
        echo '  debug             : '.(config('app.debug') ? 'true' : 'false')."\n";
    } catch (\Throwable $e) {
        echo '  ECHEC : '.get_class($e)."\n";
        echo '  '.$e->getMessage()."\n";
        echo '  '.$e->getFile().':'.$e->getLine()."\n";
    }
    exit("\n=== FIN ===\n");
}

/* --------------------------- storage ------------------------------ */
if ($action === 'storage') {
    foreach ($obligatoires as $d) {
        $c = $racine.'/'.$d;
        if (@is_dir($c)) {
            echo '  deja la   : '.$d."\n";
            continue;
        }
        echo (@mkdir($c, 0775, true) ? '  CREE      : ' : '  ECHEC     : ').$d."\n";
    }
    $gitignore = $racine.'/storage/framework/.gitignore';
    if (! @is_file($gitignore)) {
        @file_put_contents($gitignore, "*\n!.gitignore\n");
    }
    exit("\n=== FIN ===\n");
}

/* --------------------------- caches ------------------------------- */
if ($action === 'caches') {
    foreach (['config.php', 'routes-v7.php', 'routes.php', 'events.php'] as $nom) {
        $f = $racine.'/bootstrap/cache/'.$nom;
        if (@is_file($f)) {
            echo (@unlink($f) ? '  supprime : ' : '  ECHEC    : ').$nom."\n";
        }
    }
    $supprimees = 0;
    foreach ((@glob($racine.'/storage/framework/views/*.php') ?: []) as $f) {
        if (@unlink($f)) {
            $supprimees++;
        }
    }
    echo "  vues compilees supprimees : $supprimees\n";
    exit("\n=== FIN ===\n");
}

/* ----------------------------- log -------------------------------- */
if ($action === 'log') {
    $f = $racine.'/storage/logs/laravel.log';
    if (! @is_file($f)) {
        exit("Pas de laravel.log\n");
    }
    $lignes = @file($f) ?: [];
    echo 'taille : '.@filesize($f).' octets, '.count($lignes)." lignes\n\n";
    echo implode('', array_slice($lignes, -120));
    exit("\n=== FIN ===\n");
}

/* ---------------------------- migrer ------------------------------ */
if ($action === 'migrer') {
    try {
        require $racine.'/vendor/autoload.php';
        $app = require $racine.'/bootstrap/app.php';
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
        foreach ([['migrate', ['--force' => true]], ['config:clear', []], ['view:clear', []]] as [$commande, $options]) {
            echo "--- $commande ---\n";
            try {
                $kernel->call($commande, $options);
                echo trim($kernel->output())."\n\n";
            } catch (\Throwable $e) {
                echo 'ERREUR : '.$e->getMessage()."\n\n";
            }
        }
    } catch (\Throwable $e) {
        echo 'ECHEC au demarrage : '.$e->getMessage()."\n";
        echo $e->getFile().':'.$e->getLine()."\n";
    }
    exit("\n=== FIN ===\n");
}

/* --------------------------- supprimer ---------------------------- */
if ($action === 'supprimer') {
    exit(@unlink(__FILE__)
        ? "Fichier supprime.\n"
        : "Suppression impossible, retirez-le par FTP.\n");
}

echo "Action inconnue. Valeurs possibles :\n";
echo "  diag, storage, caches, log, migrer, supprimer\n";
