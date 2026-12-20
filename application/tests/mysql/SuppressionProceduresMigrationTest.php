<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Pages statiques
 *
 * Migration 196 : retrait de la table des procédures, une fois reprises en
 * pages statiques. La table est remise dans l'état où le test l'a trouvée
 * (absente, ou présente avec ses lignes).
 */
class SuppressionProceduresMigrationTest extends TestCase
{
    private $CI;
    private $db;
    /** Lignes de la table avant le test, NULL si elle n'existait pas */
    private $avant = NULL;
    private $page_id = NULL;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->db = $this->CI->db;
        $this->CI->load->model('pages_model');
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/196_suppression_procedures.php';
        if ($this->db->table_exists('procedures')) {
            $this->avant = $this->db->get('procedures')->result_array();
        }
    }

    protected function tearDown(): void
    {
        if ($this->page_id) {
            $this->db->where('id', $this->page_id)->delete('pages');
        }
        $migration = new Migration_Suppression_procedures();
        if ($this->avant === NULL) {
            $this->db->query('DROP TABLE IF EXISTS `procedures`');
            return;
        }
        $migration->down();
        $this->db->query('DELETE FROM procedures');
        foreach ($this->avant as $ligne) {
            $this->db->insert('procedures', $ligne);
        }
    }

    /**
     * Scénario: Le retrait des procédures supprime leur table et garde les pages reprises
     *   Étant donné une procédure déjà reprise en page statique
     *   Quand le module des procédures est retiré
     *   Alors la table des procédures n'existe plus
     *   Mais la page reprise existe toujours et garde le lien vers son ancienne procédure
     *   Et retirer le module une seconde fois ne provoque pas d'erreur
     */
    public function testUp_SupprimeLaTableEtGardeLesPages()
    {
        $migration = new Migration_Suppression_procedures();
        $migration->down();
        $this->db->insert('procedures', array('name' => 'test_retrait_' . uniqid(),
            'title' => 'Procédure à retirer', 'status' => 'published'));
        $procedure_id = $this->db->insert_id();
        $this->page_id = $this->CI->pages_model->create(array(
            'slug' => 'test-retrait-' . uniqid(), 'titre' => 'Page reprise',
            'markdown' => 'Texte', 'etat' => 'brouillon', 'acces' => 'roles',
            'procedure_id' => $procedure_id,
        ));

        $this->assertTrue($migration->up());

        $this->assertFalse($this->db->table_exists('procedures'));
        $page = $this->CI->pages_model->get_by_procedure($procedure_id);
        $this->assertNotNull($page);
        $this->assertEquals($this->page_id, $page['id']);
        $this->assertTrue($migration->up());
    }

    /**
     * Scénario: Annuler le retrait recrée la table des procédures, vide
     *   Étant donné le module des procédures retiré
     *   Quand ce retrait est annulé
     *   Alors la table des procédures existe de nouveau, avec ses colonnes
     *   Mais elle est vide
     */
    public function testDown_RecreeLaTableVide()
    {
        $migration = new Migration_Suppression_procedures();
        $migration->down();
        $migration->up();

        $this->assertTrue($migration->down());

        $this->assertTrue($this->db->table_exists('procedures'));
        foreach (array('id', 'name', 'title', 'description', 'markdown_file',
            'section_id', 'status', 'version', 'created_by', 'created_at',
            'updated_by', 'updated_at') as $colonne) {
            $this->assertTrue($this->db->field_exists($colonne, 'procedures'),
                $colonne);
        }
        $this->assertSame(0, (int) $this->db->query(
            'SELECT COUNT(*) AS n FROM procedures')->row()->n);
    }
}
