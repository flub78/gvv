<?php
/**
 * Régénère l'index des adresses de l'hébergement commun
 * (<data_root>/plateforme/adresses.php) à partir des déclarations des clubs
 * (<data_root>/clubs/<club>/club_plateforme.php). Conception multi-clubs §3, §4.
 *
 * Usage :
 *   php bin/gvv_index_adresses.php [--root=<racine>] [--dry-run]
 *
 *   --root     racine des données ; par défaut celle de application/config/paths.php
 *   --dry-run  affiche l'index sans l'écrire
 *
 * À relancer après une déclaration de club écrite ou retirée à la main ; les
 * commandes php index.php plateforme club … le font d'elles-mêmes. Rien n'est
 * écrit si une déclaration est invalide ou si une adresse
 * est revendiquée par deux clubs : l'index précédent reste en place.
 *
 * Codes de retour : 0 index écrit (ou affiché), 1 refus (rien n'a été écrit).
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

require_once dirname(__DIR__) . '/application/libraries/Registre_clubs.php';

$options = getopt('', array('root:', 'dry-run', 'help'));
if (isset($options['help'])) {
    fwrite(STDERR, "Usage : php bin/gvv_index_adresses.php [--root=<racine>] [--dry-run]\n");
    exit(1);
}
if (!empty($options['root'])) {
    $racine = $options['root'];
} else {
    $paths = Gvv_storage::lire_paths();
    if ($paths === null) {
        fwrite(STDERR, "Pas de application/config/paths.php : précisez --root=<racine des données>.\n");
        exit(1);
    }
    if (isset($paths['club'])) {
        fwrite(STDERR, "Cette installation ne sert que le club {$paths['club']} (paths.php) : "
            . "pas d'index des adresses. Précisez --root=<racine> pour une autre plateforme.\n");
        exit(1);
    }
    $racine = $paths['data_root'];
}
if (!is_dir(rtrim($racine, '/') . '/clubs')) {
    fwrite(STDERR, "$racine/clubs n'existe pas : aucun club déclaré.\n");
    exit(1);
}

$r = Plateforme_clubs::construire_index($racine);
if (!$r['erreurs'] && !$r['index']) {
    $r['erreurs'][] = "aucun club déclaré dans $racine/clubs/<club>/club_plateforme.php";
}
foreach ($r['erreurs'] as $erreur) {
    fwrite(STDERR, "Erreur : $erreur\n");
}
if ($r['erreurs']) {
    fwrite(STDERR, "Index non modifié.\n");
    exit(1);
}
foreach ($r['index'] as $adresse => $club) {
    echo "$adresse -> $club\n";
}
if (isset($options['dry-run'])) {
    echo "Simulation : index non écrit.\n";
    exit(0);
}
try {
    // Sous le verrou du registre : l'index est recalculé au moment d'écrire
    $r['index'] = (new Registre_clubs($racine))->regenerer_index();
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
    exit(1);
}
echo count($r['index']) . ' adresse(s) écrite(s) dans ' . Plateforme_clubs::fichier_index($racine) . "\n";
exit(0);
