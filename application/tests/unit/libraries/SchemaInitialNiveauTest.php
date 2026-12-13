<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Garde-fou du schéma initial : une installation neuve part de
 * install/gvv_init.sql, qui doit être au niveau de migration du code. Après
 * l'ajout d'une migration, php bin/gvv_schema_initial.php le reconstruit.
 */
class SchemaInitialNiveauTest extends TestCase
{
    /**
     * Scénario: Le schéma d'une installation neuve est au niveau du code
     *   Étant donné le niveau de migration attendu par le code
     *   Quand on lit le schéma de départ d'une installation neuve
     *   Alors il est exactement à ce niveau
     *   Et une installation neuve n'a donc aucune migration à passer
     */
    public function testInitialSchema_IsAtCodeMigrationLevel()
    {
        $racine = dirname(__DIR__, 4);
        $config = array();
        include $racine . '/application/config/migration.php';
        $code = (int) $config['migration_version'];

        $schema = file_get_contents($racine . '/install/gvv_init.sql');
        $this->assertNotFalse($schema, 'install/gvv_init.sql illisible');
        $this->assertSame(1, preg_match_all('/^INSERT INTO `migrations`.*VALUES \((\d+)\);$/m', $schema, $m),
            'install/gvv_init.sql doit inscrire un et un seul niveau de migration');
        $this->assertSame($code, (int) $m[1][0],
            "install/gvv_init.sql est au niveau {$m[1][0]}, le code au niveau $code : "
            . 'lancez php bin/gvv_schema_initial.php et committez install/gvv_init.sql avec la migration.');
    }

    /**
     * Scénario: Un club neuf peut attribuer tous les rôles
     *   Étant donné un club créé à partir du schéma d'une installation neuve
     *   Quand son administrateur attribue des rôles aux membres
     *   Alors tous les rôles du club existent, y compris instructeur, mécanicien,
     *     responsable pédagogique, vols de découverte, sauvegarde et remorqueur
     *   Et chacun porte le même numéro que dans les clubs déjà en service
     *   Et chacun a un libellé traduit
     */
    public function testInitialSchema_HasAllRolesWithProductionIds()
    {
        $attendus = array(
            1 => 'user', 2 => 'auto_planchiste', 5 => 'planchiste', 6 => 'ca',
            7 => 'bureau', 8 => 'tresorier', 9 => 'super-tresorier', 10 => 'club-admin',
            11 => 'instructeur', 12 => 'mecano', 13 => 'rp', 14 => 'gestion_vd',
            15 => 'pilote_vd', 16 => 'backup_db', 17 => 'pilote_rem',
            18 => 'treuillard', 19 => 'eleve', 20 => 'emport_passager',
        );
        $schema = file_get_contents(dirname(__DIR__, 4) . '/install/gvv_init.sql');
        preg_match_all("/^INSERT INTO `types_roles` VALUES \((\d+),'([^']+)',.*,('[^']*'|NULL)\);$/m", $schema, $m);
        $roles = array_combine(array_map('intval', $m[1]), $m[2]);
        ksort($roles);
        $this->assertSame($attendus, $roles);
        $this->assertNotContains('NULL', $m[3], 'chaque rôle doit avoir une clé de traduction');
    }

    /**
     * Scénario: Un club neuf ne contient aucun compte de test
     *   Étant donné le schéma de départ d'une installation neuve ou d'un club ajouté
     *   Quand on l'examine
     *   Alors il ne contient aucun compte de connexion, ni rôle attribué, ni fiche de membre
     *   Et aucun compte client de membre
     *   Mais les comptes de test n'apparaissent qu'une fois créés explicitement
     */
    public function testInitialSchema_HasNoTestAccountNorMember()
    {
        $schema = file_get_contents(dirname(__DIR__, 4) . '/install/gvv_init.sql');
        foreach (array('users', 'user_roles_per_section', 'user_profile', 'use_new_authorization', 'membres') as $table) {
            $this->assertSame(0, preg_match_all("/^INSERT INTO `$table` /m", $schema),
                "install/gvv_init.sql ne doit contenir aucune ligne dans $table");
        }
        $this->assertSame(0, preg_match_all("/^INSERT INTO `comptes` VALUES \(\d+,'[^']*','[^']+','[^']*','411',/m", $schema),
            'install/gvv_init.sql ne doit contenir aucun compte client de membre');
    }
}
