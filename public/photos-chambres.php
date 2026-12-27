<?php
/**
 * Morada Lodge — diagnostic des photos de chambres.
 *
 * Une fiche de chambre annonce « 3 photos » mais n'en affiche aucune :
 * les lignes existent en base, les fichiers non — ou pas a l'endroit
 * que le serveur web publie.
 *
 * Ce script ne fait que CONSTATER, sauf action=rapatrier qui deplace
 * les fichiers egares vers le dossier reellement servi. Il n'efface
 * jamais rien et ne touche pas a la base.
 *
 * Cle lue dans le .env de l'application (REPARER_KEY), jamais ecrite ici.
 *
 *   ?cle=...&action=etat        inventaire (defaut)
 *   ?cle=...&action=rapatrier   deplace les fichiers vers le dossier servi
 *   ?cle=...&action=supprimer   auto-suppression
 *
 * A SUPPRIMER une fois le diagnostic fait.
 */

header('Content-Type: text/plain; charset=utf-8');
@ini_set('display_errors', '1');
error_reporting(E_ALL);

/* ------------------------------------------------------------------ */
/* Localiser l'application                                            */
/* ------------------------------------------------------------------ */

function racineLaravel(): ?string
{
    foreach ([
        dirname(__DIR__),
        dirname(__DIR__).'/private/laravel',
        dirname(__DIR__, 2).'/private/laravel',
    ] as $c) {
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
        foreach ((@scandir($dossier) ?: []) as $e) {
            if ($e === '.' || $e === '..' || in_array($e, ['vendor', 'node_modules', '.git'], true)) {
                continue;
            }
            if (@is_dir($dossier.'/'.$e)) {
                $aVisiter[] = [$dossier.'/'.$e, $niveau + 1];
            }
        }
    }

    return null;
}

$racine = racineLaravel();

/* ------------------------------------------------------------------ */
/* Lecture du .env                                                     */
/* ------------------------------------------------------------------ */

function lireEnv(?string $racine): array
{
    $valeurs = [];
    if ($racine === null) {
        return $valeurs;
    }
    foreach ((@file($racine.'/.env') ?: []) as $ligne) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $ligne, $m)) {
            $valeurs[$m[1]] = trim($m[2], " \t\"'\r\n");
        }
    }

    return $valeurs;
}

$env = lireEnv($racine);

$cleAttendue = (string) (getenv('REPARER_KEY') ?: ($env['REPARER_KEY'] ?? ''));
if ($cleAttendue === '') {
    http_response_code(403);
    exit("Aucune cle configuree (REPARER_KEY absente du .env).\n");
}
if (! hash_equals($cleAttendue, (string) ($_GET['cle'] ?? ''))) {
    http_response_code(403);
    exit("Cle invalide.\n");
}

$action = (string) ($_GET['action'] ?? 'etat');

echo "=== PHOTOS DES CHAMBRES — action : $action ===\n\n";

if ($action === 'supprimer') {
    @unlink(__FILE__);
    exit(@is_file(__FILE__) ? "Echec de la suppression.\n" : "Fichier supprime.\n");
}

if ($racine === null) {
    exit("Application introuvable.\n");
}

$servi = __DIR__;                 // dossier reellement publie par le serveur
$publicApp = $racine.'/public';   // dossier public du depot, parfois different

echo "Application     : $racine\n";
echo "Dossier servi   : $servi\n";
echo "public/ du depot: $publicApp".($publicApp === $servi ? '  (identique)' : '  (DIFFERENT)')."\n\n";

/* ------------------------------------------------------------------ */
/* Base de donnees                                                     */
/* ------------------------------------------------------------------ */

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'] ?? '127.0.0.1',
            $env['DB_PORT'] ?? '3306',
            $env['DB_DATABASE'] ?? ''
        ),
        $env['DB_USERNAME'] ?? '',
        $env['DB_PASSWORD'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    exit('Connexion a la base impossible : '.$e->getMessage()."\n");
}

$lignes = $pdo->query(
    'SELECT i.id, i.room_id, i.url, i.created_at, r.number
       FROM images i
       LEFT JOIN rooms r ON r.id = i.room_id
   ORDER BY i.room_id, i.id'
)->fetchAll(PDO::FETCH_ASSOC);

echo '--- Lignes dans la table images : '.count($lignes)." ---\n\n";

if (! $lignes) {
    echo "Aucune photo enregistree en base.\n";
}

$aDeplacer = [];

foreach ($lignes as $l) {
    $numero = (string) ($l['number'] ?? '');
    $url = (string) $l['url'];

    echo sprintf(
        "  #%-4s chambre %-8s %s\n",
        $l['id'],
        $numero !== '' ? $numero : '(supprimee)',
        $url
    );

    // Tous les emplacements ou le fichier a pu atterrir.
    $candidats = [
        'servi'       => $servi.'/img/room/'.$numero.'/'.$url,
        'depot'       => $publicApp.'/img/room/'.$numero.'/'.$url,
        'servi-plat'  => $servi.'/img/room/'.$url,
        'depot-plat'  => $publicApp.'/img/room/'.$url,
        'storage'     => $racine.'/storage/app/public/'.$url,
    ];

    $trouve = false;
    foreach ($candidats as $ou => $chemin) {
        if (@is_file($chemin)) {
            $trouve = true;
            echo sprintf("          trouve dans %-11s %s octets\n", $ou, number_format((int) @filesize($chemin), 0, ',', ' '));
            if ($ou !== 'servi') {
                $aDeplacer[] = [$chemin, $servi.'/img/room/'.$numero.'/'.$url];
            }
        }
    }
    if (! $trouve) {
        echo "          FICHIER INTROUVABLE partout\n";
    }
}

/* ------------------------------------------------------------------ */
/* Contenu reel des dossiers                                           */
/* ------------------------------------------------------------------ */

function inventaire(string $base, string $etiquette): void
{
    echo "\n--- $etiquette\n    $base\n";
    if (! @is_dir($base)) {
        echo "    (dossier absent)\n";

        return;
    }
    $vide = true;
    foreach ((@scandir($base) ?: []) as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        $vide = false;
        $chemin = $base.'/'.$e;
        if (@is_dir($chemin)) {
            $fichiers = array_diff((@scandir($chemin) ?: []), ['.', '..']);
            echo sprintf("    %-20s dossier, %d fichier(s)\n", $e.'/', count($fichiers));
            foreach ($fichiers as $f) {
                echo sprintf("        %-30s %s octets\n", $f, number_format((int) @filesize($chemin.'/'.$f), 0, ',', ' '));
            }
        } else {
            echo sprintf("    %-20s %s octets\n", $e, number_format((int) @filesize($chemin), 0, ',', ' '));
        }
    }
    if ($vide) {
        echo "    (vide)\n";
    }
}

inventaire($servi.'/img/room', 'Dossier servi');
if ($publicApp !== $servi) {
    inventaire($publicApp.'/img/room', 'Dossier public du depot');
}

/* ------------------------------------------------------------------ */
/* Rapatriement                                                        */
/* ------------------------------------------------------------------ */

echo "\n--- Fichiers hors du dossier servi : ".count($aDeplacer)." ---\n";

if (! $aDeplacer) {
    echo "Rien a rapatrier.\n";
} elseif ($action !== 'rapatrier') {
    foreach ($aDeplacer as [$de, $vers]) {
        echo "  $de\n    -> $vers\n";
    }
    echo "\nRelancez avec &action=rapatrier pour les deplacer.\n";
} else {
    foreach ($aDeplacer as [$de, $vers]) {
        $dossier = dirname($vers);
        if (! @is_dir($dossier) && ! @mkdir($dossier, 0755, true) && ! @is_dir($dossier)) {
            echo "  ECHEC creation $dossier\n";

            continue;
        }
        if (@copy($de, $vers)) {
            echo "  copie  ".basename($vers)."\n";
        } else {
            echo "  ECHEC  $de\n";
        }
    }
}

/* ------------------------------------------------------------------ */
/* Recherche sur tout le compte                                        */
/* ------------------------------------------------------------------ */

if ($action === 'chercher') {
    echo "\n--- Recherche des fichiers sur tout le compte ---\n";

    $zones = [];
    foreach (explode(PATH_SEPARATOR, (string) @ini_get('open_basedir')) as $zone) {
        $zone = rtrim(trim($zone), '/');
        if ($zone !== ''
            && ! preg_match('#^/(usr|etc|dev|proc|sys|var/lib)(/|$)#', $zone)
            && @is_dir($zone)) {
            $zones[] = $zone;
        }
    }
    if (! $zones) {
        $zones[] = dirname(__DIR__);
    }

    $trouves = 0;
    $examinés = 0;
    foreach ($zones as $zone) {
        echo "  zone : $zone\n";
        $pile = [[$zone, 0]];
        while ($pile) {
            [$dossier, $niveau] = array_pop($pile);
            if ($niveau > 8) {
                continue;
            }
            foreach ((@scandir($dossier) ?: []) as $e) {
                if ($e === '.' || $e === '..'
                    || in_array($e, ['vendor', 'node_modules', '.git', 'cache'], true)) {
                    continue;
                }
                $chemin = $dossier.'/'.$e;
                if (@is_link($chemin)) {
                    continue;
                }
                if (@is_dir($chemin)) {
                    $pile[] = [$chemin, $niveau + 1];
                } else {
                    $examinés++;
                    if (stripos($e, 'WhatsApp Image') !== false
                        || preg_match('/\.(jpe?g|png|webp)$/i', $e) && stripos($chemin, '/img/room') !== false) {
                        $trouves++;
                        echo sprintf("    TROUVE  %s  (%s octets)\n", $chemin, number_format((int) @filesize($chemin), 0, ',', ' '));
                    }
                }
            }
        }
    }
    echo "  fichiers examines : $examinés\n";
    echo "  correspondances   : $trouves\n";
}

/* ------------------------------------------------------------------ */
/* Essai d'ecriture : le prochain envoi aboutira-t-il ?                */
/* ------------------------------------------------------------------ */

if ($action === 'essai') {
    echo "\n--- Essai d'ecriture dans le dossier des photos ---\n";

    // Exactement le chemin que calcule ImageController::store(), donc
    // public_path('img/room/<numero>') une fois usePublicPath applique.
    $dossier = $servi.'/img/room/_essai';
    $fichier = $dossier.'/essai avec espaces (1).txt';

    if (! @is_dir($dossier) && ! @mkdir($dossier, 0755, true) && ! @is_dir($dossier)) {
        echo "  ECHEC : impossible de creer $dossier\n";
        echo "  -> le prochain envoi de photo echouera aussi.\n";
    } elseif (@file_put_contents($fichier, 'essai') === false) {
        echo "  ECHEC : dossier cree mais fichier non ecrit.\n";
    } else {
        echo "  dossier cree  : $dossier\n";
        echo "  fichier ecrit : ".basename($fichier)."\n";
        echo "  proprietaire  : ".(function_exists('posix_getpwuid')
            ? (posix_getpwuid(fileowner($fichier))['name'] ?? '?')
            : fileowner($fichier))."\n";
        echo "  droits        : ".substr(sprintf('%o', fileperms($fichier)), -4)."\n";
        echo "  URL a tester  : https://moradalodge.com/img/room/_essai/".rawurlencode(basename($fichier))."\n";
    }
}

if ($action === 'nettoyer-essai') {
    $dossier = $servi.'/img/room/_essai';
    foreach ((@scandir($dossier) ?: []) as $e) {
        if ($e !== '.' && $e !== '..') {
            @unlink($dossier.'/'.$e);
        }
    }
    @rmdir($dossier);
    echo "\nEssai nettoye : ".(@is_dir($dossier) ? 'ECHEC' : 'OK')."\n";
}

echo "\n=== FIN ===\n";
