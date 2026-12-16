<?php
/**
 * Range dans le répertoire d'un club les réglages qui lui sont propres restés
 * dans les fichiers de configuration communs, pour « gvvctl fichiers-communs »
 * (Config_commune::ranger, guide d'exploitation multi-clubs §2 bis).
 *
 * Usage : php bin/gvv_fichiers_communs.php <club> [--dry-run] [--root=<racine>]
 *
 * Utilisable avant la bascule d'une instance en hébergement commun comme
 * après : le club doit avoir son répertoire dans la racine des données ;
 * une instance n'accepte que son propre club. Affiche les clubs déclarés qui
 * héritent aujourd'hui de ces réglages et les perdraient, puis demande de
 * ressaisir l'identifiant du club avant d'écrire. Les copies des fichiers
 * communs vont dans <racine>/plateforme/copies/, hors de la racine web.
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
$instance = null;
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
    $instance = isset($paths['club']) ? $paths['club'] : null;
}
// Une instance ne sert qu'un club : lui seul utilise les fichiers communs
if ($instance !== null && $club !== $instance) {
    fwrite(STDERR, "Cette installation ne sert que le club $instance (paths.php) : "
        . "ses réglages ne peuvent être rangés que dans $instance.\n");
    exit(1);
}
$racine = rtrim($racine, '/');
$repertoire_club = "$racine/clubs/$club";
if (!is_dir($repertoire_club)) {
    fwrite(STDERR, "$repertoire_club n'existe pas : club inconnu dans cette racine.\n");
    exit(1);
}
$commun = dirname(__DIR__) . '/application/config';
$copies = "$racine/plateforme/copies";

$ranger = function ($ecrire) use ($commun, $repertoire_club, $copies) {
    try {
        return Config_commune::ranger($commun, "$repertoire_club/config", $copies, $ecrire);
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
        if ($ecrire) {
            fwrite(STDERR, "Relancer la commande termine un rangement interrompu : "
                . "ce qui est déjà dans le club n'est pas recopié.\n");
        }
        exit(1);
    }
};
$liste = function (array $cles) {
    return $cles ? implode(', ', $cles) : '-';
};

$rapport = $ranger(false);
if (!$rapport) {
    echo "Aucun réglage propre à un club dans $commun : rien à ranger.\n";
    exit(0);
}
foreach ($rapport as $fichier => $r) {
    if ($r['cle']) {
        echo "$fichier : fichier de clé commun, mis de côté\n";
        continue;
    }
    echo "$fichier\n"
        . "  recopiés dans $club : " . $liste($r['vers_club']) . "\n"
        . "  déjà dans $club     : " . $liste($r['deja_au_club']) . "\n";
}
$heritiers = Config_commune::heritiers($racine, $club, $rapport);
if ($heritiers) {
    echo "\nATTENTION : ces clubs n'ont pas leur propre valeur de ces réglages ; ils les perdront :\n";
    foreach ($heritiers as $autre => $pertes) {
        echo "  $autre : $pertes\n";
    }
    echo "Vérifiez que $club est bien le club qui possède ces réglages.\n";
}
if ($simulation) {
    echo "\nSimulation : rien n'est écrit.\n";
    exit(0);
}

echo "\nPour confirmer, ressaisissez l'identifiant du club qui reçoit ces réglages : ";
$saisie = fgets(STDIN);
if ($saisie === false || trim($saisie) !== $club) {
    fwrite(STDERR, "\nConfirmation différente de $club : rien n'est écrit.\n");
    exit(1);
}
$ranger(true);
echo "Rangé dans $repertoire_club/config. Fichiers communs d'origine copiés dans $copies.\n"
    . "Vérifiez le site du club, puis supprimez ces copies : elles contiennent ses secrets.\n";
exit(0);
