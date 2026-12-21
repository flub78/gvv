<?php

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
 *
 */
if (!defined('BASEPATH'))
	exit('No direct script access allowed');

/**
 * Database maangement
 */
class Database {

	// backup order, the database is restored in the reverse order. All referenced tables
	// must already exist before each restored one. Put the tables that depends on others ones
	// on top of the list.
	// So everything which is referenced by another table must be above the referencing table

	protected $gvv_tables = array(
		'roles',
		'permissions',
		'users',
		'user_autologin',
		'user_profile',
		'user_temp',

		'pompes',
		'achats',
		'produits',
		'tarifs',
		'volsa',
		'volsp',
		'machinesa',
		'machinesp',
		'ecritures',
		'comptes',
		'licences',
		'membres',
		'planc',
		'categorie',
		'tickets',
		'events_types',
		'events',
		'terrains',
		'type_ticket',
		'reports',
		'sections',
		'historique',
		'migrations',
		'attachments',
		'config',
		'sections',
		'types_roles',
		'user_roles_per_section',
		'roles',
		'vols_decouverte'
	);

	protected $table_list;

	protected $defaut_list = array(
		'roles',
		'permissions',
		'planc',
		'events_types',
		'terrains',
		'type_ticket',
		'reports',
		'migrations'
	);

	protected $CI;

	/**
	 * Constructor - Sets DataTableer's Preferences
	 *
	 * The constructor can be passed an array of attributes values
	 */
	public function __construct() {
		$this->CI = &get_instance();
		$this->CI->load->dbforge();

		$this->table_list = array_merge(
			array(
				'ci_sessions',
				'login_attempts'
			),

			$this->gvv_tables
		);
		$this->CI->load->helper('log');
	}


	/**
	 * Backup the database
	 *
	 * @param string $type
	 */
	public function backup($type = "") {
		date_default_timezone_set('Europe/Paris');

		// Load the DB utility class
		$this->CI->load->dbutil();

		$nom_club = $this->CI->config->item('nom_club');
		$clubid = 'gvv_' . strtolower(str_replace(' ', '_', $nom_club)) . '_backup_';
		$dt = date("Y_m_d");
		$format = 'zip';
		if ($type == "") {
			$filename = $clubid . "$dt.zip";
			$add_drop = TRUE;
			$add_insert = TRUE;
			$list = $this->table_list;
		} else
			if ($type == "structure") {
			$filename = "gvv_structure.sql";
			$add_drop = FALSE;
			$add_insert = FALSE;
			$format = 'txt';
			$list = $this->table_list;
		} else {
			$filename = "gvv_defaut.sql";
			$add_drop = TRUE;
			$add_insert = TRUE;
			$format = 'txt';
			$list = $this->defaut_list;
		}

		// Backup your entire database and assign it to a variable
		$prefs = array(
			'filename' => $filename,
			'format' => $format,
			'add_insert' => $add_insert,
			'add_drop' => $add_drop,
			'tables' => array_reverse($list)
		);

		$backup = &$this->CI->dbutil->backup($prefs);

		// Load the file helper and write the file to your server
		$this->CI->load->helper('file');

		// Load the download helper and send the file to your desktop
		$this->CI->load->helper('download');
		force_download($filename, $backup);
	}

	public function backup2($type = "", $encrypt = false, $passphrase = null) {

		gvv_info("backup: ");

		// Load crypto helper for encryption if needed
		if ($encrypt) {
			$this->CI->load->helper('crypto');
		}

		if (PHP_OS == "WINNT") {
			$mysqldump = 'c:\xampp_php8\mysql\bin\mysqldump.exe';
		} else {
			// Default on Linux
			$mysqldump = '/usr/bin/mysqldump';
		}

		// check if executable file exists
		if (!file_exists($mysqldump)) {
			throw new Exception("mysqldump $mysqldump not found");
		}

		gvv_debug("backup: $mysqldump found");

		// compute the directory name
		$dirname = gvv_backup_path();

		gvv_debug("backup: backup dir $dirname exist");

		// compute a filename
		date_default_timezone_set('Europe/Paris');

		$nom_club = $this->CI->config->item('nom_club');
		$clubid = strtolower(str_replace(' ', '_', $nom_club));
		$dt = date("Ymd_His");

		$this->CI->db->select_max('version');
		$query = $this->CI->db->get('migrations');
		$row = $query->row();
		$migration = $row ? $row->version : 0;

		$database = $this->CI->db->database;

		$base_name = $database . "_backup_" . $clubid . "_" . $dt . "_migration_" . $migration;
		$base_name = preg_replace('/[^a-zA-Z0-9-_\.]/', '_', $base_name);
		$filename =  $base_name . ".sql";
		$zipname = $base_name . ".zip";

		gvv_debug("backup: filename=$filename");
		gvv_debug("backup: zipame=$zipname");

		// Change directory to backup location
		$original_dir = getcwd();
		chdir($dirname);

		gvv_debug("backup: chdir to $dirname");
		$returnVar = $this->mysqldump($mysqldump, $filename);
		if ($returnVar != 0) {
			chdir($original_dir);
			gvv_error("backup: mysqldump returns: $returnVar\n");
			chdir($dirname);
		}

		// check if backup file exists
		if ($returnVar != 0 || !file_exists($filename)) {
			// Pas de dump partiel laissé parmi les sauvegardes
			@unlink($filename);
			chdir($original_dir);
			gvv_error("backup: $filename does not exist");
			throw new Exception("mysqldump backup file $filename does not exist");
		}

		$cmd = "zip $zipname $filename";
		chdir($original_dir);
		gvv_debug("backup: cmd: " . $cmd);
		chdir($dirname);

		exec($cmd, $output, $returnVar);
		if ($output) {
			chdir($original_dir);
			gvv_error("backup: zip output: " .var_export($output, true) ."\n");
			chdir($dirname);
		}
		if ($returnVar != 0) {
			chdir($original_dir);
			gvv_error("backup: zip returns: $returnVar\n");
			chdir($dirname);
		}

		unlink($filename);

		// check if zip file exists
		if ($returnVar != 0 || !file_exists($zipname)) {
			// Pas d'archive partielle laissée parmi les sauvegardes
			@unlink($zipname);
			chdir($original_dir);
			gvv_error("backup: $zipname does not exist");
			throw new Exception("mysqldump backup file $zipname not found");
		}

		// If encryption is requested, encrypt the file
		$final_filename = $zipname;
		if ($encrypt) {
			$encrypted_filename = get_encrypted_filename($zipname);
			
			gvv_info("backup: Encrypting $zipname to $encrypted_filename");
			
			if (encrypt_file($zipname, $encrypted_filename, $passphrase)) {
				// Remove unencrypted file
				unlink($zipname);
				$final_filename = $encrypted_filename;
				gvv_info("backup: Encrypted successfully");
			} else {
				// Ni l'archive en clair ni un chiffrement partiel ne restent
				@unlink($zipname);
				@unlink($encrypted_filename);
				chdir($original_dir);
				throw new Exception("Failed to encrypt backup file");
			}
		}

		chdir($original_dir);
		// Sauvegarde à télécharger seulement : supprimée même si l'envoi échoue
		try {
			$this->CI->load->library('file_response');
			if (!$this->CI->file_response->send('backups', $final_filename, array('inline' => false))) {
				throw new Exception("Backup file not found: $final_filename");
			}
		} finally {
			@unlink($dirname . $final_filename);
		}
	}

	/**
	 * Lance mysqldump vers $filename sans mettre le mot de passe de la base
	 * sur la ligne de commande, où tout utilisateur du serveur le lirait
	 * (ps) : il passe par un fichier d'options temporaire, lisible par le
	 * seul propriétaire et supprimé ensuite, comme dans tools/autobackup.py.
	 *
	 * @param string $mysqldump exécutable
	 * @param string $filename fichier SQL produit
	 * @return int code de retour de mysqldump
	 */
	private function mysqldump($mysqldump, $filename) {
		$options = $this->fichier_options_mysql();
		try {
			$cmd = $this->commande_mysqldump($mysqldump, $options, $filename);
			gvv_debug("backup: " . $cmd);
			$output = array();
			exec($cmd, $output, $returnVar);
			if ($output) {
				gvv_error("backup: mysqldump output: " . implode("\n", $output));
			}
			return $returnVar;
		} finally {
			@unlink($options);
		}
	}

	/**
	 * Commande mysqldump ; le mot de passe est dans le fichier d'options.
	 *
	 * @param string $mysqldump exécutable
	 * @param string $options fichier d'options MySQL ([client] password=...)
	 * @param string $filename fichier SQL produit
	 * @return string
	 */
	public function commande_mysqldump($mysqldump, $options, $filename) {
		// --defaults-extra-file doit être la première option
		return escapeshellarg($mysqldump)
			. ' --defaults-extra-file=' . escapeshellarg($options)
			. ' --host=' . escapeshellarg($this->CI->db->hostname)
			. ' --user=' . escapeshellarg($this->CI->db->username)
			. ' ' . escapeshellarg($this->CI->db->database)
			. ' > ' . escapeshellarg($filename);
	}

	/**
	 * Fichier d'options temporaire contenant le mot de passe de la base,
	 * droits 0600, dans le répertoire temporaire du club.
	 *
	 * @param string|null $password mot de passe ; null : celui de la base connectée
	 * @return string chemin du fichier, à supprimer par l'appelant
	 * @throws Exception si le fichier ne peut pas être écrit
	 */
	public function fichier_options_mysql($password = null) {
		$fichier = tempnam(gvv_tmp_path(), 'mysql_');
		if ($fichier === false) {
			throw new Exception('backup: impossible de créer le fichier d\'options MySQL');
		}
		chmod($fichier, 0600);
		if ($password === null) {
			$password = $this->CI->db->password;
		}
		$password = str_replace(array('\\', '"'), array('\\\\', '\\"'), (string) $password);
		if (file_put_contents($fichier, "[client]\npassword=\"" . $password . "\"\n") === false) {
			@unlink($fichier);
			throw new Exception('backup: impossible d\'écrire le fichier d\'options MySQL');
		}
		return $fichier;
	}

	/**
	 * Sauvegarde la base de données sur le serveur (sans téléchargement).
	 * Retourne le chemin du fichier créé, ou lève une exception en cas d'erreur.
	 *
	 * @return string Chemin absolu du fichier de sauvegarde créé
	 */
	public function backup_to_server() {
		if (PHP_OS == "WINNT") {
			$mysqldump = 'c:\xampp_php8\mysql\bin\mysqldump.exe';
		} else {
			$mysqldump = '/usr/bin/mysqldump';
		}

		if (!file_exists($mysqldump)) {
			throw new Exception("mysqldump $mysqldump not found");
		}

		$dirname = gvv_backup_path();

		date_default_timezone_set('Europe/Paris');
		$nom_club  = $this->CI->config->item('nom_club');
		$clubid    = strtolower(str_replace(' ', '_', $nom_club));
		$dt        = date("Ymd_His");

		$this->CI->db->select_max('version');
		$query     = $this->CI->db->get('migrations');
		$row       = $query->row();
		$migration = $row ? $row->version : 0;
		$database  = $this->CI->db->database;

		$base_name = $database . "_backup_" . $clubid . "_" . $dt . "_migration_" . $migration;
		$base_name = preg_replace('/[^a-zA-Z0-9-_\.]/', '_', $base_name);
		$filename  = $base_name . ".sql";
		$zipname   = $base_name . ".zip";

		$original_dir = getcwd();
		chdir($dirname);

		$returnVar = $this->mysqldump($mysqldump, $filename);
		if ($returnVar != 0 || !file_exists($filename)) {
			// Pas de dump partiel laissé parmi les sauvegardes
			@unlink($filename);
			chdir($original_dir);
			throw new Exception("mysqldump failed (code $returnVar)");
		}

		$cmd = "zip $zipname $filename";
		exec($cmd, $output, $returnVar);
		unlink($filename);
		if ($returnVar != 0 || !file_exists($zipname)) {
			// Pas d'archive partielle laissée parmi les sauvegardes
			@unlink($zipname);
			chdir($original_dir);
			throw new Exception("zip failed (code $returnVar)");
		}

		chdir($original_dir);
		gvv_info("backup_to_server: created " . $dirname . $zipname);
		return $dirname . $zipname;
	}

	/**
	 * Supprime les tables de GVV de la base, toutes celles qu'il a pu créer
	 * (tables_gvv()), pas seulement celles de $gvv_tables : une table plus
	 * récente laissée en place entrerait en conflit avec la migration qui la
	 * crée après la restauration d'une ancienne sauvegarde. Les tables et
	 * vues d'une autre application qui partagerait la base sont gardées.
	 */
	public function drop_all() {
		$db = $this->CI->db;
		$gvv = array_flip($this->tables_gvv());
		$gardees = array();
		$fk = $db->query('SELECT @@FOREIGN_KEY_CHECKS AS fk')->row()->fk;
		$db->query('SET FOREIGN_KEY_CHECKS = 0');
		$objets = $db->query('SHOW FULL TABLES')->result_array();
		foreach ($objets as $objet) {
			$valeurs = array_values($objet);
			if (!isset($gvv[$valeurs[0]])) {
				$gardees[] = $valeurs[0];
				continue;
			}
			$genre = ($valeurs[1] === 'VIEW') ? 'VIEW' : 'TABLE';
			$db->query("DROP $genre IF EXISTS "
				. $db->_escape_identifiers($valeurs[0]));
		}
		$db->query('SET FOREIGN_KEY_CHECKS = ' . (int) $fk);
		if ($gardees) {
			gvv_info('Restauration : tables étrangères à GVV gardées : '
				. implode(', ', $gardees));
		}
	}

	/**
	 * Noms des tables que GVV a pu créer : celles du schéma initial, celles
	 * qu'une migration crée (même supprimées depuis) et la liste historique
	 * des sauvegardes.
	 *
	 * @return string[]
	 */
	public function tables_gvv() {
		$code = dirname(rtrim(APPPATH, '/'));
		$fichiers = array_merge(array($code . '/install/gvv_init.sql'),
			glob(APPPATH . 'migrations/*.php') ?: array(),
			glob(APPPATH . 'migrations/*.sql') ?: array());
		$noms = $this->table_list;
		foreach ($fichiers as $fichier) {
			$contenu = @file_get_contents($fichier);
			if ($contenu === false) {
				continue;
			}
			preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?'
				. '([A-Za-z0-9_]+)/i', $contenu, $sql);
			preg_match_all('/create_table\(\s*[\'"]([A-Za-z0-9_]+)/',
				$contenu, $forge);
			$noms = array_merge($noms, $sql[1], $forge[1]);
		}
		return array_values(array_unique($noms));
	}

	/**
	 * Tables qu'une migration crée depuis un fichier SQL et que les
	 * sauvegardes à l'ancien format (liste figée de tables, avant mai 2025)
	 * n'exportaient pas : niveau de la migration, fichier qui les crée,
	 * données perdues ou non avec l'ancienne sauvegarde.
	 */
	protected $tables_non_sauvegardees = array(
		array('niveau' => 18, 'fichier' => 'formation.sql',
			'tables' => array('formation_chapitres', 'formation_item',
				'formation_progres'),
			'donnees_perdues' => FALSE),
		array('niveau' => 20, 'fichier' => 'calendar.sql',
			'tables' => array('calendar'),
			'donnees_perdues' => TRUE),
	);

	/**
	 * Après la restauration d'une sauvegarde, recrée vides les tables que
	 * son niveau de schéma suppose mais que l'ancien format de sauvegarde
	 * n'exportait pas, pour que les migrations suivantes puissent passer.
	 *
	 * @return string[] tables recréées dont les données ont été perdues
	 */
	public function recreer_tables_non_sauvegardees() {
		$db = $this->CI->db;
		if (!$this->table_presente('migrations')) {
			return array();
		}
		$niveau = (int) $db->query('SELECT MAX(version) AS v FROM migrations')
			->row()->v;
		$perdues = array();
		foreach ($this->tables_non_sauvegardees as $groupe) {
			if ($niveau < $groupe['niveau']) {
				continue;
			}
			$manquantes = array();
			foreach ($groupe['tables'] as $table) {
				if (!$this->table_presente($table)) {
					$manquantes[] = $table;
				}
			}
			if (empty($manquantes)) {
				continue;
			}
			// Les fichiers créent toutes leurs tables : à rejouer seulement
			// quand toutes manquent (CREATE TABLE sans IF NOT EXISTS).
			if (count($manquantes) !== count($groupe['tables'])) {
				throw new Exception('Tables partiellement présentes : '
					. implode(', ', $manquantes) . ' manquent.');
			}
			$this->sqlfile(APPPATH . 'migrations/' . $groupe['fichier']);
			gvv_info('Restauration : tables recréées vides (non sauvegardées'
				. ' par l\'ancien format) : ' . implode(', ', $manquantes));
			if ($groupe['donnees_perdues']) {
				$perdues = array_merge($perdues, $manquantes);
			}
		}
		return $perdues;
	}

	/**
	 * La table existe-t-elle ? Interroge la base à chaque appel :
	 * table_exists() garde en cache la liste lue plus tôt dans la requête,
	 * fausse après une suppression ou un import.
	 */
	private function table_presente($table) {
		$db = $this->CI->db;
		return $db->query('SHOW TABLES LIKE '
			. $db->escape($db->escape_like_str($table)))->num_rows() > 0;
	}

	public function sql($sql, $return_result = false) {
		$this->CI->db->query("SET sql_mode='NO_AUTO_VALUE_ON_ZERO'");

		// Pre-process: handle DELIMITER blocks from mysqldump (triggers, procedures, functions).
		// DELIMITER is a mysql client command, not valid SQL for PHP drivers.
		$sql = $this->preprocess_delimiters($sql);

		// Remove DEFINER clauses from triggers/views/procedures/functions.
		// mysqldump includes DEFINER=`user`@`host` which requires SUPER privilege
		// when restoring on a different server with a different user.
		$sql = $this->strip_definers($sql);

		// Unwrap MySQL version-comment statements (/*!40101 SET ... */;).
		// CI's is_write_type() only recognises a write query by its literal first
		// keyword, so it misclassifies these as SELECT-like and tries to build a
		// result object from the boolean TRUE that mysqli_query() returns for them,
		// which fatals under PHP 8 (mysqli_num_rows(): Argument #1 must be of type
		// mysqli_result, true given).
		$sql = $this->unwrap_version_comments($sql);

		// Remove "-- comment" lines (e.g. mysqldump's "-- Table structure for
		// table `x`" before each DROP/LOCK TABLES). Left in place, such a
		// comment gets glued onto the front of the next statement's chunk (see
		// split below) and causes the same is_write_type() misclassification.
		$sql = $this->strip_line_comments($sql);

		$reqs = preg_split("/;\n/", $sql); // on sépare les requêtes
		$all_results = array();
		$errors = array();
		foreach ($reqs as $req) { // et on les éxécute
			if (trim($req) != "") {
				// echo "req = $req<br>";
				$res = $this->CI->db->query($req);
				if ($res === FALSE) {
					// Ne pas interrompre l'import : une erreur isolée sur un dump de
					// plusieurs centaines de requêtes ne doit pas empêcher les suivantes
					// de s'exécuter. Mais on ne doit plus jamais rester silencieux dessus
					// (c'est exactement ce qui a produit des restaurations partielles
					// non détectées).
					// API CodeIgniter 2 : db->error() n'existe qu'à partir de CI 3
					$db_error = $this->CI->db->_error_message();
					$errors[] = $db_error;
					gvv_error("Database::sql(): requête échouée (" . $db_error . ") -- " . substr(trim($req), 0, 300));
					continue;
				}
				if ($return_result && $res instanceof CI_DB_result)
					$all_results[] = $res->result_array();
			}
		}
		if (!empty($errors)) {
			throw new Exception(count($errors) . " requête(s) SQL en échec. Première erreur : " . $errors[0]);
		}
		return $all_results;
	}

	/**
	 * Pre-process SQL to handle DELIMITER blocks from mysqldump.
	 *
	 * mysqldump wraps triggers/procedures/functions in DELIMITER blocks:
	 *   DELIMITER ;;
	 *   CREATE TRIGGER ... ;;
	 *   DELIMITER ;
	 *
	 * Since DELIMITER is a client-side command not understood by PHP database drivers,
	 * this method removes DELIMITER lines and replaces the custom delimiter with
	 * standard semicolons so the statements can be executed normally.
	 */
	private function preprocess_delimiters($sql) {
		$lines = explode("\n", $sql);
		$result = array();
		$custom_delimiter = null;

		foreach ($lines as $line) {
			// Match DELIMITER command (e.g. "DELIMITER ;;" or "DELIMITER ;")
			if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/', $line, $matches)) {
				$new_delim = $matches[1];
				if ($new_delim === ';') {
					// Restoring default delimiter, end of block
					$custom_delimiter = null;
				} else {
					$custom_delimiter = $new_delim;
				}
				continue; // skip the DELIMITER line itself
			}

			if ($custom_delimiter !== null) {
				// Replace custom delimiter at end of line with standard semicolon
				$escaped = preg_quote($custom_delimiter, '/');
				$line = preg_replace('/' . $escaped . '\s*$/', ';', $line);
			}

			$result[] = $line;
		}

		return implode("\n", $result);
	}

	/**
	 * Remove DEFINER clauses from mysqldump output.
	 *
	 * mysqldump includes DEFINER=`user`@`host` in triggers, views, procedures
	 * and functions. This requires SUPER privilege when the definer user differs
	 * from the restoring user, which is always the case when restoring a
	 * production backup on a development machine.
	 */
	private function strip_definers($sql) {
		// Remove /*!50017 DEFINER=`user`@`host`*/ (triggers/procedures)
		$sql = preg_replace('/\/\*!\d+\s+DEFINER=`[^`]*`@`[^`]*`\s*\*\//', '', $sql);
		// Remove DEFINER=`user`@`host` (views, plain syntax)
		$sql = preg_replace('/DEFINER\s*=\s*`[^`]*`@`[^`]*`/', '', $sql);
		return $sql;
	}

	/**
	 * Unwrap standalone statements that mysqldump wraps in MySQL version-comment
	 * syntax, e.g. "/*!40101 SET NAMES utf8mb4 *\/;" or
	 * "/*!40000 ALTER TABLE `x` DISABLE KEYS *\/;", keeping only the inner SQL
	 * ("SET NAMES utf8mb4;" / "ALTER TABLE `x` DISABLE KEYS;").
	 *
	 * These statements are valid on any MySQL/MariaDB server this app targets, so
	 * the version-comment wrapper serves no purpose here and only confuses
	 * is_write_type() (see caller).
	 */
	private function unwrap_version_comments($sql) {
		// Leading/trailing whitespace kept to [ \t] (not \s) so the match can't
		// cross a newline and swallow a preceding blank line.
		return preg_replace('/^[ \t]*\/\*!\d+[ \t]+(.*?)[ \t]*\*\/[ \t]*;/m', '$1;', $sql);
	}

	/**
	 * Remove mysqldump's "-- comment" line comments (e.g. "-- Table structure
	 * for table `x`"). Since sql() splits statements on ";\n", any comment line
	 * preceding a statement gets glued onto the front of that statement's chunk
	 * (comments don't end in ";"), so the chunk no longer starts with the
	 * statement's own keyword and is_write_type() misclassifies it the same way
	 * described in unwrap_version_comments() above. Every DROP TABLE/LOCK TABLES
	 * statement in a mysqldump file is preceded by such a comment block.
	 *
	 * Safe to strip unconditionally: mysqldump only ever emits "--" comments on
	 * their own line, never inline within a data row (embedded newlines in
	 * dumped string values are escaped as "\n", not literal newlines).
	 *
	 * Also strips standalone one-line /*...*\/ comments with no trailing ";"
	 * (e.g. mariadb-dump's leading "/*M!999999\- enable the sandbox mode *\/"),
	 * which for the same reason would otherwise glue onto the following
	 * statement. Statements already unwrapped by unwrap_version_comments() end
	 * in ";" and are not matched here.
	 */
	private function strip_line_comments($sql) {
		$sql = preg_replace('/^[ \t]*--.*$/m', '', $sql);
		return preg_replace('/^[ \t]*\/\*.*?\*\/[ \t]*$/m', '', $sql);
	}

	/**
	 * Execute les requêtes sql contenuess dans un fichier
	 * @param unknown $filename
	 * @param string $return_result
	 */
	public function sqlfile($filename, $return_result = false) {
		$sql = file_get_contents($filename);
		return $this->sql($sql, $return_result);
	}

}
