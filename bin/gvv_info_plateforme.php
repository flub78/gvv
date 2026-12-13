<?php
/**
 * État des données et de la plateforme multi-clubs, pour « gvvctl info ».
 * Lit paths.php, plateforme.php, les déclarations des clubs et l'index des
 * adresses ; n'écrit rien, ne se connecte à aucune base, n'affiche aucun
 * secret.
 *
 * Usage : php bin/gvv_info_plateforme.php
 *
 * Codes de retour : 0 rien à signaler, 1 au moins un problème signalé.
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

require_once dirname(__DIR__) . '/application/libraries/Registre_clubs.php';

$probleme = false;

function ligne($libelle, $valeur) {
    echo '  ' . mb_str_pad($libelle, 28) . " $valeur\n";
}

function signaler($libelle, $valeur) {
    global $probleme;
    $probleme = true;
    ligne($libelle, "$valeur  [!]");
}

function droits($chemin) {
    $groupe = function_exists('posix_getgrgid') ? posix_getgrgid(filegroup($chemin)) : false;
    return sprintf('groupe %s, %o', $groupe ? $groupe['name'] : filegroup($chemin), fileperms($chemin) & 07777);
}

echo "Données\n";
try {
    $paths = Gvv_storage::lire_paths();
} catch (RuntimeException $e) {
    signaler('Mode', 'paths.php invalide : ' . $e->getMessage());
    exit(1);
}
if ($paths === null) {
    ligne('Mode', 'historique : pas de application/config/paths.php, fichiers dans le code');
    echo "\nPlateforme\n";
    ligne('Hébergement commun', 'non configuré (voir doc/devops/hebergement_multi_clubs.md)');
    exit(0);
}
$racine = rtrim($paths['data_root'], '/');
if (isset($paths['club'])) {
    ligne('Mode', "instance du club {$paths['club']}");
} else {
    ligne('Mode', 'hébergement commun');
}
if (is_dir($racine)) {
    ligne('Racine des données', "$racine  (" . droits($racine) . ')');
} else {
    signaler('Racine des données', "$racine absente");
}
if (isset($paths['club'])) {
    echo "\nPlateforme\n";
    ligne('Hébergement commun', 'non : cette installation ne sert que ce club');
    exit($probleme ? 1 : 0);
}

echo "\nPlateforme\n";
$fichier = Plateforme_clubs::fichier_plateforme($racine);
try {
    $plateforme = Plateforme_clubs::lire_plateforme($racine);
    if ($plateforme === null) {
        signaler('Déclaration', "$fichier absent : pas de console ni de commande de plateforme"
            . " (modèle : application/config/plateforme.example.php)");
    } else {
        ligne('Déclaration', $fichier);
        ligne('Adresse de la console', $plateforme['adresse_console']);
        if ($plateforme['mot_de_passe'] === '') {
            signaler('Mot de passe de la console', 'non défini : gvvctl mot-de-passe');
        } else {
            ligne('Mot de passe de la console', 'défini');
        }
    }
} catch (RuntimeException $e) {
    signaler('Déclaration', 'invalide : ' . $e->getMessage());
}

$clubs = is_dir("$racine/clubs") ? (new Registre_clubs($racine))->clubs() : array();
$actifs = $desactives = 0;
$invalides = array();
foreach ($clubs as $c) {
    if ($c['erreur'] !== null) {
        $invalides[] = $c['club'];
    } elseif ($c['statut'] === 'actif') {
        $actifs++;
    } else {
        $desactives++;
    }
}
$resume = "$actifs actif(s), $desactives désactivé(s), " . count($invalides) . ' invalide(s)';
if ($invalides) {
    signaler('Clubs', $resume . ' : ' . implode(', ', $invalides) . ' (gvvctl clubs)');
} elseif (!$clubs) {
    signaler('Clubs', 'aucun club déclaré : gvvctl club <id> ajouter');
} else {
    ligne('Clubs', $resume);
}

$attendu = Plateforme_clubs::construire_index($racine);
try {
    $index = Plateforme_clubs::lire_index($racine);
    if ($attendu['erreurs']) {
        signaler('Index des adresses', count($index) . ' adresse(s) ; déclarations en erreur : gvvctl index --dry-run');
    } elseif ($index != $attendu['index']) {
        signaler('Index des adresses', 'en retard sur les déclarations : gvvctl index');
    } else {
        ligne('Index des adresses', 'à jour, ' . count($index) . ' adresse(s)');
    }
} catch (RuntimeException $e) {
    signaler('Index des adresses', $e->getMessage() . ' : gvvctl index');
}

ligne('Journal', "$racine/plateforme/logs/console.log");

exit($probleme ? 1 : 0);
