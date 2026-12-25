<?php
/**
 * Morada Lodge — lien public vers storage.
 *
 * Les photos televersees depuis le back-office sont rangees dans
 * storage/app/public, hors du dossier public. Laravel les sert grace a un
 * lien symbolique /storage qui pointe dessus. Sur cet hebergement ce lien
 * doit viser deux dossiers eloignes :
 *
 *     /var/www/clients/client1/web21/web/storage
 *         -> /var/www/clients/client1/web21/private/laravel/storage/app/public
 *
 * `php artisan storage:link` ne sait pas le faire ici : il se fie a
 * public_path(), qui ne vaut le bon dossier qu'au travers du point d'entree
 * du serveur. Sans ce lien, chaque photo du back-office s'affiche cassee.
 *
 * ── Cle ──────────────────────────────────────────────────────────────
 * Lue dans le .env de l'application, jamais ecrite ici, la meme que
 * reparer.php et deployer.php :
 *
 *     REPARER_KEY=votre-mot-long
 *
 * ── Actions ──────────────────────────────────────────────────────────
 *   etat       (defaut) ce que vise le lien, et ce que contient la source
 *   creer      cree le lien, ou le repare s'il pointe dans le vide
 *   supprimer  auto-suppression du fichier
 */

header('Content-Type: text/plain; charset=utf-8');
@ini_set('display_errors', '1');
error_reporting(E_ALL);

/* ------------------------------------------------------------------ */

function racineLaravel(): ?string
{
    $connus = [
        dirname(__DIR__).'/private/laravel',
        '/var/www/clients/client1/web21/private/laravel',
        dirname(__DIR__, 2).'/private/laravel',
        dirname(__DIR__),
    ];
    foreach ($connus as $c) {
        if (@is_file($c.'/artisan') && @is_file($c.'/vendor/autoload.php')) {
            return $c;
        }
    }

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

$racine = racineLaravel();
$cleAttendue = cleAttendue($racine);

if ($cleAttendue === '') {
    http_response_code(403);
    exit("Aucune cle configuree.\n\n"
        ."Ajoutez REPARER_KEY=... dans le .env de l'application.\n");
}
if (! hash_equals($cleAttendue, (string) ($_GET['cle'] ?? ''))) {
    http_response_code(403);
    exit("Cle invalide.\n");
}

$action = (string) ($_GET['action'] ?? 'etat');

echo "=== LIEN STORAGE MORADA — action : $action ===\n\n";

if ($racine === null) {
    exit("Application introuvable dans les zones autorisees.\n");
}

$source = $racine.'/storage/app/public';
$lien = __DIR__.'/storage';

echo "Source attendue : $source\n";
echo "Lien a creer    : $lien\n\n";

/* --------------------------- supprimer ---------------------------- */
if ($action === 'supprimer') {
    exit(@unlink(__FILE__)
        ? "Fichier supprime.\n"
        : "Suppression impossible, retirez-le par FTP.\n");
}

/** Decrit l'etat actuel du lien. */
function etatDuLien(string $lien, string $source): string
{
    if (@is_link($lien)) {
        $cible = @readlink($lien);
        $valide = @is_dir($lien);

        return 'lien symbolique vers '.($cible ?: '?')
            .($valide ? ' (valide)' : ' (BRISE : la cible n\'existe pas)');
    }
    if (@is_dir($lien)) {
        return 'un vrai dossier, pas un lien';
    }
    if (@file_exists($lien)) {
        return 'un fichier, ce qui est anormal';
    }

    return 'ABSENT';
}

echo '--- Etat du lien ---'."\n";
echo '  '.etatDuLien($lien, $source)."\n";
if (@is_dir($lien) && ! @is_link($lien)) {
    $dedans = array_values(array_diff((array) (@scandir($lien) ?: []), ['.', '..']));
    echo '  contenu : '.count($dedans)." entree(s)\n";
    foreach (array_slice($dedans, 0, 20) as $e) {
        echo '      '.$e."\n";
    }
}
echo "\n";

echo '--- Source ---'."\n";
if (! @is_dir($source)) {
    echo "  ABSENTE : $source\n";
} else {
    $entrees = array_values(array_diff((array) (@scandir($source) ?: []), ['.', '..']));
    echo '  '.count($entrees)." entree(s)\n";
    foreach (array_slice($entrees, 0, 25) as $e) {
        $c = $source.'/'.$e;
        echo '    '.(@is_dir($c) ? '[dossier] ' : '          ').$e
            .(@is_file($c) ? ' — '.number_format((int) @filesize($c), 0, ',', ' ').' octets' : '')."\n";
    }
    if (count($entrees) > 25) {
        echo '    … et '.(count($entrees) - 25)." autres\n";
    }
}

/* ------------------- Photos de chambres --------------------------- */

/*
| ImageController ecrit dans public_path('img/room/{numero}'). Avant que
| le point d'entree du serveur n'appelle usePublicPath(), public_path()
| designait $racine/public, hors du dossier servi par le web : les photos
| televersees y sont restees, invisibles. On les cherche aux deux endroits.
*/
$ancien = $racine.'/public/img/room';
$correct = __DIR__.'/img/room';

function inventaire(string $dossier): array
{
    if (! @is_dir($dossier)) {
        return [];
    }
    $trouve = [];
    foreach ((@scandir($dossier) ?: []) as $chambre) {
        if ($chambre === '.' || $chambre === '..' || ! @is_dir($dossier.'/'.$chambre)) {
            continue;
        }
        foreach ((@scandir($dossier.'/'.$chambre) ?: []) as $f) {
            if ($f !== '.' && $f !== '..' && @is_file($dossier.'/'.$chambre.'/'.$f)) {
                $trouve[] = $chambre.'/'.$f;
            }
        }
    }
    sort($trouve);

    return $trouve;
}

$horsLigne = inventaire($ancien);
$enLigne = inventaire($correct);

echo "\n--- Photos de chambres ---\n";
echo '  hors du dossier public : '.count($horsLigne).' — '.$ancien."\n";
foreach (array_slice($horsLigne, 0, 20) as $f) {
    echo '      '.$f."\n";
}
echo '  servies par le web     : '.count($enLigne).' — '.$correct."\n";
foreach (array_slice($enLigne, 0, 20) as $f) {
    echo '      '.$f."\n";
}

/* ----------------------------- etat ------------------------------- */
if ($action === 'etat') {
    exit("\n=== FIN ===\n");
}

/* --------------------------- rapatrier ---------------------------- */
if ($action === 'rapatrier') {
    echo "\n--- Rapatriement ---\n";
    if (! $horsLigne) {
        exit("  Rien a deplacer.\n\n=== FIN ===\n");
    }
    $faits = $sautes = $echecs = 0;
    foreach ($horsLigne as $relatif) {
        $de = $ancien.'/'.$relatif;
        $vers = $correct.'/'.$relatif;
        if (@is_file($vers)) {
            $sautes++;
            echo '  deja la  : '.$relatif."\n";
            continue;
        }
        if (! @is_dir(dirname($vers)) && ! @mkdir(dirname($vers), 0775, true)) {
            $echecs++;
            echo '  ECHEC    : '.$relatif." (dossier)\n";
            continue;
        }
        if (@copy($de, $vers)) {
            $faits++;
            echo '  COPIEE   : '.$relatif."\n";
        } else {
            $echecs++;
            echo '  ECHEC    : '.$relatif."\n";
        }
    }
    echo "\n  copiees : $faits, deja presentes : $sautes, echecs : $echecs\n";
    echo "  (les originaux sont laisses en place, rien n'est supprime)\n";
    exit("\n=== FIN ===\n");
}

/* ----------------------------- creer ------------------------------ */
if ($action === 'creer') {
    echo "\n--- Creation ---\n";

    if (! @is_dir($source) && ! @mkdir($source, 0775, true)) {
        exit("  ECHEC : impossible de creer $source\n");
    }

    /* Un lien brise doit partir avant d'etre refait. */
    if (@is_link($lien)) {
        if (@is_dir($lien) && @realpath($lien) === @realpath($source)) {
            exit("  Rien a faire : le lien existe deja et pointe au bon endroit.\n\n=== FIN ===\n");
        }
        echo (@unlink($lien) ? "  ancien lien retire\n" : "  ECHEC : ancien lien impossible a retirer\n");
    } elseif (@is_dir($lien)) {
        $dedans = array_values(array_diff((array) (@scandir($lien) ?: []), ['.', '..']));

        // Un .gitignore seul ne contient aucune donnee : c'est le vestige
        // d'un depot, pas un dossier de fichiers a preserver.
        $sansValeur = array_values(array_diff($dedans, ['.gitignore', 'index.html']));
        if ($sansValeur) {
            exit("  ARRET : $lien est un vrai dossier et contient ".count($sansValeur)." fichier(s) utile(s).\n"
                ."  Rien n'est touche. A examiner par FTP avant d'aller plus loin.\n");
        }
        foreach ($dedans as $vestige) {
            @unlink($lien.'/'.$vestige);
        }
        if (! @rmdir($lien)) {
            exit("  ARRET : dossier vide mais impossible a retirer. A faire par FTP.\n");
        }
        echo '  dossier retire ('.(implode(', ', $dedans) ?: 'vide')."), il prenait la place du lien\n";
    } elseif (@file_exists($lien)) {
        exit("  ARRET : $lien existe et n'est ni un lien ni un dossier.\n");
    }

    if (@symlink($source, $lien)) {
        echo "  LIEN CREE\n";
        echo '  verification : '.etatDuLien($lien, $source)."\n";
        exit("\n=== FIN ===\n");
    }

    echo "  ECHEC de symlink()\n";
    $desactivees = (string) @ini_get('disable_functions');
    if (stripos($desactivees, 'symlink') !== false) {
        echo "  symlink() est desactivee par l'hebergeur.\n";
    }
    echo "  Creez le lien par FTP ou demandez-le au support, de :\n";
    echo "    $lien\n  vers :\n    $source\n";
    exit("\n=== FIN ===\n");
}

echo "\nAction inconnue. Valeurs possibles : etat, creer, rapatrier, supprimer\n";
