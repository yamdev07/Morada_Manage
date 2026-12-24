<?php
/**
 * Morada Lodge — localiser l'application.
 *
 * Ne modifie rien : lecture seule.
 * A deposer dans /web/ puis ouvrir :
 *     https://moradalodge.com/trouver.php?cle=morada-setup-2026
 *
 * Meme cle que setup.php (variable SETUP_KEY si elle est definie).
 * A SUPPRIMER une fois le diagnostic fait.
 */

// Meme convention que setup.php : la variable d'environnement l'emporte.
/*
 * Cle d'acces : aucune valeur par defaut.
 *
 * Une valeur par defaut ecrite dans le depot n'est pas un secret : elle
 * ouvre l'outil a quiconque a lu le code. La cle doit donc venir de
 * l'environnement, ou de la ligne REPARER_KEY du .env de l'application.
 */
function cleConfiguree(?string $racineApp): string
{
    foreach (['REPARER_KEY', 'SETUP_KEY'] as $nom) {
        $v = getenv($nom);
        if (is_string($v) && $v !== '') {
            return $v;
        }
    }
    foreach ([$racineApp, dirname(__DIR__), dirname(__DIR__).'/private/laravel'] as $base) {
        if ($base === null) {
            continue;
        }
        foreach ((@file($base.'/.env') ?: []) as $ligne) {
            if (preg_match('/^\s*(REPARER_KEY|SETUP_KEY)\s*=\s*(.*)$/', $ligne, $m)) {
                $valeur = trim($m[2], " \t\"'\r\n");
                if ($valeur !== '') {
                    return $valeur;
                }
            }
        }
    }

    return '';
}

$CLE_CONFIGUREE = cleConfiguree(null);

if ($CLE_CONFIGUREE === '') {
    http_response_code(403);
    exit("Aucune cle configuree.\n\n"
        ."Ajoutez cette ligne au .env de l'application, avec une valeur a vous :\n\n"
        ."    REPARER_KEY=choisissez-un-mot-long\n");
}

header('Content-Type: text/plain; charset=utf-8');
// open_basedir fait hurler PHP a chaque dossier interdit : on masque le bruit.
@ini_set('display_errors', '0');
error_reporting(0);

if (! hash_equals($CLE_CONFIGUREE, (string) ($_GET['cle'] ?? ''))) {
    http_response_code(403);
    exit("Cle invalide.\n");
}

echo "=== LOCALISATION DE L'APPLICATION ===\n\n";
echo 'Ce script : '.__DIR__."\n";
echo 'PHP        : '.PHP_VERSION."\n";

$base = @ini_get('open_basedir');
echo 'open_basedir : '.($base ?: '(aucun)')."\n\n";

/* Racines autorisees et plausibles. */
$racines = [];
foreach (explode(PATH_SEPARATOR, (string) $base) as $p) {
    $p = rtrim(trim($p), '/');
    if ($p === '' || str_starts_with($p, '/usr') || str_starts_with($p, '/etc')
        || str_starts_with($p, '/dev') || str_starts_with($p, '/var/lib')) {
        continue;
    }
    $racines[] = $p;
}
$racines[] = __DIR__;
$racines[] = dirname(__DIR__).'/private';
$racines = array_values(array_unique(array_filter($racines, fn ($d) => @is_dir($d))));

echo "Zones explorees :\n";
foreach ($racines as $r) {
    echo "  $r\n";
}
echo "\n";

/* ---------- 1. Contenu des zones, liens compris ---------- */
function lister(string $chemin): void
{
    echo "--- $chemin ---\n";
    $entrees = @scandir($chemin);
    if ($entrees === false) {
        echo "  (illisible)\n\n";
        return;
    }
    $entrees = array_diff($entrees, ['.', '..']);
    if (! $entrees) {
        echo "  (vide)\n\n";
        return;
    }
    sort($entrees);
    foreach ($entrees as $e) {
        $c = $chemin.'/'.$e;
        if (@is_link($c)) {
            $cible = @readlink($c);
            $reel = @realpath($c);
            $etat = $reel && @is_dir($reel) ? 'OK' : 'CASSE ou hors zone';
            echo '  '.str_pad($e, 26)." LIEN -> ".($cible ?: '?')."   [$etat]\n";
        } else {
            echo '  '.str_pad($e, 26).' '.(@is_dir($c) ? 'dossier' : 'fichier')."\n";
        }
    }
    echo "\n";
}

foreach ($racines as $r) {
    lister($r);
}

/* ---------- 2. Recherche de artisan ---------- */
echo "=== RECHERCHE DE artisan + vendor ===\n\n";

$trouves = [];
$aVisiter = [];
foreach ($racines as $r) {
    $aVisiter[] = [$r, 0];
}
$vus = [];
$compte = 0;

while ($aVisiter && $compte < 15000) {
    [$d, $n] = array_shift($aVisiter);
    $cle = @realpath($d) ?: $d;
    if (isset($vus[$cle])) {
        continue;
    }
    $vus[$cle] = true;
    $compte++;

    if (@is_file($d.'/artisan')) {
        $trouves[] = $d;
        continue;
    }
    if ($n >= 6) {
        continue;
    }
    $entrees = @scandir($d);
    if ($entrees === false) {
        continue;
    }
    foreach ($entrees as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        if (in_array($e, ['vendor', 'node_modules', '.git', 'cache'], true)) {
            continue;
        }
        $c = $d.'/'.$e;
        if (@is_dir($c)) {
            $aVisiter[] = [$c, $n + 1];
        }
    }
}

echo "dossiers parcourus : $compte\n\n";

if (! $trouves) {
    echo "Aucun artisan trouve dans les zones autorisees.\n";
    echo "Copiez tout ce texte et envoyez-le.\n";
} else {
    foreach ($trouves as $t) {
        echo "APPLICATION TROUVEE : $t\n";
        echo '  chemin reel      : '.(@realpath($t) ?: '?')."\n";
        echo '  vendor/autoload  : '.(@is_file($t.'/vendor/autoload.php') ? 'oui' : 'NON')."\n";
        echo '  public/index.php : '.(@is_file($t.'/public/index.php') ? 'oui' : 'NON')."\n";
        echo '  .env             : '.(@is_file($t.'/.env') ? 'oui' : 'non')."\n";
        $m = $t.'/database/migrations';
        if (@is_dir($m)) {
            $f = array_values(array_diff(@scandir($m) ?: [], ['.', '..']));
            sort($f);
            echo '  migrations       : '.count($f)." fichiers, derniere = ".(end($f) ?: '?')."\n";
        }
        echo '  bootstrap/cache  : '.implode(', ', array_values(array_diff(@scandir($t.'/bootstrap/cache') ?: [], ['.', '..', '.gitignore'])) ?: ['(vide)'])."\n\n";
    }
}

echo "=== FIN — copiez tout, puis supprimez ce fichier ===\n";
