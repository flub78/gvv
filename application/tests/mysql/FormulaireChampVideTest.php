<?php

use PHPUnit\Framework\TestCase;

/**
 * Champs laissés vides dans un formulaire : ce qui est enregistré.
 *
 * Un champ facultatif laissé vide n'a pas de valeur (NULL). Un champ
 * obligatoire laissé vide garde sa saisie vide, que la validation refuse :
 * il n'est jamais remplacé par une absence de valeur.
 *
 * Bug d'origine : enregistrer une section sans ordre d'affichage (club
 * restauré) échouait, la chaîne vide étant refusée par MySQL en mode strict
 * (erreur 1366) ; on ne pouvait donc pas y activer l'activité planeur.
 *
 * @feature Sections
 */
class FormulaireChampVideTest extends TestCase
{
    private $CI;
    private $meta;

    protected function setUp(): void
    {
        $this->CI = get_instance();
        $this->CI->load->database();
        $this->CI->load->helper('validation');
        $this->meta = $this->CI->gvvmetadata;
    }

    protected function tearDown(): void
    {
        $this->CI->db->_trans_depth = 0;
        $this->CI->db->trans_rollback();
    }

    /**
     * Scénario: Un nombre facultatif laissé vide n'a pas de valeur
     *   Étant donné le formulaire d'une section
     *   Quand l'ordre d'affichage est laissé vide
     *   Alors la section n'a pas d'ordre d'affichage
     *   Mais un ordre saisi est conservé
     */
    public function testEmptyOptionalInteger_IsNull()
    {
        $this->assertNull($this->meta->post2database('sections', 'ordre_affichage', ''));
        $this->assertSame('3', $this->meta->post2database('sections', 'ordre_affichage', '3'));
    }

    /**
     * Scénario: Un petit nombre facultatif laissé vide n'a pas de valeur
     *   Étant donné le formulaire d'un avion
     *   Quand son nombre de places est laissé vide
     *   Alors l'avion n'a pas de nombre de places
     *   Mais un nombre saisi est conservé
     */
    public function testEmptyOptionalSmallInteger_IsNull()
    {
        $this->assertNull($this->meta->post2database('machinesa', 'macplaces', ''));
        $this->assertSame('2', $this->meta->post2database('machinesa', 'macplaces', '2'));
    }

    /**
     * Scénario: Une valeur obligatoire laissée vide n'est pas effacée
     *   Étant donné un bon de vol de découverte
     *   Quand sa date de vente et sa section sont laissées vides
     *   Alors elles ne deviennent pas une absence de valeur
     *   Mais une date de vol facultative laissée vide en devient une
     */
    public function testEmptyRequiredValues_AreNotTurnedIntoNull()
    {
        $this->assertSame('', $this->meta->post2database('vols_decouverte', 'club', ''));
        $this->assertSame('', $this->meta->post2database('vols_decouverte', 'date_vente', ''));
        $this->assertNull($this->meta->post2database('vols_decouverte', 'date_vol', ''));
    }

    /**
     * Scénario: Activer le planeur dans une section sans ordre d'affichage
     *   Étant donné une section qui n'a pas d'ordre d'affichage
     *   Quand son formulaire est enregistré avec l'activité planeur cochée
     *   Et l'ordre d'affichage laissé vide
     *   Alors la section est enregistrée
     *   Et elle gère les planeurs
     *   Et elle n'a toujours pas d'ordre d'affichage
     */
    public function testSaveSectionWithoutDisplayOrder_EnablesGliders()
    {
        $this->CI->db->trans_start();
        $this->CI->db->insert('sections', array(
            'nom' => 'Test ordre vide ' . uniqid(), 'ordre_affichage' => null,
            'gestion_planeurs' => 0));
        $id = (int) $this->CI->db->insert_id();

        $saisie = array('ordre_affichage' => '', 'gestion_planeurs' => '1');
        $data = array();
        foreach ($saisie as $champ => $valeur) {
            $data[$champ] = $this->meta->post2database('sections', $champ, $valeur);
        }
        // Requête écrite comme celle de l'application : la base simulée des
        // tests remplacerait elle-même une chaîne vide par NULL
        $valeurs = array();
        foreach ($data as $champ => $valeur) {
            $valeurs[] = "`$champ` = " . ($valeur === null
                ? 'NULL' : "'" . $this->CI->db->escape_str($valeur) . "'");
        }
        // Lève une exception si MySQL refuse une valeur (mode strict)
        $this->CI->db->query('UPDATE sections SET ' . implode(', ', $valeurs)
            . ' WHERE id = ' . $id);

        $row = $this->CI->db->get_where('sections', array('id' => $id))->row_array();
        $this->assertSame('1', (string) $row['gestion_planeurs']);
        $this->assertNull($row['ordre_affichage']);
    }
}
