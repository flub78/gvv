<?php
/**
 * Contrôle de la date de gel lors de la modification d'une écriture :
 * - une écriture d'une période clôturée ne peut pas en être extraite ;
 * - une écriture ne peut pas être déplacée dans une période clôturée ;
 * - une écriture postérieure à la date de gel reste modifiable.
 *
 * La date de gel et les écritures de test sont créées dans une transaction
 * annulée en fin de test : la base n'est pas modifiée.
 *
 * @feature Comptabilité
 */

require_once(__DIR__ . '/TransactionalTestCase.php');

class EcritureUpdateFreezeDateTest extends TransactionalTestCase {

    const FREEZE_DATE = '2099-06-30';

    private $section_id;
    private $closed_id;
    private $open_id;
    private $frozen_id;

    protected function setUp(): void {
        parent::setUp();
        $this->CI->load->model('ecritures_model');
        $this->CI->load->model('clotures_model');

        $this->section_id = GvvTestClub::premiere_section($this->CI->db);
        if (!$this->section_id) {
            $this->markTestSkipped('Aucune section en base');
        }

        $comptes = $this->CI->db->select('id')->from('comptes')->where('club', $this->section_id)
            ->limit(2)->get()->result_array();
        if (count($comptes) < 2) {
            $this->markTestSkipped("Pas assez de comptes dans la section {$this->section_id}");
        }

        // Date de gel postérieure à toute clôture réelle : elle devient la date de gel de la section
        $this->CI->db->insert('clotures', [
            'section' => $this->section_id,
            'date' => self::FREEZE_DATE,
            'description' => 'PHPUnit EcritureUpdateFreezeDateTest',
        ]);

        $this->closed_id = $this->insert_ecriture('2099-06-01', $comptes);
        $this->open_id = $this->insert_ecriture('2099-07-15', $comptes);
        $this->frozen_id = $this->insert_ecriture('2099-07-15', $comptes, 1);
    }

    private function insert_ecriture($date_op, $comptes, $gel = 0) {
        $this->CI->db->insert('ecritures', [
            'annee_exercise' => 2099,
            'date_creation' => date('Y-m-d'),
            'date_op' => $date_op,
            'compte1' => $comptes[0]['id'],
            'compte2' => $comptes[1]['id'],
            'montant' => 1.00,
            'description' => 'PHPUnit date de gel',
            'saisie_par' => 'phpunit',
            'gel' => $gel,
            'club' => $this->section_id,
        ]);
        return $this->CI->db->insert_id();
    }

    public function test_freeze_date_is_the_test_one() {
        $this->assertSame(self::FREEZE_DATE, $this->CI->clotures_model->freeze_date(false, $this->section_id));
    }

    // --- Cas acceptés ---

    /**
     * Scénario: Une écriture de la période ouverte peut être reportée
     *   Étant donné une écriture postérieure à la clôture
     *   Quand on la déplace à une date plus tardive
     *   Alors la modification est acceptée
     */
    public function test_accepts_moving_open_entry_to_later_date() {
        $this->assertSame('', $this->CI->ecritures_model->update_freeze_date_violation($this->open_id, '2099-08-01'));
    }

    /**
     * Scénario: Une écriture peut être placée au lendemain de la clôture
     *   Étant donné une écriture postérieure à la clôture
     *   Quand on la déplace au lendemain de la date de clôture
     *   Alors la modification est acceptée
     */
    public function test_accepts_moving_open_entry_to_day_after_freeze_date() {
        $this->assertSame('', $this->CI->ecritures_model->update_freeze_date_violation($this->open_id, '2099-07-01'));
    }

    /**
     * Scénario: Une écriture de la période ouverte peut être modifiée sans changer de date
     *   Étant donné une écriture postérieure à la clôture
     *   Quand on la modifie en gardant sa date
     *   Alors la modification est acceptée
     */
    public function test_accepts_open_entry_with_unchanged_date() {
        $this->assertSame('', $this->CI->ecritures_model->update_freeze_date_violation($this->open_id, '2099-07-15'));
    }

    /**
     * Scénario: Sans clôture, toute date est acceptée
     *   Étant donné une section sans date de clôture
     *   Quand on change la date d'une écriture
     *   Alors la modification est acceptée
     */
    public function test_accepts_anything_without_freeze_date() {
        $this->assertSame('', Ecritures_model::freeze_date_update_violation('', '2020-01-01', '2020-02-01'));
    }

    // --- Cas rejetés : extraction d'une écriture clôturée ---

    /**
     * Scénario: Une écriture clôturée ne peut pas être sortie de la période clôturée
     *   Étant donné une écriture antérieure à la clôture
     *   Quand on la déplace après la date de clôture
     *   Alors la modification est refusée car l'écriture est clôturée
     */
    public function test_rejects_extracting_closed_entry_after_freeze_date() {
        $this->assertSame('previous_before_freeze_date',
            $this->CI->ecritures_model->update_freeze_date_violation($this->closed_id, '2099-08-01'));
    }

    /**
     * Scénario: Une écriture clôturée ne peut pas être modifiée
     *   Étant donné une écriture antérieure à la clôture
     *   Quand on la modifie en gardant sa date
     *   Alors la modification est refusée car l'écriture est clôturée
     */
    public function test_rejects_modifying_closed_entry_without_changing_date() {
        $this->assertSame('previous_before_freeze_date',
            $this->CI->ecritures_model->update_freeze_date_violation($this->closed_id, '2099-06-01'));
    }

    /**
     * Scénario: Une écriture datée du jour de la clôture est clôturée
     *   Étant donné une écriture à la date même de la clôture
     *   Quand on la déplace à une date plus tardive
     *   Alors la modification est refusée car l'écriture est clôturée
     */
    public function test_rejects_entry_dated_on_freeze_date() {
        $this->assertSame('previous_before_freeze_date',
            Ecritures_model::freeze_date_update_violation(self::FREEZE_DATE, self::FREEZE_DATE, '2099-08-01'));
    }

    // --- Cas rejetés : insertion dans une période clôturée ---

    /**
     * Scénario: Une écriture ne peut pas être déplacée avant la clôture
     *   Étant donné une écriture postérieure à la clôture
     *   Quand on la déplace avant la date de clôture
     *   Alors la modification est refusée car la nouvelle date est clôturée
     */
    public function test_rejects_moving_open_entry_before_freeze_date() {
        $this->assertSame('new_before_freeze_date',
            $this->CI->ecritures_model->update_freeze_date_violation($this->open_id, '2099-06-15'));
    }

    /**
     * Scénario: Une écriture ne peut pas être déplacée au jour de la clôture
     *   Étant donné une écriture postérieure à la clôture
     *   Quand on la déplace à la date même de la clôture
     *   Alors la modification est refusée car la nouvelle date est clôturée
     */
    public function test_rejects_moving_open_entry_on_freeze_date() {
        $this->assertSame('new_before_freeze_date',
            $this->CI->ecritures_model->update_freeze_date_violation($this->open_id, self::FREEZE_DATE));
    }

    // --- Cas rejetés : écriture gelée ---

    /**
     * Scénario: Une écriture gelée ne peut pas être modifiée, même en période ouverte
     *   Étant donné une écriture gelée postérieure à la clôture
     *   Quand on change sa date
     *   Alors la modification est refusée car l'écriture est gelée
     */
    public function test_rejects_frozen_entry_even_in_open_period() {
        // change_ecriture() annulerait les soldes avant que update_ecriture() refuse l'écriture gelée
        $this->assertSame('entry_frozen',
            $this->CI->ecritures_model->update_freeze_date_violation($this->frozen_id, '2099-08-01'));
    }

    /**
     * Scénario: Le refus rappelle la date de clôture de la section
     *   Étant donné une écriture antérieure à la clôture de sa section
     *   Quand sa modification est refusée
     *   Alors la date de clôture de cette section est indiquée
     */
    public function test_returns_the_freeze_date_of_the_entry_section() {
        $freeze_date = null;
        $this->CI->ecritures_model->update_freeze_date_violation($this->closed_id, '2099-08-01', $freeze_date);
        $this->assertSame(self::FREEZE_DATE, $freeze_date);
    }

    // --- Règle commune (Clotures_model) ---

    /**
     * Scénario: Le jour de la clôture fait partie de la période clôturée
     *   Étant donné une section clôturée au 30 juin
     *   Quand on vérifie des dates autour de la clôture
     *   Alors le 30 juin est clôturé et le 1er juillet ne l'est pas
     *   Et sans date de clôture, aucune date n'est clôturée
     */
    public function test_shared_rule_accepts_both_date_formats() {
        $this->assertTrue(Clotures_model::date_is_closed('30/06/2099', self::FREEZE_DATE));
        $this->assertTrue(Clotures_model::date_is_closed('1/6/2099', self::FREEZE_DATE));
        $this->assertFalse(Clotures_model::date_is_closed('01/07/2099', self::FREEZE_DATE));
        $this->assertFalse(Clotures_model::date_is_closed('2099-06-15', ''));
        $this->assertFalse(Clotures_model::date_is_closed('n/a', self::FREEZE_DATE));
        $this->assertTrue($this->CI->clotures_model->is_closed('2099-06-30', $this->section_id));
        $this->assertFalse($this->CI->clotures_model->is_closed('2099-07-01', $this->section_id));
    }

    // --- Cas rejetés : données invalides ---

    /**
     * Scénario: Une écriture inexistante ne peut pas être modifiée
     *   Étant donné une écriture qui n'existe pas
     *   Quand on tente de changer sa date
     *   Alors la modification est refusée car l'écriture est introuvable
     */
    public function test_rejects_unknown_entry() {
        $this->assertSame('entry_not_found', $this->CI->ecritures_model->update_freeze_date_violation(-1, '2099-08-01'));
    }

    /**
     * Scénario: Une date illisible est refusée
     *   Étant donné une écriture de la période ouverte
     *   Quand on lui donne une date dans un format inconnu
     *   Alors la modification est refusée car la date est invalide
     */
    public function test_rejects_unknown_date_format() {
        $this->assertSame('invalid_date_format',
            Ecritures_model::freeze_date_update_violation(self::FREEZE_DATE, '2099-07-15', '2099/08/01'));
    }
}
