<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * Filtre par période de soumission sur forms_admin/submissions/<id> :
 * Form_submissions_model::get_form_submissions() accepte des bornes
 * $date_from / $date_to (Y-m-d, inclusives) sur submitted_at, et le
 * contrôleur lit date_from/date_to en GET (dates mal formées ignorées).
 *
 * Harnais HTTP identique à FormsSubmissionEditTest.
 */
class FormsSubmissionsDateFilterTest extends TestCase
{
    /** @var RealDatabase */
    private $db;
    /** @var Form_submissions_model */
    private $model;
    private $form_id;
    private $ids = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $CI->load->model('form_submissions_model');
        $this->model = $CI->form_submissions_model;

        $ts = time() . '_' . rand(1000, 9999);
        $this->db->insert('forms', array(
            'code' => 'datefilter_test_' . $ts, 'title' => 'Date filter test',
            'public_slug' => 'datefilter-test-' . $ts, 'status' => 'published', 'club' => null,
        ));
        $this->form_id = $this->db->insert_id();
        $this->db->insert('form_pages', array(
            'form_id' => $this->form_id, 'page_number' => 1, 'title' => 'P1',
            'content_html' => '<input type="text" name="x">',
        ));

        // Trois soumissions à des dates franchement séparées.
        $this->ids['jan'] = $this->_submission('2021-01-10 09:00:00');
        $this->ids['jun'] = $this->_submission('2021-06-15 14:30:00');
        $this->ids['dec'] = $this->_submission('2021-12-28 18:45:00');
    }

    private function _submission($submitted_at)
    {
        $this->db->insert('form_submissions', array(
            'form_id' => $this->form_id, 'submission_uuid' => uniqid('sub_df_', true),
            'status' => 'submitted', 'submission_method' => 'online',
            'submitted_at' => $submitted_at,
            'created_at' => $submitted_at, 'updated_at' => $submitted_at,
        ));
        return (int) $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->db->where('form_id', $this->form_id)->delete('form_submissions');
        $this->db->where('form_id', $this->form_id)->delete('form_pages');
        $this->db->where('id', $this->form_id)->delete('forms');
    }

    private function ids_of($rows)
    {
        return array_map('intval', array_column($rows, 'id'));
    }

    // ---- modèle ----

    /**
     * Scénario: Sans dates, toutes les réponses sont présentées
     *   Étant donné un formulaire qui a reçu trois réponses dans l'année
     *   Quand on consulte les réponses sans choisir de dates
     *   Alors les trois réponses sont présentées
     */
    public function testNoBoundsReturnsEverything()
    {
        $rows = $this->model->get_form_submissions($this->form_id, 200, 0, array());
        $this->assertCount(3, $rows);
    }

    /**
     * Scénario: La date de début est comprise dans la période
     *   Étant donné des réponses reçues en janvier, le 15 juin et en décembre
     *   Quand on consulte les réponses à partir du 15 juin
     *   Alors celles de juin et de décembre sont présentées
     *   Mais pas celle de janvier
     */
    public function testDateFromIsInclusiveLowerBound()
    {
        $rows = $this->model->get_form_submissions($this->form_id, 200, 0, array(), '2021-06-15', null);
        $got = $this->ids_of($rows);
        $this->assertContains($this->ids['jun'], $got, 'la borne basse est inclusive (même jour)');
        $this->assertContains($this->ids['dec'], $got);
        $this->assertNotContains($this->ids['jan'], $got);
    }

    /**
     * Scénario: La date de fin est comprise dans la période
     *   Étant donné des réponses reçues en janvier, le 15 juin et en décembre
     *   Quand on consulte les réponses jusqu'au 15 juin
     *   Alors celles de janvier et de juin sont présentées, quelle que soit leur heure
     *   Mais pas celle de décembre
     */
    public function testDateToIsInclusiveUpperBound()
    {
        $rows = $this->model->get_form_submissions($this->form_id, 200, 0, array(), null, '2021-06-15');
        $got = $this->ids_of($rows);
        $this->assertContains($this->ids['jan'], $got);
        $this->assertContains($this->ids['jun'], $got, 'la borne haute est inclusive (même jour, heure quelconque)');
        $this->assertNotContains($this->ids['dec'], $got);
    }

    /**
     * Scénario: Une période limite les réponses à celles reçues entre ses deux dates
     *   Étant donné des réponses reçues en janvier, en juin et en décembre
     *   Quand on consulte les réponses reçues entre mars et septembre
     *   Alors seule celle de juin est présentée
     */
    public function testBothBoundsNarrowToTheRange()
    {
        $rows = $this->model->get_form_submissions($this->form_id, 200, 0, array(), '2021-03-01', '2021-09-30');
        $this->assertSame(array($this->ids['jun']), $this->ids_of($rows));
    }

    /**
     * Scénario: Une période sans réponse ne présente rien
     *   Étant donné un formulaire dont aucune réponse ne date de l'année suivante
     *   Quand on consulte les réponses de l'année suivante
     *   Alors aucune réponse n'est présentée
     */
    public function testEmptyRangeReturnsNothing()
    {
        $rows = $this->model->get_form_submissions($this->form_id, 200, 0, array(), '2022-01-01', '2022-12-31');
        $this->assertSame(array(), $rows);
    }

    // ---- rendu HTTP ----

    /**
     * Scénario: Un administrateur filtre la liste des réponses par dates
     *   Étant donné un formulaire qui a reçu des réponses en janvier, en juin et en décembre
     *   Quand un administrateur limite la liste à la période de mai à juillet
     *   Alors seule la réponse de juin est affichée
     *   Et les dates choisies restent affichées dans le filtre
     */
    public function testSubmissionsPageAppliesDateFilterFromGet()
    {
        $cookie = GvvTestHttp::login();
        $this->assertNotNull($cookie);

        $base = GvvTestHttp::base_url() . 'forms_admin/submissions/' . $this->form_id;

        $all = GvvTestHttp::get($base, $cookie)['body'];
        $this->assertStringContainsString('2021-01-10', $all);
        $this->assertStringContainsString('2021-12-28', $all);

        $filtered = GvvTestHttp::get($base . '?date_from=2021-05-01&date_to=2021-07-01', $cookie)['body'];
        $this->assertStringContainsString('2021-06-15', $filtered);
        $this->assertStringNotContainsString('2021-01-10', $filtered);
        $this->assertStringNotContainsString('2021-12-28', $filtered);
        // le champ conserve la valeur soumise
        $this->assertStringContainsString('value="2021-05-01"', $filtered);
    }

    /**
     * Scénario: Une date incompréhensible est ignorée
     *   Étant donné un formulaire qui a reçu des réponses
     *   Quand un administrateur filtre la liste avec une date invalide
     *   Alors toutes les réponses restent affichées
     */
    public function testMalformedDateIsIgnored()
    {
        $cookie = GvvTestHttp::login();
        $body = GvvTestHttp::get(
            GvvTestHttp::base_url() . 'forms_admin/submissions/' . $this->form_id . '?date_from=pas-une-date',
            $cookie
        )['body'];
        // pas de plantage, les 3 lignes restent visibles
        $this->assertStringContainsString('2021-01-10', $body);
        $this->assertStringContainsString('2021-12-28', $body);
    }

    // ---- harnais ----

}
