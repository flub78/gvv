<?php

/**
 * @feature Newsletter
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests des modèles newsletter (P1).
 *
 * Couvre : newsletter_model (CRUD, états, transitions, retours de relecture),
 * newsletter_subscribers_model (abonnement, confirmation, désinscription,
 * envois), migration 181 (up/down).
 *
 * Toutes les données sont créées et supprimées par ce test.
 */
class NewsletterModelsTest extends TestCase
{
    /** @var CI_Controller */
    private $CI;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->database();
        $this->CI->load->model('newsletter_model');
        $this->CI->load->model('newsletter_subscribers_model');
        $this->_ensure_tables();
        $this->cleanup();
    }

    protected function tearDown(): void
    {
        $this->cleanup();
    }

    private function _ensure_tables(): void
    {
        if (!$this->CI->db->table_exists('newsletters')) {
            if (!class_exists('CI_Migration')) {
                require_once BASEPATH . 'libraries/Migration.php';
            }
            if (!class_exists('Migration_Newsletter')) {
                require_once APPPATH . 'migrations/181_newsletter.php';
            }
            (new Migration_Newsletter())->up();
        }
    }

    private function cleanup(): void
    {
        if ($this->CI->db->table_exists('newsletter_subscribers')) {
            $this->CI->db->query("DELETE FROM newsletter_subscribers WHERE email LIKE 'zztest_newsletter_%@example.invalid'");
        }
        if ($this->CI->db->table_exists('newsletters')) {
            $this->CI->db->query("DELETE FROM newsletters WHERE title LIKE 'ZZTest %'");
        }
    }

    // -------------------------------------------------------------------------
    // newsletter_model
    // -------------------------------------------------------------------------

    /**
     * Scénario: Créer une édition de newsletter
     *   Étant donné une période sans newsletter
     *   Quand on crée une édition avec un titre et une période
     *   Alors l'édition est enregistrée
     */
    public function test_create_returns_id(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Newsletter',
            'period_start' => '2026-01-01',
            'period_end'   => '2026-01-31',
        ));
        $this->assertNotFalse($id);
        $this->assertGreaterThan(0, $id);
    }

    /**
     * Scénario: Une nouvelle édition est un brouillon
     *   Étant donné une édition qui vient d'être créée
     *   Quand on la consulte
     *   Alors elle a le titre choisi et l'état de brouillon
     *   Et elle n'a encore fait l'objet d'aucune relecture
     */
    public function test_get_returns_newsletter(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Get',
            'period_start' => '2026-02-01',
            'period_end'   => '2026-02-28',
        ));
        $nl = $this->CI->newsletter_model->get($id);
        $this->assertSame('ZZTest Get', $nl['title']);
        $this->assertSame('draft', $nl['status']);
        $this->assertSame(0, (int) $nl['review_iteration']);
    }

    /**
     * Scénario: Mettre un brouillon en relecture
     *   Étant donné une édition à l'état de brouillon
     *   Quand on la met en relecture
     *   Alors elle passe à l'état de relecture
     *   Et son premier tour de relecture commence
     */
    public function test_transition_draft_to_reviewing(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Transition',
            'period_start' => '2026-03-01',
            'period_end'   => '2026-03-31',
        ));
        $ok = $this->CI->newsletter_model->transition($id, 'reviewing');
        $this->assertTrue($ok);
        $nl = $this->CI->newsletter_model->get($id);
        $this->assertSame('reviewing', $nl['status']);
        $this->assertSame(1, (int) $nl['review_iteration']);
    }

    /**
     * Scénario: Chaque mise en relecture ouvre un nouveau tour
     *   Étant donné une édition déjà mise en relecture une fois
     *   Quand on la remet en relecture
     *   Alors elle en est à son deuxième tour de relecture
     */
    public function test_transition_increments_iteration_on_second_review(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Iter',
            'period_start' => '2026-04-01',
            'period_end'   => '2026-04-30',
        ));
        $this->CI->newsletter_model->transition($id, 'reviewing');
        $this->CI->newsletter_model->transition($id, 'reviewing');
        $nl = $this->CI->newsletter_model->get($id);
        $this->assertSame(2, (int) $nl['review_iteration']);
    }

    /**
     * Scénario: Un brouillon ne passe pas en validation sans relecture
     *   Étant donné une édition à l'état de brouillon
     *   Quand on veut la passer directement en validation
     *   Alors le changement est refusé
     */
    public function test_transition_invalid_sequence_returns_false(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Invalid',
            'period_start' => '2026-05-01',
            'period_end'   => '2026-05-31',
        ));
        // draft → validating est interdit
        $ok = $this->CI->newsletter_model->transition($id, 'validating');
        $this->assertFalse($ok);
    }

    /**
     * Scénario: Une édition suit toutes les étapes jusqu'à la publication
     *   Étant donné une édition à l'état de brouillon
     *   Quand elle est relue, mise en validation, approuvée puis publiée
     *   Alors elle est à l'état publié
     *   Et sa date de publication est enregistrée
     */
    public function test_full_workflow(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Full',
            'period_start' => '2026-06-01',
            'period_end'   => '2026-06-30',
        ));
        $this->CI->newsletter_model->transition($id, 'reviewing');
        $this->CI->newsletter_model->transition($id, 'validating');
        $this->CI->newsletter_model->transition($id, 'approved');
        $this->CI->newsletter_model->update($id, array('pdf_path' => '/tmp/zztest.pdf'));
        $ok = $this->CI->newsletter_model->transition($id, 'published');
        $this->assertTrue($ok);
        $nl = $this->CI->newsletter_model->get($id);
        $this->assertSame('published', $nl['status']);
        $this->assertNotNull($nl['published_at']);
    }

    /**
     * Scénario: Enregistrer la remarque d'un relecteur
     *   Étant donné une édition en relecture
     *   Quand un relecteur envoie une remarque
     *   Alors la remarque est enregistrée avec l'édition
     */
    public function test_add_review_and_get_reviews(): void
    {
        $id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Review',
            'period_start' => '2026-07-01',
            'period_end'   => '2026-07-31',
        ));
        $this->CI->newsletter_model->transition($id, 'reviewing');
        $rid = $this->CI->newsletter_model->add_review($id, array(
            'reviewer_email' => 'zztest@example.invalid',
            'content'        => 'Super newsletter !',
            'submitted_via'  => 'gvv',
        ));
        $this->assertNotFalse($rid);
        $reviews = $this->CI->newsletter_model->get_reviews($id);
        $this->assertCount(1, $reviews);
        $this->assertSame('Super newsletter !', $reviews[0]['content']);
    }

    /**
     * Scénario: Seules les newsletters publiées figurent dans l'archive
     *   Étant donné une newsletter publiée et une autre à l'état de brouillon
     *   Quand on consulte les newsletters publiées
     *   Alors la première y figure
     *   Mais pas le brouillon
     */
    public function test_get_published_returns_only_published(): void
    {
        $id1 = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Published',
            'period_start' => '2026-08-01',
            'period_end'   => '2026-08-31',
        ));
        $this->CI->newsletter_model->transition($id1, 'reviewing');
        $this->CI->newsletter_model->transition($id1, 'validating');
        $this->CI->newsletter_model->transition($id1, 'approved');
        $this->CI->newsletter_model->transition($id1, 'published');

        $id2 = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Draft',
            'period_start' => '2026-09-01',
            'period_end'   => '2026-09-30',
        ));

        $published = $this->CI->newsletter_model->get_published();
        $ids = array_column($published, 'id');
        $this->assertContains((string) $id1, $ids);
        $this->assertNotContains((string) $id2, $ids);
    }

    /**
     * Scénario: Supprimer une édition supprime aussi ses remarques
     *   Étant donné un brouillon et une newsletter publiée qui a reçu une remarque
     *   Quand on supprime les deux éditions
     *   Alors elles n'existent plus, ni la remarque
     *   Et supprimer une seconde fois la même édition est refusé
     */
    public function test_delete_any_status_with_cascade(): void
    {
        $m = $this->CI->newsletter_model;
        $draft = $m->create(array('title' => 'ZZTest Delete draft', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31'));
        $pub = $m->create(array('title' => 'ZZTest Delete published', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31'));
        $m->transition($pub, 'approved');
        $m->transition($pub, 'published');
        $m->add_review($pub, array('reviewer_email' => 'zztest_del@example.invalid', 'content' => 'remarque'));

        $this->assertTrue($m->delete($pub));
        $this->assertEmpty($m->get($pub));
        $this->assertSame(array(), $m->get_reviews($pub), 'remarques supprimées en cascade');
        $this->assertTrue($m->delete($draft));
        $this->assertFalse($m->delete($draft), 'une édition déjà supprimée');
    }

    // -------------------------------------------------------------------------
    // newsletter_subscribers_model
    // -------------------------------------------------------------------------

    /**
     * Scénario: Une demande d'abonnement doit être confirmée
     *   Étant donné une personne qui n'est pas abonnée
     *   Quand une personne demande à s'abonner à la newsletter
     *   Alors un moyen de confirmer sa demande lui est attribué
     */
    public function test_subscribe_returns_token(): void
    {
        $result = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_a@example.invalid',
            'first_name' => 'Alice',
            'last_name'  => 'Test',
        ));
        $this->assertIsArray($result);
        $this->assertArrayHasKey('confirmation_token', $result);
        $this->assertNotEmpty($result['confirmation_token']);
    }

    /**
     * Scénario: Confirmer son abonnement
     *   Étant donné une personne qui a demandé son abonnement
     *   Quand elle confirme sa demande
     *   Alors son abonnement est actif
     *   Et le lien de confirmation n'est plus valable
     */
    public function test_confirm_activates_subscriber(): void
    {
        $result = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_b@example.invalid',
            'first_name' => 'Bob',
            'last_name'  => 'Test',
        ));
        $ok = $this->CI->newsletter_subscribers_model->confirm($result['confirmation_token']);
        $this->assertTrue($ok);
        $sub = $this->CI->newsletter_subscribers_model->get_by_email('zztest_newsletter_b@example.invalid');
        $this->assertSame(1, (int) $sub['confirmed']);
        $this->assertNull($sub['confirmation_token']);
    }

    /**
     * Scénario: Une personne déjà abonnée ne peut pas s'abonner de nouveau
     *   Étant donné une personne dont l'abonnement est confirmé
     *   Quand elle demande de nouveau à s'abonner
     *   Alors la demande est refusée
     */
    public function test_subscribe_twice_returns_false_when_confirmed(): void
    {
        $result = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_c@example.invalid',
            'first_name' => 'Carol',
            'last_name'  => 'Test',
        ));
        $this->CI->newsletter_subscribers_model->confirm($result['confirmation_token']);
        $result2 = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_c@example.invalid',
            'first_name' => 'Carol',
            'last_name'  => 'Test',
        ));
        $this->assertFalse($result2);
    }

    /**
     * Scénario: Se désabonner de la newsletter
     *   Étant donné une personne abonnée
     *   Quand elle utilise son lien de désinscription
     *   Alors sa désinscription est enregistrée avec sa date
     */
    public function test_unsubscribe_by_token(): void
    {
        $result = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_d@example.invalid',
            'first_name' => 'Dave',
            'last_name'  => 'Test',
        ));
        $this->CI->newsletter_subscribers_model->confirm($result['confirmation_token']);
        $sub = $this->CI->newsletter_subscribers_model->get_by_email('zztest_newsletter_d@example.invalid');
        $ok  = $this->CI->newsletter_subscribers_model->unsubscribe_by_token($sub['unsubscribe_token']);
        $this->assertTrue($ok);
        $sub2 = $this->CI->newsletter_subscribers_model->get($sub['id']);
        $this->assertNotNull($sub2['unsubscribed_at']);
    }

    /**
     * Scénario: Seuls les abonnés confirmés reçoivent la newsletter
     *   Étant donné une personne qui a confirmé son abonnement et une autre qui ne l'a pas fait
     *   Quand on cherche les abonnés actifs
     *   Alors la première en fait partie
     *   Mais pas la seconde
     */
    public function test_get_active_returns_only_confirmed_and_subscribed(): void
    {
        // Abonné confirmé
        $r1 = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_e@example.invalid',
            'first_name' => 'Eve',
            'last_name'  => 'Test',
        ));
        $this->CI->newsletter_subscribers_model->confirm($r1['confirmation_token']);

        // Abonné non confirmé
        $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_f@example.invalid',
            'first_name' => 'Frank',
            'last_name'  => 'Test',
        ));

        $active = $this->CI->newsletter_subscribers_model->get_active();
        $emails = array_column($active, 'email');
        $this->assertContains('zztest_newsletter_e@example.invalid', $emails);
        $this->assertNotContains('zztest_newsletter_f@example.invalid', $emails);
    }

    /**
     * Scénario: L'envoi d'un numéro à un abonné est retenu
     *   Étant donné un abonné qui n'a pas reçu un numéro
     *   Quand ce numéro lui est envoyé
     *   Alors il est ensuite reconnu comme l'ayant déjà reçu
     */
    public function test_record_sending_and_already_sent(): void
    {
        $nl_id = $this->CI->newsletter_model->create(array(
            'title'        => 'ZZTest Sending',
            'period_start' => '2026-10-01',
            'period_end'   => '2026-10-31',
        ));
        $r = $this->CI->newsletter_subscribers_model->subscribe(array(
            'email'      => 'zztest_newsletter_g@example.invalid',
            'first_name' => 'Grace',
            'last_name'  => 'Test',
        ));
        $this->CI->newsletter_subscribers_model->confirm($r['confirmation_token']);
        $sub = $this->CI->newsletter_subscribers_model->get_by_email('zztest_newsletter_g@example.invalid');

        $this->assertFalse($this->CI->newsletter_subscribers_model->already_sent($nl_id, $sub['id']));
        $this->CI->newsletter_subscribers_model->record_sending($nl_id, $sub['id']);
        $this->assertTrue($this->CI->newsletter_subscribers_model->already_sent($nl_id, $sub['id']));
    }

    /**
     * Scénario: Reprendre l'envoi d'un numéro pour les seuls abonnés non servis
     *   Étant donné un numéro et trois abonnés, dont un déjà servi et un inscrit après la publication
     *   Quand on cherche à qui le numéro reste à envoyer
     *   Alors l'abonné déjà servi n'est pas retenu
     *   Et l'abonné inscrit après la publication est écarté si l'on tient compte de la date de publication
     */
    public function test_get_not_sent_skips_reached_and_later_subscribers(): void
    {
        $nl_id = $this->CI->newsletter_model->create(array(
            'title' => 'ZZTest Not sent', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
        ));
        $subs = array();
        foreach (array('h', 'i', 'j') as $k) {
            $r = $this->CI->newsletter_subscribers_model->subscribe(array(
                'email' => "zztest_newsletter_$k@example.invalid", 'first_name' => 'T', 'last_name' => strtoupper($k),
            ));
            $this->CI->newsletter_subscribers_model->confirm($r['confirmation_token']);
            $subs[$k] = $this->CI->newsletter_subscribers_model->get_by_email("zztest_newsletter_$k@example.invalid");
        }
        // h déjà atteint ; j abonné après la publication
        $this->CI->newsletter_subscribers_model->record_sending($nl_id, $subs['h']['id']);
        $this->CI->db->where('id', $subs['j']['id'])->update('newsletter_subscribers', array('confirmed_at' => '2026-11-15 10:00:00'));
        $this->CI->db->where('id', $subs['h']['id'])->update('newsletter_subscribers', array('confirmed_at' => '2026-10-01 10:00:00'));
        $this->CI->db->where('id', $subs['i']['id'])->update('newsletter_subscribers', array('confirmed_at' => '2026-10-01 10:00:00'));

        $emails = function ($rows) {
            return array_values(array_filter(array_column($rows, 'email'), function ($e) { return strpos($e, 'zztest_newsletter_') === 0; }));
        };
        $this->assertSame(array('zztest_newsletter_i@example.invalid', 'zztest_newsletter_j@example.invalid'),
            $emails($this->CI->newsletter_subscribers_model->get_not_sent($nl_id)));
        $this->assertSame(array('zztest_newsletter_i@example.invalid'),
            $emails($this->CI->newsletter_subscribers_model->get_not_sent($nl_id, '2026-11-01 09:00:00')));
    }
}
