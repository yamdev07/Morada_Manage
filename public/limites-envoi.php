<?php
/**
 * Morada Lodge — limites d'envoi de fichiers du serveur.
 *
 * Repond a une seule question : quelle taille de photo le serveur
 * accepte-t-il ? Aucune ecriture, aucune base, aucun code arbitraire.
 * Outil temporaire, a supprimer (?action=supprimer).
 */
header('Content-Type: text/plain; charset=utf-8');

function racine(): ?string
{
    foreach ([dirname(__DIR__), dirname(__DIR__).'/private/laravel', dirname(__DIR__, 2).'/private/laravel'] as $c) {
        if (@is_file($c.'/artisan')) {
            return $c;
        }
    }
    foreach (explode(PATH_SEPARATOR, (string) @ini_get('open_basedir')) as $z) {
        $z = rtrim(trim($z), '/');
        if ($z !== '' && @is_file($z.'/private/laravel/artisan')) {
            return $z.'/private/laravel';
        }
    }

    return null;
}

$racine = racine();
$cle = '';
if ($racine) {
    foreach ((@file($racine.'/.env') ?: []) as $l) {
        if (preg_match('/^\s*REPARER_KEY\s*=\s*(.*)$/', $l, $m)) {
            $cle = trim($m[1], " \t\"'\r\n");
        }
    }
}
if ($cle === '' || ! hash_equals($cle, (string) ($_GET['cle'] ?? ''))) {
    http_response_code(403);
    exit("Cle invalide.\n");
}

if (($_GET['action'] ?? '') === 'supprimer') {
    @unlink(__FILE__);
    exit(@is_file(__FILE__) ? "Echec.\n" : "Fichier supprime.\n");
}

function enOctets(string $v): int
{
    $v = trim($v);
    $n = (int) $v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 * 1024 * 1024,
        'm' => $n * 1024 * 1024,
        'k' => $n * 1024,
        default => $n,
    };
}

echo "=== LIMITES D'ENVOI ===\n\n";

$reglages = [
    'upload_max_filesize' => 'taille maximale d\'un fichier',
    'post_max_size' => 'taille maximale du formulaire entier',
    'memory_limit' => 'memoire pour redimensionner la photo',
    'max_file_uploads' => 'nombre de fichiers par envoi',
    'max_execution_time' => 'duree maximale (secondes)',
];

foreach ($reglages as $cleIni => $libelle) {
    printf("  %-22s %-10s  %s\n", $cleIni, (string) ini_get($cleIni), $libelle);
}

$plafond = min(enOctets((string) ini_get('upload_max_filesize')), enOctets((string) ini_get('post_max_size')));

echo "\n  --> Photo la plus lourde acceptee : ".round($plafond / 1048576, 1)." Mo\n";

echo "\n  GD disponible          : ".(extension_loaded('gd') ? 'oui' : 'NON')."\n";
echo "  Imagick disponible     : ".(extension_loaded('imagick') ? 'oui' : 'non')."\n";

echo "\n=== FIN ===\n";
