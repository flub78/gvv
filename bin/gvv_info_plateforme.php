<?php
/**
 * État des données et de la plateforme multi-clubs, pour « gvvctl info ».
 * Présente l'état lu par Etat_plateforme : n'écrit rien, ne se connecte à
 * aucune base, n'affiche aucun secret.
 *
 * Usage : php bin/gvv_info_plateforme.php
 *
 * Codes de retour : 0 rien à signaler, 1 au moins un problème signalé.
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

// Les fichiers de configuration communs sont lus comme sous CodeIgniter
define('BASEPATH', dirname(__DIR__) . '/system/');
require_once dirname(__DIR__) . '/application/libraries/Etat_plateforme.php';

function ligne($libelle, $valeur) {
    echo '  ' . mb_str_pad($libelle, 28) . " $valeur\n";
}

function signaler($libelle, $valeur) {
    ligne($libelle, "$valeur  [!]");
}

echo "Données\n";
try {
    $etat = Etat_plateforme::lire(Gvv_storage::lire_paths(), dirname(__DIR__) . '/application/config');
} catch (RuntimeException $e) {
    signaler('Mode', 'paths.php invalide : ' . $e->getMessage());
    exit(1);
}
if ($etat['mode'] === 'historique') {
    ligne('Mode', 'historique : pas de application/config/paths.php, fichiers dans le code');
    echo "\nPlateforme\n";
    ligne('Hébergement commun', 'non configuré (voir doc/devops/hebergement_multi_clubs.md)');
    exit(0);
}
ligne('Mode', $etat['mode'] === 'instance' ? "instance du club {$etat['club_instance']}" : 'hébergement commun');
if ($etat['racine_existe']) {
    ligne('Racine des données', "{$etat['racine']}  ({$etat['racine_droits']})");
} else {
    signaler('Racine des données', "{$etat['racine']} absente");
}
echo "\nPlateforme\n";
if ($etat['mode'] === 'instance') {
    ligne('Hébergement commun', 'non : cette installation ne sert que ce club');
    exit(Etat_plateforme::probleme($etat) ? 1 : 0);
}

$p = $etat['plateforme'];
if ($p['etat'] === 'absent') {
    signaler('Déclaration', "{$p['fichier']} absent : pas de console ni de commande de plateforme"
        . " (modèle : application/config/plateforme.example.php)");
} elseif ($p['etat'] === 'invalide') {
    signaler('Déclaration', 'invalide : ' . $p['erreur']);
} else {
    ligne('Déclaration', $p['fichier']);
    ligne('Adresse de la console', $p['adresse_console']);
    if ($p['mot_de_passe_defini']) {
        ligne('Mot de passe de la console', 'défini');
    } else {
        signaler('Mot de passe de la console', 'non défini : gvvctl mot-de-passe');
    }
}

$c = $etat['clubs'];
$resume = "{$c['actifs']} actif(s), {$c['desactives']} désactivé(s), " . count($c['invalides']) . ' invalide(s)';
if ($c['invalides']) {
    signaler('Clubs', $resume . ' : ' . implode(', ', $c['invalides']) . ' (gvvctl clubs)');
} elseif ($c['total'] === 0) {
    signaler('Clubs', 'aucun club déclaré : gvvctl club <id> ajouter');
} else {
    ligne('Clubs', $resume);
}

$i = $etat['index'];
switch ($i['etat']) {
    case 'erreurs':
        signaler('Index des adresses', $i['adresses'] . ' adresse(s) ; déclarations en erreur : gvvctl index --dry-run');
        break;
    case 'en_retard':
        signaler('Index des adresses', 'en retard sur les déclarations : gvvctl index');
        break;
    case 'illisible':
        signaler('Index des adresses', $i['erreur'] . ' : gvvctl index');
        break;
    default:
        ligne('Index des adresses', 'à jour, ' . $i['adresses'] . ' adresse(s)');
}

if ($etat['config_commune']) {
    signaler('Fichiers communs', 'réglages propres à un club : '
        . Config_commune::resume($etat['config_commune'])
        . ' ; à ranger dans clubs/<club>/config/ (doc/devops/hebergement_multi_clubs.md)');
} else {
    ligne('Fichiers communs', 'aucun réglage propre à un club');
}

ligne('Journal', $etat['journal']);

exit(Etat_plateforme::probleme($etat) ? 1 : 0);
