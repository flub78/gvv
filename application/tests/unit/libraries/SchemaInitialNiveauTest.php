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
}
