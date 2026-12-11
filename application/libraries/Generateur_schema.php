<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Génération du schéma initial (install/gvv_init.sql) à partir des
 * migrations (doc/plans/schema_initial_plan.md).
 *
 * Dans la base de travail (application/config/schema_db.php, jamais la base
 * du club) : vide la base, y charge le schéma en vigueur, applique les
 * migrations jusqu'au niveau du code, puis exporte la structure et les
 * données. Les données sont celles du schéma précédent (données minimales
 * d'une installation neuve) complétées par celles que les migrations
 * insèrent.
 *
 * Sortie stable : sans commentaire de l'outil d'export (version, date,
 * serveur), sans compteur AUTO_INCREMENT, une ligne par enregistrement, dans
 * l'ordre des clés primaires. Deux générations identiques donnent le même
 * fichier, et chaque requête tient sur des lignes que l'assistant
 * d'installation sait découper.
 *
 * Le fichier de destination n'est remplacé qu'en cas de succès complet.
 * Le mot de passe de la base de travail ne passe jamais sur une ligne de
 * commande (fichier d'options temporaire de la bibliothèque Database).
 */
class Generateur_schema {

    /** @var CI_Controller */
    private $CI;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('Database');
    }

    /**
     * Paramètres de la base de travail, lus et contrôlés.
     *
     * @param string $fichier application/config/schema_db.php ou équivalent
     * @return array hostname, username, password, database
     * @throws Exception fichier absent ou incomplet
     */
    public static function lire_parametres($fichier) {
        if (!is_file($fichier)) {
            throw new Exception("Paramètres de la base de travail absents ($fichier) : "
                . "lancez bin/preparer_base_schema.sh (voir application/config/schema_db.example.php).");
        }
        $p = include $fichier;
        if (!is_array($p)) {
            throw new Exception("$fichier doit renvoyer un tableau.");
        }
        foreach (array('hostname', 'username', 'password', 'database') as $cle) {
            if (!isset($p[$cle]) || !is_string($p[$cle]) || ($cle !== 'password' && $p[$cle] === '')) {
                throw new Exception("$fichier : « $cle » manquant.");
            }
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $p['database'])) {
            throw new Exception("$fichier : nom de base invalide.");
        }
        return array(
            'hostname' => $p['hostname'],
            'username' => $p['username'],
            'password' => $p['password'],
            'database' => $p['database'],
        );
    }

    /**
     * Commande d'un client MySQL (mysql, mysqldump) : le mot de passe est
     * dans le fichier d'options, jamais sur la ligne de commande.
     *
     * @param string $client exécutable
     * @param string $options fichier d'options ([client] password=...)
     * @param array $p paramètres de la base de travail
     * @param string $arguments suite de la commande, déjà protégée pour le shell
     * @return string
     */
    public static function commande_client($client, $options, array $p, $arguments) {
        // --defaults-extra-file doit être la première option
        return escapeshellarg($client)
            . ' --defaults-extra-file=' . escapeshellarg($options)
            . ' -h' . escapeshellarg($p['hostname'])
            . ' -u' . escapeshellarg($p['username'])
            . ' ' . $arguments;
    }

    /**
     * Construit le schéma initial.
     *
     * @param string $source schéma en vigueur
     * @param string $destination fichier produit (remplacé en cas de succès seulement)
     * @param array $p paramètres de la base de travail
     * @param int $niveau niveau de migration visé
     * @param string|null $migrations répertoire des migrations (défaut : application/migrations)
     * @return array depart, arrivee, tables, modifie
     * @throws Exception à la première erreur ; destination intacte
     */
    public function generer($source, $destination, array $p, $niveau, $migrations = null) {
        if (!is_file($source)) {
            throw new Exception("Schéma en vigueur introuvable : $source");
        }
        if ($p['database'] === $this->CI->db->database) {
            throw new Exception("La base de travail ({$p['database']}) est la base du club : "
                . "la génération la viderait. Choisissez une base dédiée dans schema_db.php.");
        }

        $base = $this->connecter($p);
        try {
            $this->verifier_base_dediee($base, $p);
            $this->vider($base);
            $this->charger($source, $p);
            $depart = $this->niveau($base);
            $arrivee = $this->migrer($base, (int) $niveau, $migrations);
            // Rechargé puis réexporté : le serveur range alors les index dans
            // son ordre, et la génération suivante, sans nouvelle migration,
            // redonne le même fichier.
            $this->verifier_objets_exportables($base);
            $contenu = $this->exporter($p, $arrivee);
            $tmp = tempnam(gvv_tmp_path(), 'schema_');
            if ($tmp === false) {
                throw new Exception('Fichier temporaire impossible à créer dans ' . gvv_tmp_path());
            }
            try {
                if (file_put_contents($tmp, $contenu) === false) {
                    throw new Exception("Écriture impossible : $tmp");
                }
                $this->vider($base);
                $this->charger($tmp, $p);
                $contenu = $this->exporter($p, $arrivee);
            } finally {
                @unlink($tmp);
            }
            $tables = substr_count($contenu, "\nCREATE TABLE ");
        } finally {
            $base->close();
        }

        $precedent = is_file($destination) ? file_get_contents($destination) : null;
        $this->ecrire($destination, $contenu);
        return array(
            'depart' => $depart,
            'arrivee' => $arrivee,
            'tables' => $tables,
            'modifie' => $precedent !== $contenu,
        );
    }

    /**
     * Connexion à la base de travail, avec les réglages communs de
     * database.php (pilote, jeu de caractères).
     */
    private function connecter(array $p) {
        $db = array();
        $active_group = 'default';
        require_once APPPATH . 'libraries/Contexte_club.php';
        $fichier = Contexte_club::fichier_configuration_commun('database');
        if (is_file($fichier)) {
            include $fichier;
        }
        $commun = isset($db['default']) && is_array($db['default']) ? $db['default'] : array('dbdriver' => 'mysqli');
        $params = array_merge($commun, $p, array('db_debug' => FALSE, 'pconnect' => FALSE, 'dbprefix' => ''));
        $base = $this->CI->load->database($params, TRUE);
        if (!is_object($base) || !$base->conn_id) {
            throw new Exception("Connexion à la base de travail {$p['database']} impossible "
                . "(serveur {$p['hostname']}, utilisateur {$p['username']}).");
        }
        return $base;
    }

    /**
     * La base de travail est vidée à chaque génération : son compte ne doit
     * voir aucune autre base, comme le garantit bin/preparer_base_schema.sh.
     * Une base de club désignée par erreur n'est ainsi jamais effacée.
     */
    private function verifier_base_dediee($base, array $p) {
        $res = $base->query('SHOW DATABASES');
        $autres = array();
        foreach ($res ? $res->result_array() : array() as $ligne) {
            $nom = reset($ligne);
            if ($nom !== $p['database'] && $nom !== 'information_schema') {
                $autres[] = $nom;
            }
        }
        if (!$res || $autres) {
            throw new Exception("Le compte {$p['username']} de la base de travail voit d'autres bases ("
                . implode(', ', $autres) . ") : la génération, qui vide la base de travail, est refusée. "
                . "Utilisez un compte qui n'a de droits que sur {$p['database']} (bin/preparer_base_schema.sh).");
        }
    }

    /**
     * L'assistant d'installation découpe gvv_init.sql ligne par ligne : il ne
     * sait pas charger les déclencheurs ni les procédures stockées (blocs
     * DELIMITER), que l'export laisse donc de côté. Plutôt que de les perdre
     * sans le dire, la génération s'arrête.
     */
    private function verifier_objets_exportables($base) {
        $res = $base->query("SELECT 'déclencheur' AS sorte, TRIGGER_NAME AS nom FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()"
            . " UNION ALL SELECT 'procédure', ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()");
        $objets = array();
        foreach ($res ? $res->result_array() : array() as $ligne) {
            $objets[] = $ligne['sorte'] . ' ' . $ligne['nom'];
        }
        if ($objets) {
            throw new Exception('Les migrations créent des objets que l\'assistant d\'installation ne sait pas charger : '
                . implode(', ', $objets) . '. Remplacez-les par du code PHP ou adaptez l\'assistant.');
        }
    }

    /**
     * Retire toutes les tables et vues de la base de travail.
     */
    private function vider($base) {
        $base->query('SET FOREIGN_KEY_CHECKS=0');
        $res = $base->query('SHOW FULL TABLES');
        foreach ($res ? $res->result_array() : array() as $ligne) {
            $valeurs = array_values($ligne);
            $sorte = (isset($valeurs[1]) && $valeurs[1] === 'VIEW') ? 'VIEW' : 'TABLE';
            if (!$base->query("DROP $sorte IF EXISTS `" . str_replace('`', '``', $valeurs[0]) . '`')) {
                throw new Exception("Impossible de vider la base de travail : " . $base->_error_message());
            }
        }
        $base->query('SET FOREIGN_KEY_CHECKS=1');
    }

    /**
     * Charge le schéma en vigueur dans la base de travail.
     */
    private function charger($source, array $p) {
        $sortie = $this->client('mysql', $p,
            escapeshellarg($p['database']) . ' < ' . escapeshellarg($source) . ' 2>&1', $code);
        if ($code !== 0) {
            throw new Exception("Chargement de $source impossible : " . implode("\n", $sortie));
        }
    }

    private function niveau($base) {
        if (!$base->table_exists('migrations')) {
            return 0;
        }
        $row = $base->query('SELECT MAX(version) AS v FROM migrations')->row();
        return $row ? (int) $row->v : 0;
    }

    /**
     * Applique les migrations sur la base de travail : la base de
     * l'application est remplacée par celle-ci le temps des migrations, puis
     * rétablie quoi qu'il arrive.
     */
    private function migrer($base, $niveau, $migrations) {
        $CI = $this->CI;
        $db_application = $CI->db;
        $forge_application = isset($CI->dbforge) ? $CI->dbforge : null;
        $CI->db = $base;
        try {
            if ($CI->db->database !== $base->database) {
                throw new Exception('Base de travail non substituée : migrations annulées.');
            }
            $CI->load->dbforge();
            require_once BASEPATH . 'libraries/Migration.php';
            require_once APPPATH . 'libraries/MY_Migration.php';
            $config = array('migration_enabled' => TRUE);
            if ($migrations !== null) {
                $config['migration_path'] = $migrations;
            }
            $migration = new MY_Migration($config);
            if ($migration->version($niveau) === FALSE) {
                throw new Exception('Migrations impossibles : ' . $migration->error_string());
            }
            $atteint = (int) $migration->get_version();
            if ($atteint !== $niveau) {
                throw new Exception("Niveau $niveau visé, niveau $atteint atteint : vérifiez les migrations.");
            }
            return $atteint;
        } finally {
            $CI->db = $db_application;
            if ($forge_application !== null) {
                $CI->dbforge = $forge_application;
            } else {
                unset($CI->dbforge);
            }
        }
    }

    /**
     * Exporte la base de travail, sous forme stable.
     */
    private function exporter(array $p, $niveau) {
        $erreurs = tempnam(gvv_tmp_path(), 'schema_err_');
        if ($erreurs === false) {
            throw new Exception('Fichier temporaire impossible à créer dans ' . gvv_tmp_path());
        }
        try {
            $sortie = $this->client('mysqldump', $p,
                '--skip-comments --skip-extended-insert --order-by-primary --no-tablespaces --skip-triggers '
                . escapeshellarg($p['database']) . ' 2>' . escapeshellarg($erreurs), $code);
            if ($code !== 0) {
                throw new Exception("Export de la base de travail impossible (code $code) : "
                    . trim((string) file_get_contents($erreurs)));
            }
        } finally {
            @unlink($erreurs);
        }
        $lignes = array();
        foreach ($sortie as $ligne) {
            // Ligne propre aux dernières versions de mariadb-dump, refusée par les autres clients
            if (strpos($ligne, '/*M!999999') === 0) {
                continue;
            }
            $ligne = preg_replace('/ AUTO_INCREMENT=\d+/', '', $ligne);
            $ligne = preg_replace('/ DEFINER=`[^`]*`@`[^`]*`/', '', $ligne);
            $lignes[] = $ligne;
        }
        $contenu = implode("\n", $lignes) . "\n";
        if (!preg_match('/^INSERT INTO `migrations` VALUES \(' . $niveau . '\);$/m', $contenu)) {
            throw new Exception("Export incomplet : le niveau de migration $niveau n'y figure pas.");
        }
        return "-- Schéma initial de GVV, niveau de migration $niveau.\n"
            . "-- Fichier généré par bin/gvv_schema_initial.php à partir des migrations : ne pas modifier à la main.\n"
            . $contenu;
    }

    /**
     * Lance un client MySQL avec un fichier d'options temporaire.
     *
     * @return string[] sortie
     */
    private function client($client, array $p, $arguments, &$code) {
        $options = $this->CI->database->fichier_options_mysql($p['password']);
        try {
            $sortie = array();
            exec(self::commande_client($client, $options, $p, $arguments), $sortie, $code);
            return $sortie;
        } finally {
            @unlink($options);
        }
    }

    /**
     * Remplace le fichier de destination d'un coup.
     */
    private function ecrire($destination, $contenu) {
        $tmp = $destination . '.tmp' . getmypid();
        if (file_put_contents($tmp, $contenu) === false) {
            @unlink($tmp);
            throw new Exception("Écriture impossible : $tmp");
        }
        if (is_file($destination)) {
            @chmod($tmp, fileperms($destination) & 0777);
        }
        if (!rename($tmp, $destination)) {
            @unlink($tmp);
            throw new Exception("Remplacement impossible : $destination");
        }
    }
}
