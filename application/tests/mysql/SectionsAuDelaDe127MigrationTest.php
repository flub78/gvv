<?php

use PHPUnit\Framework\TestCase;

/**
 * Migration 193 : les colonnes qui désignent une section acceptent tout
 * identifiant de section, au-delà de 127.
 *
 * Le test laisse la base migrée, comme il l'a trouvée, et supprime les
 * lignes qu'il crée.
 *
 * @feature Sauvegarde et migrations
 */
class SectionsAuDelaDe127MigrationTest extends TestCase
{
    private $db;
    private $migration;
    private $compte_id;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/193_sections_au_dela_de_127.php';
        $this->migration = new Migration_Sections_au_dela_de_127();
        $this->assertTrue($this->migration->up());
    }

    protected function tearDown(): void
    {
        if ($this->compte_id) {
            $this->db->where('id', $this->compte_id)->delete('comptes');
        }
        $this->migration->up();
    }

    /** Définition des colonnes concernées : type, nullabilité, défaut, commentaire */
    private function definitions()
    {
        $defs = array();
        foreach (array_keys(Migration_Sections_au_dela_de_127::COLONNES) as $colonne) {
            list($table, $champ) = explode('.', $colonne);
            $defs[$colonne] = $this->db->query(
                "SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
                   FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                    AND COLUMN_NAME = ?", array($table, $champ))->row_array();
        }
        return $defs;
    }

    /** Compte de test rangé dans une section d'identifiant 200 */
    private function compte_section_200()
    {
        $this->db->insert('comptes', array(
            'nom' => 'Test section 200', 'codec' => '512', 'club' => 200,
            'actif' => 1, 'debit' => 0, 'credit' => 0, 'saisie_par' => 'phpunit'));
        $this->compte_id = (int) $this->db->insert_id();
        return $this->compte_id;
    }

    /**
     * Scénario: Une section créée tardivement peut recevoir des comptes
     *   Étant donné un club dont une section a un identifiant supérieur à 127
     *   Quand un compte est créé dans cette section
     *   Alors il est enregistré dans cette section
     */
    public function testUp_AcceptsSectionIdsAbove127()
    {
        foreach ($this->definitions() as $colonne => $def) {
            if ($def) {
                $this->assertSame('int(11)', $def['COLUMN_TYPE'], $colonne);
            }
        }
        $id = $this->compte_section_200();
        $this->assertSame('200', $this->db->get_where('comptes',
            array('id' => $id))->row()->club);
    }

    /**
     * Scénario: Le retour à la version précédente ne perd aucune section
     *   Étant donné un compte rangé dans une section d'identifiant supérieur à 127
     *   Quand on demande le retour à la version précédente
     *   Alors il est refusé
     *   Et le compte garde sa section
     */
    public function testDown_RefusedWhileASectionAbove127IsUsed()
    {
        $id = $this->compte_section_200();

        $this->assertFalse($this->migration->down());
        $this->assertSame('200', $this->db->get_where('comptes',
            array('id' => $id))->row()->club);
    }

    /**
     * Scénario: Aller-retour de la migration
     *   Étant donné une base à jour
     *   Quand on revient à la version précédente puis qu'on la remet à jour
     *   Alors les colonnes de section reprennent leur ancien type entre-temps
     *   Et retrouvent ensuite exactement leur définition
     */
    public function testDownThenUp_RestoresDefinitions()
    {
        $avant = $this->definitions();

        $this->assertTrue($this->migration->down());
        $this->assertStringStartsWith('tinyint',
            $this->definitions()['comptes.club']['COLUMN_TYPE']);

        $this->assertTrue($this->migration->up());
        $this->assertEquals($avant, $this->definitions());
    }
}
