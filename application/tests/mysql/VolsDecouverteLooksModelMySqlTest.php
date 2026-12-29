<?php

/**
 * @feature Vols de découverte
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL integration tests for Vols_decouverte_looks_model and
 * Vols_decouverte_look_sections_model (Lot 1 —
 * doc/plans/configuration_bons_vols_decouverte_plan.md).
 *
 * @see application/models/vols_decouverte_looks_model.php
 * @see application/models/vols_decouverte_look_sections_model.php
 */
class VolsDecouverteLooksModelMySqlTest extends TestCase
{
    private $CI;
    private $looks;
    private $look_sections;

    /** @var array Ids créés par les tests, nettoyés dans tearDown() */
    private $createdLookIds = array();

    /** @var array Date de modification de ces looks, à restaurer : id => date */
    private $preexistingUpdatedAt = array();

    /** @var int[] Ids des looks préexistants marqués is_default, à restaurer */
    private $preexistingDefaultIds = array();

    /** @var int|null Association section 1 → look préexistante, à restaurer */
    private $preexistingSection1LookId = null;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->database();
        $this->CI->load->model('vols_decouverte_looks_model');
        $this->CI->load->model('vols_decouverte_look_sections_model');
        $this->looks = $this->CI->vols_decouverte_looks_model;
        $this->look_sections = $this->CI->vols_decouverte_look_sections_model;

        // Ces tests supposent un environnement « vierge » (aucun look is_default,
        // aucune association pour la section 1). On mémorise l'état réel, on le
        // neutralise le temps du test, et tearDown() le restaure à l'identique
        // — les looks préexistants (ex. le look par défaut d'un club) ne sont
        // jamais supprimés ni modifiés durablement.
        foreach ($this->CI->db->query("SELECT id, updated_at FROM vols_decouverte_looks WHERE is_default = 1")->result_array() as $r) {
            $this->preexistingDefaultIds[] = (int) $r['id'];
            $this->preexistingUpdatedAt[(int) $r['id']] = $r['updated_at'];
        }
        $existing = $this->CI->db->query("SELECT look_id FROM vols_decouverte_look_sections WHERE section_id = 1")->row_array();
        $this->preexistingSection1LookId = $existing ? (int) $existing['look_id'] : null;

        $this->CI->db->query("UPDATE vols_decouverte_looks SET is_default = 0 WHERE is_default = 1");
        $this->CI->db->query("DELETE FROM vols_decouverte_look_sections WHERE section_id = 1");
    }

    protected function tearDown(): void
    {
        $this->CI->db->query("DELETE FROM vols_decouverte_look_sections WHERE section_id = 1");
        foreach ($this->createdLookIds as $id) {
            $this->CI->db->delete('vols_decouverte_looks', array('id' => $id));
        }
        $this->createdLookIds = array();

        // Restauration de l'état préexistant.
        // Date de modification remise aussi : le marquage la change
        foreach ($this->preexistingDefaultIds as $id) {
            $this->CI->db->query("UPDATE vols_decouverte_looks SET is_default = 1, updated_at = "
                . $this->CI->db->escape($this->preexistingUpdatedAt[$id]) . " WHERE id = " . (int) $id);
        }
        if ($this->preexistingSection1LookId !== null) {
            $this->CI->db->query(
                "INSERT INTO vols_decouverte_look_sections (section_id, look_id) VALUES (1, ?)",
                array($this->preexistingSection1LookId)
            );
        }
        $this->preexistingDefaultIds = array();
        $this->preexistingSection1LookId = null;
    }

    private function sampleLayout()
    {
        return array(
            'version' => 1,
            'recto' => array(
                'variable_fields' => array(),
                'static_fields' => array(),
                'qr_field' => array('enabled' => true, 'x' => 175, 'y' => 5, 'size' => 30),
            ),
            'verso' => array(
                'variable_fields' => array(
                    array('id' => 'numero', 'enabled' => true, 'x' => 5, 'y' => 5, 'font' => 'helvetica', 'bold' => true, 'size' => 10, 'color' => array(0, 0, 0), 'align' => 'L', 'width' => 60),
                ),
                'static_fields' => array(),
                'qr_field' => null,
            ),
        );
    }

    public function testModelInstantiation()
    {
        $this->assertEquals('vols_decouverte_looks', $this->looks->table);
        $this->assertEquals('vols_decouverte_look_sections', $this->look_sections->table);
    }

    /**
     * Scénario: Une présentation de bon peut être créée puis modifiée
     *   Étant donné une présentation de bon avec un nom et une disposition
     *   Quand on l'enregistre puis on déplace un champ
     *   Alors le nouveau nom et la nouvelle position sont conservés
     *   Et sa date de création est inchangée
     */
    public function testSaveLookCreateThenUpdateRoundtrip()
    {
        $layout = $this->sampleLayout();
        $id = $this->looks->save_look(null, 'Look de test', $layout, '/tmp/recto.png', '/tmp/verso.png');
        $this->assertNotFalse($id, 'save_look() should create a new look and return its id');
        $this->createdLookIds[] = $id;

        $row = $this->looks->get_by_id('id', $id);
        $this->assertEquals('Look de test', $row['nom']);
        $this->assertEquals($layout, json_decode($row['layout_json'], true));
        $this->assertNotEmpty($row['created_at'], 'created_at should be auto-injected');
        $this->assertNotEmpty($row['created_by'], 'created_by should be auto-injected');

        $layout['verso']['variable_fields'][0]['x'] = 42;
        $this->looks->save_look($id, 'Look de test modifié', $layout, '/tmp/recto.png', '/tmp/verso.png');

        $updated = $this->looks->get_by_id('id', $id);
        $this->assertEquals('Look de test modifié', $updated['nom']);
        $this->assertEquals(42, json_decode($updated['layout_json'], true)['verso']['variable_fields'][0]['x']);
        $this->assertEquals($row['created_at'], $updated['created_at'], 'created_at must not change on update');
    }

    /**
     * Scénario: Une disposition de bon enregistrée se retrouve à l'identique
     *   Étant donné une présentation de bon avec sa disposition
     *   Quand on l'enregistre puis on la relit
     *   Alors la disposition est identique
     */
    public function testGetLayoutDecodesJson()
    {
        $layout = $this->sampleLayout();
        $id = $this->looks->save_look(null, 'Look décodage', $layout);
        $this->createdLookIds[] = $id;

        $row = $this->looks->get_by_id('id', $id);
        $this->assertEquals($layout, $this->looks->get_layout($row));
    }

    /**
     * Scénario: Une présentation est fournie quand le club n'en a défini aucune
     *   Étant donné un club qui n'a créé aucune présentation de bon
     *   Quand on demande la présentation par défaut
     *   Alors une présentation complète, recto et verso, est disponible
     */
    public function testGetDefaultLookReturnsEmbeddedDefaultWhenNoneConfigured()
    {
        // Pas de garde-fou requis : environnement de test sans look is_default=1.
        $default = $this->looks->get_default_look();

        $this->assertNull($default['id'], 'Embedded default look must not be a persisted row');
        $decoded = json_decode($default['layout_json'], true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('recto', $decoded);
        $this->assertArrayHasKey('verso', $decoded);
    }

    /**
     * Scénario: Une seule présentation est celle par défaut
     *   Étant donné deux présentations de bon dont la première est celle par défaut
     *   Quand on choisit la seconde par défaut
     *   Alors la première ne l'est plus
     */
    public function testSetDefaultMarksExactlyOneLookAsDefault()
    {
        $idA = $this->looks->save_look(null, 'Look A', $this->sampleLayout());
        $idB = $this->looks->save_look(null, 'Look B', $this->sampleLayout());
        $this->createdLookIds[] = $idA;
        $this->createdLookIds[] = $idB;

        $this->looks->set_default($idA);
        $this->assertEquals(1, (int) $this->looks->get_by_id('id', $idA)['is_default']);
        $this->assertEquals(0, (int) $this->looks->get_by_id('id', $idB)['is_default']);

        $this->looks->set_default($idB);
        $this->assertEquals(0, (int) $this->looks->get_by_id('id', $idA)['is_default'], 'Only one look must be default at a time');
        $this->assertEquals(1, (int) $this->looks->get_by_id('id', $idB)['is_default']);

        $default = $this->looks->get_default_look();
        $this->assertEquals($idB, $default['id']);
    }

    /**
     * Scénario: Une section sans présentation propre utilise celle par défaut
     *   Étant donné une présentation par défaut et une section sans choix particulier
     *   Quand on demande la présentation de cette section
     *   Alors c'est la présentation par défaut
     */
    public function testGetLookForSectionFallsBackToDefaultWhenNoAssociation()
    {
        $idA = $this->looks->save_look(null, 'Look A', $this->sampleLayout());
        $this->createdLookIds[] = $idA;
        $this->looks->set_default($idA);

        $resolved = $this->looks->get_look_for_section(1);
        $this->assertEquals($idA, $resolved['id']);
    }

    /**
     * Scénario: La présentation propre à une section l'emporte sur celle par défaut
     *   Étant donné une section à laquelle une présentation est associée
     *   Quand on demande la présentation de cette section
     *   Alors c'est celle qui lui est associée
     */
    public function testGetLookForSectionUsesExplicitAssociationOverDefault()
    {
        $idDefault = $this->looks->save_look(null, 'Look par défaut', $this->sampleLayout());
        $idSpecific = $this->looks->save_look(null, 'Look section 1', $this->sampleLayout());
        $this->createdLookIds[] = $idDefault;
        $this->createdLookIds[] = $idSpecific;
        $this->looks->set_default($idDefault);

        $this->look_sections->assign(1, $idSpecific);

        $resolved = $this->looks->get_look_for_section(1);
        $this->assertEquals($idSpecific, $resolved['id'], 'An explicit section association must win over the default look');
    }

    /**
     * Scénario: Une section n'a qu'une présentation à la fois
     *   Étant donné une section à laquelle une présentation est associée
     *   Quand on lui en associe une autre
     *   Alors la nouvelle remplace l'ancienne
     */
    public function testAssignIsUpsertNotDuplicateInsert()
    {
        $idA = $this->looks->save_look(null, 'Look A', $this->sampleLayout());
        $idB = $this->looks->save_look(null, 'Look B', $this->sampleLayout());
        $this->createdLookIds[] = $idA;
        $this->createdLookIds[] = $idB;

        $this->look_sections->assign(1, $idA);
        $this->look_sections->assign(1, $idB);

        $this->assertEquals($idB, $this->look_sections->get_look_id_for_section(1));

        $count = $this->CI->db->query(
            "SELECT COUNT(*) as n FROM vols_decouverte_look_sections WHERE section_id = 1"
        )->row_array();
        $this->assertEquals(1, (int) $count['n'], 'assign() must upsert, never leave two rows for the same section');
    }

    /**
     * Scénario: L'association d'une présentation à une section peut être retirée
     *   Étant donné une section à laquelle une présentation est associée
     *   Quand on retire l'association
     *   Alors la section n'a plus de présentation propre
     */
    public function testClearRemovesAssociation()
    {
        $idA = $this->looks->save_look(null, 'Look A', $this->sampleLayout());
        $this->createdLookIds[] = $idA;
        $this->look_sections->assign(1, $idA);

        $this->look_sections->clear(1);

        $this->assertNull($this->look_sections->get_look_id_for_section(1));
    }
}
