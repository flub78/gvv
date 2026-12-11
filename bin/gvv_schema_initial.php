<?php
/**
 * Construit le schéma initial d'une installation neuve (install/gvv_init.sql)
 * à partir du schéma en vigueur et des migrations
 * (doc/plans/schema_initial_plan.md).
 *
 * À lancer après l'ajout d'une migration, puis committer gvv_init.sql avec
 * elle. Préparer d'abord la base de travail : bin/preparer_base_schema.sh.
 *
 * Usage :
 *   php bin/gvv_schema_initial.php
 *   GVV_TENANT=<club> php bin/gvv_schema_initial.php    (hébergement commun)
 *
 * Options (les valeurs par défaut conviennent à l'usage courant) :
 *   --source=<fichier>       schéma en vigueur (défaut : install/gvv_init.sql)
 *   --destination=<fichier>  fichier produit (défaut : la source)
 *   --parametres=<fichier>   base de travail (défaut : application/config/schema_db.php)
 *   --migrations=<répertoire> migrations (défaut : application/migrations)
 *   --niveau=<n>             niveau visé (défaut : migration_version)
 *
 * Code de retour 0 en cas de succès ; sinon 1, et la destination n'est pas
 * modifiée.
 */
if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

$options = getopt('', array('source:', 'destination:', 'parametres:', 'migrations:', 'niveau:', 'help'));
if (isset($options['help'])) {
    $doc = file_get_contents(__FILE__);
    preg_match('#/\*\*(.*?)\*/#s', $doc, $m);
    echo preg_replace('/^ \* ?/m', '', trim($m[1])) . "\n";
    exit(0);
}
$GLOBALS['gvv_schema_initial'] = array();
foreach (array('source', 'destination', 'parametres', 'migrations', 'niveau') as $cle) {
    if (isset($options[$cle]) && is_string($options[$cle]) && $options[$cle] !== '') {
        $valeur = $options[$cle];
        if ($cle !== 'niveau' && $valeur[0] !== '/') {
            $valeur = getcwd() . '/' . $valeur;
        }
        $GLOBALS['gvv_schema_initial'][$cle] = $valeur;
    }
}
if (isset($GLOBALS['gvv_schema_initial']['niveau']) && !ctype_digit($GLOBALS['gvv_schema_initial']['niveau'])) {
    fwrite(STDERR, "--niveau doit être un entier.\n");
    exit(2);
}

// CodeIgniter route la ligne de commande d'après argv
chdir(dirname(__DIR__));
$_SERVER['argv'] = $argv = array('index.php', 'schema_initial', 'generer');
$_SERVER['argc'] = $argc = 3;
require dirname(__DIR__) . '/index.php';
