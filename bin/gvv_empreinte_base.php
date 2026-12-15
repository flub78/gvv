<?php
/**
 * Empreinte de la base du club : une ligne par table, avec son nombre de
 * lignes et une somme de contrôle de son contenu.
 *
 * Sert à vérifier qu'un test laisse la base comme il l'a trouvée : prendre
 * l'empreinte avant, lancer le test, la reprendre après et comparer. Une
 * ligne ajoutée, supprimée ou modifiée change l'empreinte de sa table.
 *
 * Usage :
 *   php bin/gvv_empreinte_base.php > avant.txt
 *   GVV_TENANT=<club> php bin/gvv_empreinte_base.php > avant.txt
 *                                         (hébergement commun)
 *   ... test ...
 *   php bin/gvv_empreinte_base.php | diff avant.txt -
 *
 * Les tables qui changent à chaque connexion (sessions, tentatives de
 * connexion, journaux d'accès) sont ignorées.
 *
 * Code de retour 0 en cas de succès, 1 sinon.
 */
if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}
define('BASEPATH', __DIR__ . '/../system/');
define('APPPATH', __DIR__ . '/../application/');

/** Tables modifiées par toute connexion ou navigation, sans être des données */
$ignorees = array(
    'ci_sessions', 'sessions', 'login_attempts', 'user_autologin',
    'authorization_audit_log', 'users', 'user_profile', 'motd_user_prefs',
    'acceptance_records', 'attempts',
);

require_once APPPATH . 'libraries/Resolveur_club.php';
require_once APPPATH . 'libraries/Contexte_club.php';
$db = array();
include APPPATH . 'config/database.php';
$config = $db['default'];
try {
    $contexte = Contexte_club::actuel();
    if ($contexte->est_heberge()) {
        $config = array_merge($config, $contexte->base());
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $c = new mysqli($config['hostname'], $config['username'],
        $config['password'], $config['database']);
    $tables = $c->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')
        ->fetch_all();
    foreach ($tables as $t) {
        $table = $t[0];
        if (in_array($table, $ignorees, true)) {
            continue;
        }
        $n = $c->query("SELECT COUNT(*) FROM `$table`")->fetch_row()[0];
        $somme = $c->query("CHECKSUM TABLE `$table`")->fetch_row()[1];
        echo "$table $n $somme\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
