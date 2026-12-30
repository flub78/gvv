<?php
/**
 * Compare la facturation configurable avec un module historique sur tous les
 * vols du club, avion ou planeur. Rien n'est facturé ni modifié.
 *
 * Usage :
 *   php bin/gvv_facturation_comparer.php [options]
 *   GVV_TENANT=<club> php bin/gvv_facturation_comparer.php [options]
 *                                            (hébergement commun)
 * Options :
 *   --module=<nom>         generique (vols avion, par défaut), accabs, ulm,
 *                          cpta ou dac (vols planeur)
 *   --config=<id>          configuration à vérifier (défaut : l'équivalent
 *                          du module comparé, sans l'enregistrer)
 *   --enregistrer-brouillon  enregistre en brouillon la configuration
 *                          équivalente (incompatible avec --config)
 *   --max=<n>              nombre d'écarts détaillés (défaut : 20)
 *
 * Un vol que les deux méthodes refusent (tarif absent à sa date) est comparé
 * une seconde fois avec les tarifs du jour, et compté à part.
 *
 * Code de retour : 0 si tous les vols ont pu être comparés sans écart, 1
 * sinon, 2 si la comparaison n'a pas pu être faite.
 */
if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

$options = getopt('', array('module:', 'config:', 'enregistrer-brouillon', 'max:',
    'help'));
if (isset($options['help'])) {
    preg_match('#/\*\*(.*?)\*/#s', file_get_contents(__FILE__), $m);
    echo preg_replace('/^ \* ?/m', '', trim($m[1])) . "\n";
    exit(0);
}
foreach (array('config', 'max') as $nom) {
    if (isset($options[$nom]) && (!is_string($options[$nom])
        || !ctype_digit($options[$nom]))) {
        fwrite(STDERR, "--$nom doit être un entier.\n");
        exit(2);
    }
}
$enregistrer = isset($options['enregistrer-brouillon']);
if ($enregistrer && isset($options['config'])) {
    fwrite(STDERR, "--config et --enregistrer-brouillon s'excluent.\n");
    exit(2);
}
$GLOBALS['gvv_facturation'] = array(
    'max' => isset($options['max']) ? (int) $options['max'] : 20,
    'brouillon' => $enregistrer,
);
if (isset($options['module'])) {
    $GLOBALS['gvv_facturation']['module'] = (string) (is_string(
        $options['module']) ? $options['module'] : '');
}
if (isset($options['config'])) {
    $GLOBALS['gvv_facturation']['config'] = (int) $options['config'];
}

// Chaque vol simulé écrirait plusieurs kilo-octets de traces, et des
// facturations qui n'ont pas eu lieu : seules les erreurs sont gardées
function gvv_log($niveau, $message, $php_error = FALSE) {
    if ($niveau === 'error') {
        log_message($niveau, 'GVV: ' . $message, $php_error);
    }
}

// CodeIgniter route la ligne de commande d'après argv
chdir(dirname(__DIR__));
$_SERVER['argv'] = $argv = array('index.php', 'facturation_cli', 'comparer');
$_SERVER['argc'] = $argc = 3;
require dirname(__DIR__) . '/index.php';
