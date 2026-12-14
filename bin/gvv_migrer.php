<?php
/**
 * Migre la base d'un club en ligne de commande, sans passer par la page de
 * migration : base très ancienne dont la migration dépasse la durée d'une
 * requête web, serveur sans navigateur.
 *
 * Usage :
 *   php bin/gvv_migrer.php [--niveau=<n>]
 *   GVV_TENANT=<club> php bin/gvv_migrer.php [--niveau=<n>]
 *                                            (hébergement commun)
 * Options :
 *   --niveau=<n>   niveau visé (défaut : migration_version du programme)
 *
 * La migration n'est pas lancée si des adresses email sont partagées par
 * plusieurs fiches et qu'elle passe par la migration qui les rend uniques :
 * la liste est affichée, le choix se fait sur la page de migration du club.
 *
 * Code de retour 0 en cas de succès, 1 sinon.
 */
if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

$options = getopt('', array('niveau:', 'help'));
if (isset($options['help'])) {
    $doc = file_get_contents(__FILE__);
    preg_match('#/\*\*(.*?)\*/#s', $doc, $m);
    echo preg_replace('/^ \* ?/m', '', trim($m[1])) . "\n";
    exit(0);
}
$GLOBALS['gvv_migrer'] = array();
if (isset($options['niveau'])) {
    if (!is_string($options['niveau']) || !ctype_digit($options['niveau'])) {
        fwrite(STDERR, "--niveau doit être un entier.\n");
        exit(2);
    }
    $GLOBALS['gvv_migrer']['niveau'] = $options['niveau'];
}

// CodeIgniter route la ligne de commande d'après argv
chdir(dirname(__DIR__));
$_SERVER['argv'] = $argv = array('index.php', 'migration_cli', 'migrer');
$_SERVER['argc'] = $argc = 3;
require dirname(__DIR__) . '/index.php';
