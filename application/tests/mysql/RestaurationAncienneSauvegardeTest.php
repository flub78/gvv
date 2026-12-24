<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 * Restauration d'une ancienne sauvegarde (format CodeIgniter, schéma très
 * ancien) puis migration jusqu'au niveau du programme.
 *
 * Ces tests utilisent le vrai pilote MySQL de CodeIgniter, pas celui du
 * bootstrap. Les tests qui vident une base travaillent dans la base de
 * travail du poste (bin/preparer_base_schema.sh), dédiée et vidée à chaque
 * usage ; les autres créent des tables temporaires dans la base de
 * l'application et les suppriment.
 */
class RestaurationAncienneSauvegardeTest extends TestCase
{
    private $CI;

    /** Propriétés de $CI remplacées le temps d'un test */
    private $sauvegarde = array();

    /** Tables temporaires créées dans la base de l'application */
    private $tables_temporaires = array();

    /** Pilote de la base de l'application, ouvert à la demande */
    private $application = null;

    /** Pilote de la base de travail, ouvert à la demande */
    private $travail = null;

    /** Répertoire de migrations d'essai, supprimé à la fin */
    private $migrations_essai = null;

    /** Racine de données d'essai, supprimée à la fin */
    private $racine_essai = null;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        foreach (array('db', 'dbforge', 'database', 'dx_auth',
            'migration_prealables', 'authorization_model') as $propriete) {
            $this->sauvegarde[$propriete] = isset($this->CI->$propriete)
                ? $this->CI->$propriete : null;
        }
        require_once BASEPATH . 'database/DB.php';
    }

    protected function tearDown(): void
    {
        if ($this->application !== null) {
            foreach ($this->tables_temporaires as $table) {
                $this->application->query("DROP TABLE IF EXISTS `$table`");
            }
            $this->application->close();
        }
        if ($this->racine_essai !== null) {
            Gvv_storage::configurer(false);
            exec('rm -rf ' . escapeshellarg($this->racine_essai));
        }
        if ($this->migrations_essai !== null) {
            array_map('unlink', glob($this->migrations_essai . '/*.php'));
            rmdir($this->migrations_essai);
        }
        if ($this->travail !== null) {
            $this->vider($this->travail);
            $this->travail->close();
        }
        foreach (array('DX_logged_in', 'DX_user_id') as $cle) {
            $this->CI->session->unset_userdata($cle);
        }
        foreach ($this->sauvegarde as $propriete => $valeur) {
            if ($valeur === null) {
                unset($this->CI->$propriete);
            } else {
                $this->CI->$propriete = $valeur;
            }
        }
    }

    private function pilote(array $p)
    {
        return DB(array(
            'hostname' => $p['hostname'],
            'username' => $p['username'],
            'password' => $p['password'],
            'database' => $p['database'],
            'dbdriver' => 'mysqli',
            'dbprefix' => '',
            'pconnect' => FALSE,
            'db_debug' => FALSE,
            'char_set' => 'utf8',
            'dbcollat' => 'utf8_general_ci',
            'autoinit' => TRUE,
        ), TRUE);
    }

    /** Vrai pilote sur la base de l'application, installé dans $CI */
    private function base_application()
    {
        $this->application = $this->pilote(gvv_test_app_db_config());
        $this->CI->db = $this->application;
        return $this->application;
    }

    /** Vrai pilote sur la base de travail vide, installé dans $CI */
    private function base_de_travail()
    {
        $fichier = APPPATH . 'config/schema_db.php';
        if (!is_file($fichier)) {
            $this->markTestSkipped(
                'base de travail non préparée (bin/preparer_base_schema.sh)');
        }
        require_once APPPATH . 'libraries/Generateur_schema.php';
        $p = Generateur_schema::lire_parametres($fichier);
        $application = gvv_test_app_db_config();
        if ($p['database'] === $application['database']) {
            $this->markTestSkipped(
                'la base de travail doit être distincte de celle de l\'application');
        }
        $this->travail = $this->pilote($p);
        $this->vider($this->travail);
        $this->CI->db = $this->travail;
        return $this->travail;
    }

    private function vider($db)
    {
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->query('SHOW FULL TABLES')->result_array() as $objet) {
            $v = array_values($objet);
            $genre = ($v[1] === 'VIEW') ? 'VIEW' : 'TABLE';
            $db->query("DROP $genre IF EXISTS `{$v[0]}`");
        }
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function table_temporaire()
    {
        $table = 'gvv_test_restau_' . bin2hex(random_bytes(4));
        $this->tables_temporaires[] = $table;
        return $table;
    }

    private function tables($db)
    {
        $tables = array();
        foreach ($db->query('SHOW TABLES')->result_array() as $ligne) {
            $tables[] = current($ligne);
        }
        sort($tables);
        return $tables;
    }

    private function bibliotheque_database()
    {
        require_once APPPATH . 'libraries/Database.php';
        return new Database();
    }

    /**
     * Scénario: Une instruction sans résultat est acceptée quelle que soit sa forme
     *   Étant donné une table créée pour l'essai
     *   Quand on la renomme, ouvre puis valide une transaction
     *   Et qu'on la supprime avec une commande précédée d'un commentaire
     *   Alors chaque instruction est exécutée sans erreur
     *   Et la table n'existe plus
     */
    public function testInstructionsSansResultatAcceptees()
    {
        $db = $this->base_application();
        $avant = $this->table_temporaire();
        $apres = $this->table_temporaire();
        $db->query("CREATE TABLE `$avant` (id INT)");

        $this->assertTrue($db->query("RENAME TABLE `$avant` TO `$apres`"));
        $this->assertTrue($db->query('START TRANSACTION'));
        $this->assertTrue($db->query('COMMIT'));
        $this->assertTrue($db->query(
            "#\n# TABLE STRUCTURE FOR: $apres\n#\n\nDROP TABLE IF EXISTS `$apres`"));

        $this->assertSame(0, $db->query(
            "SHOW TABLES LIKE '$apres'")->num_rows());
    }

    /**
     * Scénario: Une sauvegarde à l'ancien format se recharge
     *   Étant donné une sauvegarde à l'ancien format, avec ses commentaires
     *   Quand elle est rechargée
     *   Alors sa table et ses lignes sont présentes
     */
    public function testAncienFormatDeSauvegardeRecharge()
    {
        $db = $this->base_application();
        $table = $this->table_temporaire();
        $sauvegarde = "#\n# TABLE STRUCTURE FOR: $table\n#\n\n"
            . "DROP TABLE IF EXISTS $table;\n\n"
            . "CREATE TABLE `$table` (\n  `id` int(11) NOT NULL,\n"
            . "  `nom` varchar(20) NOT NULL\n) ENGINE=InnoDB;\n\n"
            . "INSERT INTO $table (`id`, `nom`) VALUES ('1', 'un');\n"
            . "INSERT INTO $table (`id`, `nom`) VALUES ('2', 'deux');\n\n";

        $this->bibliotheque_database()->sql($sauvegarde);

        $this->assertSame(2, (int) $db->query(
            "SELECT COUNT(*) AS n FROM `$table`")->row()->n);
    }

    /**
     * Scénario: Restaurer avec effacement retire les tables de GVV et garde celles d'une autre application
     *   Étant donné une base avec des tables de GVV, anciennes et récentes, liées entre elles
     *   Et une table et une vue d'une autre application qui partage la base
     *   Quand la base est effacée avant une restauration
     *   Alors il ne reste plus aucune table de GVV
     *   Mais la table et la vue de l'autre application sont intactes
     */
    public function testEffacementGardeLesTablesDUneAutreApplication()
    {
        $db = $this->base_de_travail();
        $db->query('CREATE TABLE membres (mlogin VARCHAR(25) PRIMARY KEY)'
            . ' ENGINE=InnoDB');
        $db->query('CREATE TABLE acceptance_items (id INT PRIMARY KEY,'
            . ' mlogin VARCHAR(25), FOREIGN KEY (mlogin)'
            . ' REFERENCES membres (mlogin)) ENGINE=InnoDB');
        $db->query('CREATE TABLE wp_posts (id INT PRIMARY KEY) ENGINE=InnoDB');
        $db->query("INSERT INTO wp_posts VALUES (1)");
        $db->query('CREATE VIEW wp_vue AS SELECT id FROM wp_posts');

        $this->bibliotheque_database()->drop_all();

        $this->assertSame(array('wp_posts', 'wp_vue'), $this->tables($db));
        $this->assertSame(1, (int) $db->query(
            'SELECT COUNT(*) AS n FROM wp_posts')->row()->n);
    }

    /**
     * Scénario: Les tables que l'ancienne sauvegarde n'exportait pas sont recréées vides
     *   Étant donné une sauvegarde ancienne rechargée, d'un niveau où le calendrier existait
     *   Mais sans le calendrier ni les anciennes tables de formation
     *   Quand la restauration se termine
     *   Alors ces tables existent, vides
     *   Et seule la perte du calendrier est signalée
     */
    public function testTablesNonSauvegardeesRecreees()
    {
        $db = $this->base_de_travail();
        $db->query('CREATE TABLE migrations (version INT(3) NOT NULL)');
        $db->query('INSERT INTO migrations VALUES (20)');

        $perdues = $this->bibliotheque_database()
            ->recreer_tables_non_sauvegardees();

        $this->assertSame(array('calendar'), $perdues);
        $this->assertSame(array('calendar', 'formation_chapitres',
            'formation_item', 'formation_progres', 'migrations'),
            $this->tables($db));
        $this->assertSame(0, (int) $db->query(
            'SELECT COUNT(*) AS n FROM calendar')->row()->n);
    }

    /**
     * Scénario: Une sauvegarde antérieure au calendrier n'en reçoit pas
     *   Étant donné une sauvegarde ancienne rechargée, d'un niveau antérieur à la formation et au calendrier
     *   Quand la restauration se termine
     *   Alors aucune table n'est ajoutée
     *   Et aucune perte n'est signalée
     */
    public function testRienNEstRecreeAvantLeurMigration()
    {
        $db = $this->base_de_travail();
        $db->query('CREATE TABLE migrations (version INT(3) NOT NULL)');
        $db->query('INSERT INTO migrations VALUES (17)');

        $perdues = $this->bibliotheque_database()
            ->recreer_tables_non_sauvegardees();

        $this->assertSame(array(), $perdues);
        $this->assertSame(array('migrations'), $this->tables($db));
    }

    /**
     * Scénario: Un membre facturé sur un compte sans pilote n'a pas de payeur
     *   Étant donné un membre facturé sur le compte d'un autre membre
     *   Et un membre facturé sur un compte partagé qui n'appartient à aucun pilote
     *   Quand la base passe au payeur désigné par un membre
     *   Alors le premier a pour payeur le titulaire du compte
     *   Et le second n'a pas de payeur
     */
    public function testMigrationPayeurCompteSansPilote()
    {
        $db = $this->base_de_travail();
        $db->query('CREATE TABLE comptes (id INT PRIMARY KEY,'
            . ' pilote VARCHAR(25) NOT NULL) ENGINE=InnoDB');
        $db->query('CREATE TABLE membres (mlogin VARCHAR(25) PRIMARY KEY,'
            . ' compte INT NULL) ENGINE=InnoDB');
        $db->query("INSERT INTO comptes VALUES (1, 'parent'), (2, '')");
        $db->query("INSERT INTO membres VALUES ('parent', NULL),"
            . " ('enfant', 1), ('vi', 2)");

        require_once BASEPATH . 'database/DB_forge.php';
        require_once BASEPATH . 'database/drivers/mysqli/mysqli_forge.php';
        $this->CI->dbforge = new CI_DB_mysqli_forge();
        if (!class_exists('CI_Migration', false)) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH
            . 'migrations/053_replace_compte_with_membre_payeur.php';
        $migration = (new ReflectionClass(
            'Migration_Replace_compte_with_membre_payeur'))
            ->newInstanceWithoutConstructor();

        $migration->up();

        $payeurs = array();
        foreach ($db->query('SELECT mlogin, membre_payeur FROM membres')
            ->result_array() as $ligne) {
            $payeurs[$ligne['mlogin']] = $ligne['membre_payeur'];
        }
        $this->assertSame('parent', $payeurs['enfant']);
        $this->assertNull($payeurs['vi']);
        $this->assertSame(1, $db->query("SELECT 1 FROM information_schema"
            . ".TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE()"
            . " AND CONSTRAINT_NAME = 'fk_membres_membre_payeur'")
            ->num_rows());
    }

    /**
     * Scénario: Une migration voit les tables créées par les précédentes de la même série
     *   Étant donné une base à mettre à jour de plusieurs niveaux d'un coup
     *   Et une migration qui ne s'applique que si une table créée par la précédente existe
     *   Quand la base est migrée en une seule fois jusqu'au dernier niveau
     *   Alors cette migration est appliquée
     *   Et la base est au dernier niveau
     */
    public function testMigrationVoitLesTablesDesPrecedentes()
    {
        $db = $this->base_de_travail();
        $db->query('CREATE TABLE migrations (version INT(3) NOT NULL)');
        $db->query('INSERT INTO migrations VALUES (0)');
        $this->migrations_essai = sys_get_temp_dir() . '/gvv_migrations_essai_'
            . bin2hex(random_bytes(4));
        mkdir($this->migrations_essai);
        $suffixe = bin2hex(random_bytes(4));
        file_put_contents($this->migrations_essai . "/001_essai_a_$suffixe.php",
            "<?php class Migration_Essai_a_$suffixe extends CI_Migration {\n"
            . "  public function up() { \$this->db->query("
            . "'CREATE TABLE essai_a (id INT)'); }\n"
            . "  public function down() {} }\n");
        file_put_contents($this->migrations_essai . "/002_essai_b_$suffixe.php",
            "<?php class Migration_Essai_b_$suffixe extends CI_Migration {\n"
            . "  public function up() {\n"
            . "    if (!\$this->db->table_exists('essai_a')) { return; }\n"
            . "    \$this->db->query('CREATE TABLE essai_b (id INT)'); }\n"
            . "  public function down() {} }\n");
        if (!class_exists('CI_Migration', false)) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'libraries/MY_Migration.php';
        $migration = new MY_Migration(array('migration_enabled' => TRUE,
            'migration_path' => $this->migrations_essai));

        $migration->version(2);

        $this->assertContains('essai_b', $this->tables($db));
        $this->assertSame('2', $db->query('SELECT version FROM migrations')
            ->row()->version);
    }

    /**
     * Scénario: Les procédures d'exemple sont rangées avec les fichiers du club
     *   Étant donné un club dont les fichiers sont hors du répertoire du logiciel
     *   Quand la migration qui crée les procédures est appliquée à sa base
     *   Alors les procédures d'exemple sont écrites avec les fichiers de ce club
     */
    public function testProceduresExempleDansLesFichiersDuClub()
    {
        $this->racine_essai = sys_get_temp_dir() . '/gvv_procedures_essai_'
            . bin2hex(random_bytes(4));
        mkdir($this->racine_essai);
        Gvv_storage::configurer(array('data_root' => $this->racine_essai,
            'club' => 'club-essai'));
        if (!class_exists('CI_Migration', false)) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/044_procedures.php';
        $migration = (new ReflectionClass('Migration_Procedures'))
            ->newInstanceWithoutConstructor();
        $creer = new ReflectionMethod($migration,
            'create_procedures_directory_structure');
        $creer->setAccessible(true);

        $creer->invoke($migration);

        $this->assertFileExists(gvv_upload_path('procedures/'
            . 'maintenance_planeur/procedure_maintenance_planeur.md'));
        $this->assertStringStartsWith($this->racine_essai . '/',
            gvv_upload_path('procedures'));
    }

    /** Membres d'essai : une adresse partagée (casse différente), une unique */
    private function membres_avec_doublon($db)
    {
        $db->query('CREATE TABLE membres (mlogin VARCHAR(25) PRIMARY KEY,'
            . ' mnom VARCHAR(25), mprenom VARCHAR(25), memail VARCHAR(50),'
            . ' actif TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB'
            . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');
        $db->query("INSERT INTO membres VALUES"
            . " ('ancien', 'Durand', 'Paul', 'paul@exemple.fr', 0),"
            . " ('pdurand', 'Durand', 'Paul', 'Paul@Exemple.fr', 1),"
            . " ('seul', 'Martin', 'Anne', 'anne@exemple.fr', 1),"
            . " ('vide1', 'Sans', 'Email', '', 1),"
            . " ('vide2', 'Sans', 'Adresse', '', 1)");
        require_once APPPATH . 'libraries/Migration_prealables.php';
        return new Migration_prealables();
    }

    /**
     * Scénario: Les adresses partagées sont signalées avant la migration qui les refuse
     *   Étant donné deux fiches de membre avec la même adresse, écrite avec une casse différente
     *   Et des fiches sans adresse
     *   Quand l'administrateur migre une base ancienne au-delà de l'adresse unique
     *   Alors seule l'adresse partagée lui est présentée, avec ses deux fiches
     *   Et la fiche active est proposée pour garder l'adresse
     */
    public function testDoublonsEmailPresentes()
    {
        $prealables = $this->membres_avec_doublon($this->base_de_travail());

        $doublons = $prealables->doublons_email(20, 192);

        $this->assertCount(1, $doublons);
        $this->assertSame(array('pdurand', 'ancien'),
            array_column($doublons[0]['fiches'], 'mlogin'));
        $this->assertSame('pdurand', $doublons[0]['proposition']);
    }

    /**
     * Scénario: Rien n'est demandé quand la migration ne touche pas à l'adresse unique
     *   Étant donné deux fiches de membre avec la même adresse
     *   Quand la migration s'arrête avant l'adresse unique, ou part d'une base qui l'a déjà
     *   Alors aucune adresse n'est présentée
     */
    public function testPasDeDoublonsHorsMigrationEmailUnique()
    {
        $prealables = $this->membres_avec_doublon($this->base_de_travail());

        $this->assertSame(array(), $prealables->doublons_email(20, 106));
        $this->assertSame(array(), $prealables->doublons_email(107, 192));
    }

    /**
     * Scénario: L'adresse partagée reste sur la fiche choisie
     *   Étant donné deux fiches de membre avec la même adresse
     *   Quand l'administrateur choisit la fiche active pour la garder
     *   Alors l'autre fiche n'a plus d'adresse
     *   Et les autres membres ne sont pas modifiés
     */
    public function testAdresseGardeeSurLaFicheChoisie()
    {
        $db = $this->base_de_travail();
        $prealables = $this->membres_avec_doublon($db);

        $effacees = $prealables->garder_email('Paul@Exemple.fr', 'pdurand');

        $this->assertSame(1, $effacees);
        $emails = array();
        foreach ($db->query('SELECT mlogin, memail FROM membres')
            ->result_array() as $ligne) {
            $emails[$ligne['mlogin']] = $ligne['memail'];
        }
        $this->assertNull($emails['ancien']);
        $this->assertSame('Paul@Exemple.fr', $emails['pdurand']);
        $this->assertSame('anne@exemple.fr', $emails['seul']);
    }

    /**
     * Scénario: Une fiche qui n'a pas l'adresse ne peut pas la garder
     *   Étant donné deux fiches de membre avec la même adresse
     *   Quand l'administrateur désigne une fiche qui n'a pas cette adresse
     *   Alors le choix est refusé
     *   Et aucune adresse n'est effacée
     */
    public function testChoixDUneFicheSansLAdresseRefuse()
    {
        $db = $this->base_de_travail();
        $prealables = $this->membres_avec_doublon($db);

        try {
            $prealables->garder_email('paul@exemple.fr', 'seul');
            $this->fail('le choix aurait dû être refusé');
        } catch (Exception $e) {
            $this->assertStringContainsString('seul', $e->getMessage());
        }

        $this->assertSame(2, (int) $db->query("SELECT COUNT(*) AS n"
            . " FROM membres WHERE memail = 'paul@exemple.fr'")->row()->n);
    }

    /** Base antérieure aux rôles par section, avec ses anciens rôles */
    private function auth_base_ancienne($user_id)
    {
        $db = $this->base_de_travail();
        $db->query('CREATE TABLE roles (id INT PRIMARY KEY,'
            . ' parent_id INT, name VARCHAR(30))');
        $db->query("INSERT INTO roles VALUES (1, 0, 'membre'),"
            . " (2, 9, 'admin'), (9, 3, 'tresorier')");
        $db->query('CREATE TABLE users (id INT PRIMARY KEY,'
            . ' role_id INT, username VARCHAR(25))');
        $db->query("INSERT INTO users VALUES (1, 2, 'chef'),"
            . " (2, 9, 'tresor'), (3, 1, 'pilote')");

        $this->CI->session->set_userdata(array(
            'DX_logged_in' => TRUE, 'DX_user_id' => $user_id));
        require_once APPPATH . 'libraries/DX_Auth.php';
        $auth = (new ReflectionClass('DX_Auth'))
            ->newInstanceWithoutConstructor();
        $auth->ci = $this->CI;
        return $auth;
    }

    /**
     * Scénario: Une base ancienne restaurée à la place d'une base à jour est reconnue à migrer
     *   Étant donné un club dont la base est à jour
     *   Et dont l'application a déjà constaté qu'elle était à jour
     *   Quand une sauvegarde d'avant les rôles par section la remplace
     *   Alors l'application constate que la base est à migrer
     */
    public function testBaseRemplaceeReconnueAMigrer()
    {
        $auth = $this->auth_base_ancienne(1);
        $db = $this->travail;
        $db->query('CREATE TABLE user_roles_per_section (id INT)');
        $this->assertTrue($auth->roles_par_section_disponibles());

        $db->query('DROP TABLE user_roles_per_section');
        $auth->oublier_schema();

        $this->assertFalse($auth->roles_par_section_disponibles());
    }

    /**
     * Scénario: Sur une base pas encore migrée, aucun mot de passe n'est tronqué
     *   Étant donné une base restaurée d'avant le nouveau format des mots de passe
     *   Quand un mot de passe y est enregistré
     *   Alors il l'est à l'ancien format, que cette base peut contenir en entier
     *   Quand la base a été mise à jour
     *   Alors les mots de passe suivants sont enregistrés au nouveau format
     */
    public function testMotDePasseNonTronqueSurBaseAncienne()
    {
        $auth = $this->auth_base_ancienne(1);
        $db = $this->travail;
        $db->query('ALTER TABLE users ADD password VARCHAR(34)');
        $methode = new ReflectionMethod('DX_Auth', '_champs_mot_de_passe');
        $methode->setAccessible(true);
        // Les filtres de CodeIgniter ne changent rien à cette saisie
        $ci = new stdClass();
        $ci->db = $db;
        $ci->config = $this->CI->config;
        $ci->input = $ci->security = new class {
            public function _clean_input_data($s) { return $s; }
            public function xss_clean($s) { return $s; }
        };
        $auth->ci = $ci;

        $champs = $methode->invoke($auth, 'violon sable orange', 'chef');
        $db->where('id', 1)->update('users', $champs);
        $lu = $db->query('SELECT password FROM users WHERE id = 1')->row()->password;
        $this->assertSame($champs['password'], $lu);
        $this->assertTrue(Mot_de_passe::verifier('violon sable orange',
            'violon sable orange', $lu, (string) $this->CI->config->item('DX_salt')));

        $db->query('ALTER TABLE users MODIFY password VARCHAR(255),'
            . ' ADD password_changed_at DATETIME, ADD password_is_login TINYINT');
        $auth->oublier_schema();
        $champs = $methode->invoke($auth, 'violon sable orange', 'chef');
        $db->where('id', 1)->update('users', $champs);
        $lu = $db->query('SELECT password FROM users WHERE id = 1')->row()->password;
        $this->assertTrue(password_verify('violon sable orange', $lu));
    }

    /**
     * Scénario: Sur une base pas encore migrée, l'ancien administrateur est administrateur du club
     *   Étant donné une base restaurée d'avant les rôles par section
     *   Et un utilisateur qui y avait le rôle d'administrateur
     *   Quand il est connecté
     *   Alors il est reconnu administrateur du club
     */
    public function testAncienAdministrateurReconnu()
    {
        $auth = $this->auth_base_ancienne(1);

        $this->assertFalse($auth->roles_par_section_disponibles());
        $this->assertTrue($auth->is_admin());
    }

    /**
     * Scénario: Sur une base pas encore migrée, les autres rôles ne donnent pas l'administration
     *   Étant donné une base restaurée d'avant les rôles par section
     *   Et un trésorier
     *   Quand il est connecté
     *   Alors il n'est pas administrateur du club
     *   Mais il reste reconnu comme membre
     */
    public function testAutreRoleAncienNonAdministrateur()
    {
        $auth = $this->auth_base_ancienne(2);

        $this->assertFalse($auth->is_admin());
        $this->assertTrue($auth->is_role('membre'));
    }

    /**
     * Scénario: Des rôles illisibles n'interrompent pas l'application
     *   Étant donné une base sans rôles par section
     *   Quand on demande les rôles d'un utilisateur
     *   Alors il n'a aucun rôle, sans erreur
     */
    public function testRolesIllisiblesDonnentAucunRole()
    {
        $this->base_de_travail();
        require_once APPPATH . 'models/authorization_model.php';
        $modele = new Authorization_model();

        $this->assertSame(array(), $modele->get_user_roles(1));
    }
}
