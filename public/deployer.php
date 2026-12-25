<?php
/**
 * Morada Lodge — passerelle de deploiement.
 *
 * Installe sur le serveur la derniere version publiee sur GitHub, sans FTP.
 * Pensee pour cet hebergement precis, ou le dossier public et l'application
 * ne sont pas au meme endroit :
 *
 *     /var/www/clients/client1/web21/web              <- dossier public
 *     /var/www/clients/client1/web21/private/laravel  <- l'application
 *
 * ── Mise en service ──────────────────────────────────────────────────
 * Aucune cle n'est ecrite ici : le script la lit dans le .env de
 * l'application, la meme que reparer.php :
 *
 *     REPARER_KEY=votre-mot-long
 *
 * Sans cette ligne, toute requete est refusee.
 *
 * ── Actions ──────────────────────────────────────────────────────────
 *   etat       ce qui est installe, ce qui est disponible sur GitHub,
 *              et si le serveur sait telecharger et decompresser
 *   deployer   installe la version demandee ; ajoutez &essai=1 pour voir
 *              la liste des fichiers sans rien ecrire
 *   nettoyer   retire du dossier public les outils de diagnostic laisses
 *              derriere (diag.php, trouver.php, setup.php…)
 *   supprimer  auto-suppression du fichier
 *
 * Le depot est en dur : ce script ne telecharge rien d'autre. Il n'ecrase
 * jamais .env, storage/ ni vendor/, et ne supprime aucun fichier.
 *
 * A SUPPRIMER une fois le deploiement termine.
 */

header('Content-Type: text/plain; charset=utf-8');
@ini_set('display_errors', '1');
error_reporting(E_ALL);
@set_time_limit(300);

/** Seule source autorisee. */
const DEPOT = 'yamdev07/Morada_Manage';

/* ------------------------------------------------------------------ */
/* Localiser l'application                                            */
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

    // Recherche guidee par open_basedir : remonter au-dessus du compte
    // declenche une erreur sur un hebergement mutualise.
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

$racine = racineLaravel();
$public = __DIR__;
$cleAttendue = cleAttendue($racine);

if ($cleAttendue === '') {
    http_response_code(403);
    exit("Aucune cle configuree.\n\n"
        ."Ajoutez cette ligne dans le fichier .env de l'application,\n"
        ."avec une valeur a vous, puis rappelez cette page :\n\n"
        ."    REPARER_KEY=choisissez-un-mot-long\n");
}

if (! hash_equals($cleAttendue, (string) ($_GET['cle'] ?? ''))) {
    http_response_code(403);
    exit("Cle invalide.\n");
}

/* ------------------------------------------------------------------ */
/* Outils                                                             */
/* ------------------------------------------------------------------ */

/** Telecharge une URL vers un fichier. Retourne null si tout va bien. */
function telecharger(string $url, string $vers): ?string
{
    if (function_exists('curl_init')) {
        $fp = @fopen($vers, 'wb');
        if (! $fp) {
            return "ouverture impossible : $vers";
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_USERAGENT => 'morada-deployer',
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if (! $ok) {
            return "curl : $err";
        }
        if ($code !== 200) {
            return "curl : code HTTP $code";
        }

        return null;
    }

    if (! @ini_get('allow_url_fopen')) {
        return 'ni curl ni allow_url_fopen : telechargement impossible';
    }
    $contexte = stream_context_create(['http' => [
        'timeout' => 180,
        'user_agent' => 'morada-deployer',
        'follow_location' => 1,
    ]]);
    $donnees = @file_get_contents($url, false, $contexte);
    if ($donnees === false) {
        return 'file_get_contents a echoue';
    }

    return @file_put_contents($vers, $donnees) === false ? "ecriture impossible : $vers" : null;
}

/** Lit une URL courte en memoire (API GitHub). */
function lireUrl(string $url): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'morada-deployer',
        ]);
        $r = curl_exec($ch);
        curl_close($ch);

        return is_string($r) ? $r : null;
    }
    $r = @file_get_contents($url, false, stream_context_create(['http' => [
        'timeout' => 30, 'user_agent' => 'morada-deployer',
    ]]));

    return is_string($r) ? $r : null;
}

/** Supprime un dossier et son contenu. */
function effacerDossier(string $dossier): void
{
    foreach ((@scandir($dossier) ?: []) as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        $c = $dossier.'/'.$e;
        is_dir($c) && ! is_link($c) ? effacerDossier($c) : @unlink($c);
    }
    @rmdir($dossier);
}

/**
 * Recopie source vers destination.
 *
 * N'efface rien : les fichiers presents a destination et absents de la
 * source restent en place. $exclus ne s'applique qu'au premier niveau.
 *
 * @param  array<string,int>  $compte
 */
function recopier(string $source, string $destination, array $exclus, bool $essai, array &$compte, array &$journal, string $prefixe = ''): void
{
    if (@is_file($source)) {
        $identique = @is_file($destination) && @filesize($source) === @filesize($destination)
            && @md5_file($source) === @md5_file($destination);
        if ($identique) {
            $compte['inchanges']++;

            return;
        }
        $neuf = ! @is_file($destination);
        if (! $essai) {
            $parent = dirname($destination);
            if (! @is_dir($parent)) {
                @mkdir($parent, 0775, true);
            }
            if (! @copy($source, $destination)) {
                $compte['echecs']++;
                $journal[] = '  ECHEC    '.$prefixe;

                return;
            }
        }
        $compte[$neuf ? 'ajoutes' : 'remplaces']++;
        $journal[] = '  '.($neuf ? 'ajoute   ' : 'remplace ').$prefixe;

        return;
    }

    if (! @is_dir($source)) {
        return;
    }
    if (! $essai && ! @is_dir($destination) && ! @mkdir($destination, 0775, true)) {
        $compte['echecs']++;
        $journal[] = '  ECHEC    '.$prefixe.'/ (creation du dossier)';

        return;
    }
    foreach ((@scandir($source) ?: []) as $e) {
        if ($e === '.' || $e === '..' || in_array($e, $exclus, true)) {
            continue;
        }
        recopier($source.'/'.$e, $destination.'/'.$e, [], $essai, $compte, $journal,
            ($prefixe === '' ? '' : $prefixe.'/').$e);
    }
}

/* ------------------------------------------------------------------ */

$action = (string) ($_GET['action'] ?? 'etat');
$ref = (string) ($_GET['ref'] ?? 'main');
if (! preg_match('#^[A-Za-z0-9._/-]{1,80}$#', $ref)) {
    exit("Reference invalide.\n");
}

echo "=== DEPLOIEMENT MORADA — action : $action ===\n\n";

if ($racine === null) {
    exit("Application introuvable dans les zones autorisees.\n");
}

echo "Application    : $racine\n";
echo "Dossier public : $public\n\n";

$marqueur = $racine.'/storage/app/deploiement.json';

/* Ce qui est recopie, et ou. Rien d'autre n'est touche. */
$versApplication = [
    'app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config',
    'database', 'lang', 'resources', 'routes',
    'artisan', 'composer.json', 'composer.lock',
];

/* Jamais recopies dans le dossier public. */
$exclusPublic = [
    'index.php',        // remplace par deploy/index.php, adapte au serveur
    'reparer.php', 'setup.php', 'trouver.php',
    'diag.php', 'ou-est-laravel.php',
    'storage',          // lien symbolique vers storage/app/public
    '.htaccess',        // propre au serveur, jamais ecrase
    'hot',
];

/* ----------------------------- etat ------------------------------- */
if ($action === 'etat') {
    echo "--- Serveur ---\n";
    echo '  PHP                '.PHP_VERSION."\n";
    echo '  ZipArchive         '.(class_exists('ZipArchive') ? 'disponible' : 'ABSENT')."\n";
    echo '  curl               '.(function_exists('curl_init') ? 'disponible' : 'absent')."\n";
    echo '  allow_url_fopen    '.(@ini_get('allow_url_fopen') ? 'oui' : 'non')."\n";
    echo '  memory_limit       '.@ini_get('memory_limit')."\n";

    echo "\n--- Droits d'ecriture ---\n";
    foreach ([$public => 'dossier public', $racine.'/app' => 'app', $racine.'/config' => 'config',
        $racine.'/resources' => 'resources', $racine.'/routes' => 'routes',
        $racine.'/storage/app' => 'storage/app'] as $chemin => $nom) {
        $etat = ! @is_dir($chemin) ? 'MANQUANT' : (@is_writable($chemin) ? 'ok' : 'PAS INSCRIPTIBLE');
        echo '  '.str_pad($nom, 19).$etat."\n";
    }

    echo "\n--- Version installee ---\n";
    if (@is_file($marqueur)) {
        echo '  '.trim((string) @file_get_contents($marqueur))."\n";
    } else {
        echo "  aucun deploiement par cet outil jusqu'ici\n";
    }

    echo "\n--- Dernier commit publie sur GitHub ---\n";
    $reponse = lireUrl('https://api.github.com/repos/'.DEPOT.'/commits/'.rawurlencode($ref));
    if ($reponse === null) {
        echo "  injoignable (le serveur ne sort peut-etre pas sur Internet)\n";
    } else {
        $json = json_decode($reponse, true);
        if (isset($json['sha'])) {
            echo '  '.substr($json['sha'], 0, 7).' — '
                .trim(strtok((string) ($json['commit']['message'] ?? ''), "\n"))."\n";
            echo '  '.($json['commit']['author']['date'] ?? '')."\n";
        } else {
            echo '  reponse inattendue : '.substr($reponse, 0, 200)."\n";
        }
    }

    echo "\n--- Outils encore exposes dans le dossier public ---\n";
    $exposes = 0;
    foreach (['diag.php', 'trouver.php', 'setup.php', 'ou-est-laravel.php', 'reparer.php', 'deployer.php'] as $f) {
        if (@is_file($public.'/'.$f)) {
            echo '  '.$f."\n";
            $exposes++;
        }
    }
    if ($exposes === 0) {
        echo "  aucun\n";
    }

    exit("\n=== FIN ===\n");
}

/* --------------------------- nettoyer ----------------------------- */
if ($action === 'nettoyer') {
    foreach (['diag.php', 'trouver.php', 'setup.php', 'ou-est-laravel.php'] as $f) {
        $c = $public.'/'.$f;
        if (! @is_file($c)) {
            echo '  absent    : '.$f."\n";
            continue;
        }
        echo (@unlink($c) ? '  SUPPRIME  : ' : '  ECHEC     : ').$f."\n";
    }
    exit("\n=== FIN ===\n");
}

/* --------------------------- supprimer ---------------------------- */
if ($action === 'supprimer') {
    exit(@unlink(__FILE__)
        ? "Fichier supprime.\n"
        : "Suppression impossible, retirez-le par FTP.\n");
}

/* --------------------------- deployer ----------------------------- */
if ($action === 'deployer') {
    $essai = ! empty($_GET['essai']);
    echo $essai
        ? "MODE ESSAI : rien ne sera ecrit.\n\n"
        : "Installation reelle.\n\n";

    if (! class_exists('ZipArchive')) {
        exit("ZipArchive est absent de ce PHP : decompression impossible.\n");
    }

    $travail = $racine.'/storage/app/deploiement-tmp';
    if (@is_dir($travail)) {
        effacerDossier($travail);
    }
    if (! @mkdir($travail, 0775, true)) {
        exit("Impossible de creer le dossier de travail : $travail\n");
    }

    try {
        /* 1. Telechargement */
        $url = 'https://codeload.github.com/'.DEPOT.'/zip/refs/heads/'.$ref;
        $archive = $travail.'/depot.zip';
        echo "--- 1. Telechargement ---\n  $url\n";
        $erreur = telecharger($url, $archive);
        if ($erreur !== null) {
            exit("  ECHEC : $erreur\n");
        }
        echo '  recu : '.number_format((int) @filesize($archive), 0, ',', ' ')." octets\n\n";

        /* 2. Decompression */
        echo "--- 2. Decompression ---\n";
        $zip = new ZipArchive();
        if ($zip->open($archive) !== true) {
            exit("  ECHEC : archive illisible\n");
        }
        $nombre = $zip->numFiles;
        if (! $zip->extractTo($travail)) {
            $zip->close();
            exit("  ECHEC : extraction impossible (espace disque ?)\n");
        }
        $zip->close();
        echo "  $nombre entrees extraites\n";

        /* GitHub enveloppe tout dans un dossier unique. */
        $source = null;
        foreach ((@scandir($travail) ?: []) as $e) {
            if ($e !== '.' && $e !== '..' && @is_dir($travail.'/'.$e)) {
                $source = $travail.'/'.$e;
                break;
            }
        }
        if ($source === null || ! @is_file($source.'/artisan')) {
            exit("  ECHEC : l'archive ne contient pas l'application attendue\n");
        }
        echo '  racine de l\'archive : '.basename($source)."\n\n";

        /* 3. Recopie */
        $compte = ['ajoutes' => 0, 'remplaces' => 0, 'inchanges' => 0, 'echecs' => 0];
        $journal = [];

        echo "--- 3. Application ---\n";
        foreach ($versApplication as $chemin) {
            if (! @file_exists($source.'/'.$chemin)) {
                continue;
            }
            recopier($source.'/'.$chemin, $racine.'/'.$chemin, [], $essai, $compte, $journal, $chemin);
        }

        echo "--- 4. Dossier public ---\n";
        recopier($source.'/public', $public, $exclusPublic, $essai, $compte, $journal, '');

        /* Le point d'entree du serveur, qui n'est pas celui du depot. */
        if (@is_file($source.'/deploy/index.php')) {
            recopier($source.'/deploy/index.php', $public.'/index.php', [], $essai, $compte, $journal, 'index.php (depuis deploy/)');
        } else {
            echo "  ATTENTION : deploy/index.php absent de l'archive, index.php laisse tel quel\n";
        }

        echo "\n";
        foreach ($journal as $ligne) {
            echo $ligne."\n";
        }
        if (! $journal) {
            echo "  (rien a changer)\n";
        }

        echo "\n  ajoutes    : {$compte['ajoutes']}\n";
        echo "  remplaces  : {$compte['remplaces']}\n";
        echo "  inchanges  : {$compte['inchanges']}\n";
        echo "  echecs     : {$compte['echecs']}\n";

        if ($essai) {
            exit("\nMODE ESSAI : rien n'a ete ecrit.\n\n=== FIN ===\n");
        }

        /* 4. Vider les caches : les vues compilees datent de l'ancienne version. */
        echo "\n--- 5. Caches ---\n";
        foreach (['config.php', 'routes-v7.php', 'routes.php', 'events.php'] as $nom) {
            $f = $racine.'/bootstrap/cache/'.$nom;
            if (@is_file($f)) {
                echo (@unlink($f) ? '  supprime : ' : '  ECHEC    : ').$nom."\n";
            }
        }
        $vues = 0;
        foreach ((@glob($racine.'/storage/framework/views/*.php') ?: []) as $f) {
            if (@unlink($f)) {
                $vues++;
            }
        }
        echo "  vues compilees supprimees : $vues\n";

        /* 5. Le lien public vers storage. */
        echo "\n--- 6. Lien /storage ---\n";
        $sourceStorage = $racine.'/storage/app/public';
        $lienStorage = $public.'/storage';
        if (! @is_dir($sourceStorage)) {
            @mkdir($sourceStorage, 0775, true);
        }
        if (@is_link($lienStorage) && @is_dir($lienStorage)) {
            echo "  deja en place\n";
        } elseif (@is_dir($lienStorage) && ! @is_link($lienStorage)) {
            echo "  laisse tel quel : c'est un vrai dossier, pas un lien\n";
        } else {
            if (@is_link($lienStorage)) {
                @unlink($lienStorage);
                echo "  lien brise retire\n";
            }
            echo @symlink($sourceStorage, $lienStorage)
                ? "  LIEN CREE vers $sourceStorage\n"
                : "  ECHEC : symlink() refuse. Les photos du back-office resteront invisibles.\n";
        }

        /* 6. Marqueur de version */
        $sha = '?';
        $reponse = lireUrl('https://api.github.com/repos/'.DEPOT.'/commits/'.rawurlencode($ref));
        if ($reponse !== null) {
            $json = json_decode($reponse, true);
            $sha = isset($json['sha']) ? substr($json['sha'], 0, 7) : '?';
        }
        @file_put_contents($marqueur, sprintf(
            "%s — ref %s, commit %s — +%d ~%d =%d\n",
            date('Y-m-d H:i:s'), $ref, $sha,
            $compte['ajoutes'], $compte['remplaces'], $compte['inchanges']
        ));
    } finally {
        if (@is_dir($travail)) {
            effacerDossier($travail);
        }
    }

    exit("\n=== FIN ===\n");
}

echo "Action inconnue. Valeurs possibles :\n";
echo "  etat, deployer (&essai=1), nettoyer, supprimer\n";
