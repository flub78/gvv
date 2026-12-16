<?php
/**
 * Range dans le répertoire d'un club les réglages qui lui sont propres restés
 * dans les fichiers de configuration communs, pour « gvvctl fichiers-communs »
 * (Config_commune::ranger, guide d'exploitation multi-clubs §2 bis).
 *
 * Usage : php bin/gvv_fichiers_communs.php <club> [--dry-run] [--root=<racine>]
 *
 * Utilisable avant la bascule d'une instance en hébergement commun comme
 * après : le club doit avoir son répertoire dans la racine des données.
 * N'affiche que des noms de fichiers et de réglages, jamais de valeur.
 *
 * Codes de retour : 0 réussite ou rien à ranger, 1 erreur.
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

// Les fichiers de configuration communs sont lus comme sous CodeIgniter
define('BASEPATH', dirname(__DIR__) . '/system/');
require_once dirname(__DIR__) . '/application/libraries/Plateforme_clubs.php';
require_once dirname(__DIR__) . '/application/libraries/Config_commune.php';

$usage = "Usage : php bin/gvv_fichiers_communs.php <club> [--dry-run] [--root=<racine>]\n";
$club = null;
$simulation = false;
$racine = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $simulation = true;
    } elseif (strpos($arg, '--root=') === 0) {
        $racine = substr($arg, 7);
    } elseif ($club === null && $arg !== '' && $arg[0] !== '-') {
        $club = $arg;
    } else {
        fwrite(STDERR, $usage);
        exit(1);
    }
}
if ($club === null || !Plateforme_clubs::identifiant_valide($club)) {
    fwrite(STDERR, "Identifiant de club absent ou invalide.\n" . $usage);
    exit(1);
}
if ($racine === null) {
    try {
        $paths = Gvv_storage::lire_paths();
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'paths.php invalide : ' . $e->getMessage() . "\n");
        exit(1);
    }
    if ($paths === null) {
        fwrite(STDERR, "Pas de application/config/paths.php : précisez --root=<racine des données>.\n");
        exit(1);
    }
    $racine = $paths['data_root'];
}
$repertoire_club = rtrim($racine, '/') . "/clubs/$club";
if (!is_dir($repertoire_club)) {
    fwrite(STDERR, "$repertoire_club n'existe pas : club inconnu dans cette racine.\n");
    exit(1);
}
$commun = dirname(__DIR__) . '/application/config';

try {
    $rapport = Config_commune::ranger($commun, "$repertoire_club/config", !$simulation);
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
    exit(1);
}
if (!$rapport) {
    echo "Aucun réglage propre à un club dans $commun : rien à ranger.\n";
    exit(0);
}
$liste = function (array $cles) {
    return $cles ? implode(', ', $cles) : '-';
};
foreach ($rapport as $fichier => $r) {
    if ($r['cle']) {
        echo "$fichier : fichier de clé commun, mis de côté\n";
        continue;
    }
    echo "$fichier\n"
        . "  recopiés dans le club : " . $liste($r['vers_club']) . "\n"
        . "  déjà dans le club     : " . $liste($r['deja_au_club']) . "\n"
        . "  choix communs gardés  : " . $liste($r['communs']) . "\n";
}
if ($simulation) {
    echo "Simulation : rien n'est écrit.\n";
} else {
    echo "Rangé dans $repertoire_club/config ; fichiers communs d'origine copiés en *"
        . Config_commune::SUFFIXE_COPIE . " dans $commun.\n"
        . "Vérifiez le site du club, puis supprimez ces copies : elles contiennent ses secrets.\n";
}
exit(0);
