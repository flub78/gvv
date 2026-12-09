<?php
/**
 * Déplace les fichiers du club hors de la racine web, ou annule ce déplacement
 * (opération serveur 001 « stockage_hors_racine_web », conception multi-clubs
 * détaillée §1.6 phase 4).
 *
 * Usage :
 *   php bin/gvv_storage_move.php --root=/var/lib/gvv --club=<id>
 *       [--web-root=<racine servie>]... [--url=<adresse de l'instance>]
 *       [--dry-run] [--rollback]
 *
 *   --root      racine des données, créée au préalable avec le groupe du
 *               serveur web (sudo install -d -o $USER -g www-data -m 2770 /var/lib/gvv)
 *   --club      identifiant du club (minuscules, chiffres, tirets)
 *   --web-root  racine servie par le serveur web quand elle n'est pas le
 *               répertoire du code (montage lié, lien symbolique) ; répétable
 *   --url       adresse de l'instance pour le contrôle en ligne final
 *               (par exemple https://gvv.monclub.fr/) ; sans elle, à faire à la main
 *   --dry-run   décrit ce qui serait fait, sans rien modifier
 *   --rollback  remet les fichiers à leur emplacement historique et supprime paths.php
 *
 * À lancer par un utilisateur du groupe du serveur web, qui peut lire les
 * fichiers du club et écrire dans la racine des données. L'opération est
 * idempotente : une seconde exécution ne fait rien, une exécution
 * interrompue se reprend en relançant la même commande.
 *
 * Codes de retour : 0 fait ou rien à faire, 1 refus (rien n'a été fait),
 * 2 arrêt avant la bascule (rien n'a changé), 3 fait, mais des fichiers
 * modifiés pendant l'opération sont restés (relancer), 4 fait, mais le
 * contrôle en ligne a échoué (maintenance maintenue).
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script se lance en ligne de commande.\n");
}

$code = dirname(__DIR__);
define('BASEPATH', $code . '/system/');
define('APPPATH', $code . '/application/');
define('ENVIRONMENT', 'production');

require_once APPPATH . 'libraries/Gvv_storage.php';
require_once APPPATH . 'libraries/Gvv_storage_move.php';

$options = getopt('', array('root:', 'club:', 'web-root:', 'url:', 'dry-run', 'rollback', 'help'));
if (isset($options['help']) || empty($options['root']) || empty($options['club'])) {
    fwrite(STDERR, "Usage : php bin/gvv_storage_move.php --root=<racine> --club=<id> "
        . "[--web-root=<racine servie>]... [--url=<adresse>] [--dry-run] [--rollback]\n");
    exit(1);
}
$racines_web = isset($options['web-root']) ? (array) $options['web-root'] : array();
if (!$racines_web) {
    echo "Attention : sans --web-root, seule la racine du code est considérée comme servie par le web.\n";
}
$annuler = isset($options['rollback']);
$url = isset($options['url']) ? rtrim($options['url'], '/') . '/' : null;

/** Paramètres de connexion à la base de l'instance */
function gvv_move_db() {
    $db = array();
    $active_group = 'default';
    include APPPATH . 'config/database.php';
    return $db[$active_group];
}

/**
 * Références de fichiers en base (colonnes des migrations 187 et 188) qui ne
 * pointent sur aucun fichier quand les fichiers sont là où le décrit $pointeur.
 */
function gvv_move_introuvables($pointeur) {
    if (!class_exists('CI_Migration', false)) {
        // Les migrations ne servent ici qu'à lire leur liste de colonnes
        eval('class CI_Migration {}');
    }
    require_once APPPATH . 'libraries/Migration_references_fichiers.php';
    require_once APPPATH . 'migrations/187_references_fichiers_relatives.php';
    require_once APPPATH . 'migrations/188_references_fichiers_configuration.php';
    $colonnes = array_merge(
        Migration_References_fichiers_relatives::columns(),
        Migration_References_fichiers_configuration::columns());

    $c = gvv_move_db();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $mysqli = new mysqli($c['hostname'], $c['username'], $c['password'], $c['database']);
    $mysqli->set_charset('utf8mb4');

    Gvv_storage::configurer($pointeur);
    $introuvables = 0;
    foreach ($colonnes as $table => $definition) {
        $existe = $mysqli->query("SHOW TABLES LIKE '" . $mysqli->real_escape_string($table) . "'");
        if ($existe->num_rows === 0) {
            continue;
        }
        foreach ($definition[1] as $colonne => $description) {
            $condition = isset($description[2]) ? ' AND (' . $description[2] . ')' : '';
            $resultat = $mysqli->query("SELECT `$colonne` FROM `$table` WHERE `$colonne` IS NOT NULL AND `$colonne` <> ''$condition");
            while ($ligne = $resultat->fetch_row()) {
                try {
                    if (Gvv_storage::resoudre($description[0], $ligne[0]) === null) {
                        $introuvables++;
                    }
                } catch (InvalidArgumentException $e) {
                    $introuvables++;
                }
            }
        }
    }
    Gvv_storage::configurer(false);
    $mysqli->close();
    return $introuvables;
}

/**
 * Sauvegarde complète par les scripts existants, là où sont les fichiers
 * avant l'opération : elle est déplacée avec eux.
 */
function gvv_move_sauvegarde($code, $club_dir) {
    $c = gvv_move_db();
    // Paramètres passés par l'environnement du processus, hérité par les
    // scripts : le mot de passe n'apparaît pas dans la ligne de commande (ps)
    $env = array('DB_NAME' => $c['database'], 'DB_USER' => $c['username'],
        'DB_PASSWORD' => $c['password'], 'DB_HOST' => $c['hostname']);
    if ($club_dir !== null) {
        $env['BACKUP_DIR'] = "$club_dir/backups/";
        $env['UPLOADS_DIR'] = "$club_dir/uploads";
    }
    foreach ($env as $nom => $valeur) {
        putenv("$nom=$valeur");
    }
    foreach (array('autobackup.py', 'autobackup_media.py') as $script) {
        passthru('python3 ' . escapeshellarg("$code/tools/$script") . ' 2>&1', $retour);
        if ($retour !== 0) {
            echo "La sauvegarde $script a échoué (code $retour).\n";
            return false;
        }
    }
    return true;
}

/**
 * Contrôle en ligne : plus d'accès direct (404, ou 403 quand une règle du
 * serveur web refuse déjà le répertoire), images publiques servies par GVV.
 */
function gvv_move_controle($url, $annuler, array $exemples) {
    $erreurs = array();
    $statut = function ($adresse) {
        $contexte = stream_context_create(array('http' => array('ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15)));
        @file_get_contents($adresse, false, $contexte);
        if (empty($http_response_header[0]) || !preg_match('#\s(\d{3})\s?#', $http_response_header[0], $m)) {
            return 0;
        }
        return (int) $m[1];
    };
    foreach ($exemples as $type => $chemin) {
        $segments = implode('/', array_map('rawurlencode', explode('/', $chemin)));
        if ($type === 'public') {
            $relatif = implode('/', array_map('rawurlencode', explode('/', substr($chemin, strlen(Gvv_storage::historique('public') . '/')))));
            $s = $statut($url . 'index.php/public_files/' . $relatif);
            if ($s !== 200) {
                $erreurs[] = "image publique $relatif : réponse $s au lieu de 200";
            }
        } elseif (!$annuler) {
            $s = $statut($url . $segments);
            if ($s !== 404 && $s !== 403) {
                $erreurs[] = "accès direct à $chemin : réponse $s au lieu de 404 ou 403";
            }
        }
    }
    return $erreurs;
}

$deplacement = new Gvv_storage_move(array(
    'code' => $code,
    'root' => $options['root'],
    'club' => $options['club'],
    'racines_web' => $racines_web,
    'rollback' => $annuler,
    'dry_run' => isset($options['dry-run']),
    'sauvegarde' => function () use ($code, $annuler, $options) {
        $club_dir = $annuler ? rtrim(realpath($options['root']) ?: $options['root'], '/') . '/clubs/' . $options['club'] : null;
        return gvv_move_sauvegarde($code, $club_dir);
    },
    'references' => 'gvv_move_introuvables',
    'controle_en_ligne' => $url === null ? null : function (array $exemples) use ($url, $annuler) {
        return gvv_move_controle($url, $annuler, $exemples);
    },
));
$retour = $deplacement->executer();
if ($url === null && in_array($retour, array(Gvv_storage_move::OK, Gvv_storage_move::RESTES), true) && !isset($options['dry-run'])) {
    echo "Contrôle en ligne à faire : un fichier de uploads/ ou backups/ demandé directement doit répondre 404 ou 403.\n";
}
exit($retour);
