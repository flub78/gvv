<?php

/**
 * @feature Messages du jour
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL integration tests for the Messages du jour (MOTD) models.
 *
 * Covers CRUD, target resolution (all/list/user), active message
 * visibility (period, priority sort), replies and user actions
 * (hide, hide all, acknowledge, prefs).
 *
 * @package tests
 * @see application/models/motd_model.php
 * @see application/models/motd_replies_model.php
 * @see application/models/motd_user_state_model.php
 * @see application/models/motd_user_prefs_model.php
 */
class MotdModelTest extends TestCase
{
    protected $CI;
    protected $db;
    protected $motd_model;
    protected $motd_replies_model;
    protected $motd_user_state_model;
    protected $motd_user_prefs_model;
    protected $email_lists_model;

    protected $pilot_a;
    protected $pilot_b;
    protected $test_user_id;

    protected $test_message_ids = array();
    protected $test_reply_ids = array();
    protected $test_list_ids = array();

    protected function setUp(): void
    {
        $this->CI =& get_instance();
        $this->db = $this->CI->db;

        $this->CI->load->model('motd_model');
        $this->CI->load->model('motd_replies_model');
        $this->CI->load->model('motd_user_state_model');
        $this->CI->load->model('motd_user_prefs_model');
        $this->CI->load->model('email_lists_model');

        $this->motd_model = $this->CI->motd_model;
        $this->motd_replies_model = $this->CI->motd_replies_model;
        $this->motd_user_state_model = $this->CI->motd_user_state_model;
        $this->motd_user_prefs_model = $this->CI->motd_user_prefs_model;
        $this->email_lists_model = $this->CI->email_lists_model;

        $pilots = $this->db->query("SELECT mlogin FROM membres LIMIT 2")->result_array();
        if (count($pilots) < 2) {
            $this->markTestSkipped('Need at least 2 members in database for MOTD tests');
        }
        $this->pilot_a = $pilots[0]['mlogin'];
        $this->pilot_b = $pilots[1]['mlogin'];

        $user = $this->db->query("SELECT id FROM users LIMIT 1")->row_array();
        $this->test_user_id = $user ? $user['id'] : 1;

        $this->cleanupTestData();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
    }

    private function cleanupTestData()
    {
        foreach ($this->test_reply_ids as $id) {
            $this->db->delete('motd_replies', array('id' => $id));
        }
        $this->test_reply_ids = array();

        foreach ($this->test_message_ids as $id) {
            $this->db->delete('motd_user_message_state', array('message_id' => $id));
            $this->db->delete('motd_replies', array('message_id' => $id));
            $this->db->delete('motd_messages', array('id' => $id));
        }
        $this->test_message_ids = array();

        foreach ($this->test_list_ids as $id) {
            $this->email_lists_model->delete_list($id);
        }
        $this->test_list_ids = array();

        $this->db->delete('motd_user_prefs', array('user_login' => $this->pilot_a));
        $this->db->delete('motd_user_prefs', array('user_login' => $this->pilot_b));
        $this->db->query("DELETE FROM email_lists WHERE name LIKE 'TEST_motd_%'");
    }

    private function base_message($overrides = array())
    {
        return array_merge(array(
            'title' => 'Test message',
            'content' => 'Contenu de test',
            'level' => 'info',
            'start_date' => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'end_date' => date('Y-m-d H:i:s', strtotime('+1 hour')),
            'target_type' => 'all',
            'created_by' => $this->pilot_a,
            'updated_by' => $this->pilot_a,
        ), $overrides);
    }

    // ==================== CRUD ====================

    /**
     * Scénario: Créer un message destiné à tous les membres
     *   Étant donné un administrateur
     *   Quand il crée un message du jour pour tout le monde
     *   Alors le message est enregistré avec son titre
     *   Et il est destiné à tous et signalé comme venant d'un administrateur
     */
    public function testCreateMessage_TargetAll()
    {
        $id = $this->motd_model->create_message($this->base_message());
        $this->assertNotFalse($id);
        $this->test_message_ids[] = $id;

        $message = $this->motd_model->get_message($id);
        $this->assertEquals('Test message', $message['title']);
        $this->assertEquals('all', $message['target_type']);
        $this->assertEquals('admin', $message['origin']);
    }

    /**
     * Scénario: Un administrateur qui n'est pas membre du club peut créer un message
     *   Étant donné un administrateur sans fiche de membre
     *   Quand il crée un message du jour
     *   Alors le message est enregistré à son nom
     */
    public function testCreateMessage_CreatedByNonMemberAdmin()
    {
        // Regression test: an admin account with no matching membres row
        // (e.g. legacy DX_Auth admins like "testadmin") must still be able
        // to create a message - created_by/updated_by have no FK to membres
        // (see migration 143 comment).
        $id = $this->motd_model->create_message($this->base_message(array(
            'created_by' => 'no_membres_row_admin_xyz',
            'updated_by' => 'no_membres_row_admin_xyz',
        )));
        $this->assertNotFalse($id);
        $this->test_message_ids[] = $id;

        $message = $this->motd_model->get_message($id);
        $this->assertEquals('no_membres_row_admin_xyz', $message['created_by']);
    }

    /**
     * Scénario: Créer un message destiné à un seul membre
     *   Étant donné un membre du club
     *   Quand un administrateur crée un message du jour pour ce membre
     *   Alors le message est enregistré
     */
    public function testCreateMessage_TargetUser_Valid()
    {
        $id = $this->motd_model->create_message($this->base_message(array(
            'target_type' => 'user',
            'target_user_login' => $this->pilot_b,
        )));
        $this->assertNotFalse($id);
        $this->test_message_ids[] = $id;
    }

    /**
     * Scénario: Un message destiné à une personne inconnue est refusé
     *   Étant donné un administrateur
     *   Quand il crée un message du jour pour un destinataire qui n'existe pas
     *   Alors le message est refusé
     */
    public function testCreateMessage_TargetUser_UnknownLogin_Rejected()
    {
        $id = $this->motd_model->create_message($this->base_message(array(
            'target_type' => 'user',
            'target_user_login' => 'no_such_login_xyz',
        )));
        $this->assertFalse($id, 'Message with no valid recipient must be rejected');
    }

    /**
     * Scénario: Un message destiné à une liste de diffusion inconnue est refusé
     *   Étant donné un administrateur
     *   Quand il crée un message du jour pour une liste qui n'existe pas
     *   Alors le message est refusé
     */
    public function testCreateMessage_TargetList_UnknownList_Rejected()
    {
        $id = $this->motd_model->create_message($this->base_message(array(
            'target_type' => 'list',
            'target_list_id' => 999999,
        )));
        $this->assertFalse($id, 'Message targeting a non-existent list must be rejected');
    }

    /**
     * Scénario: Modifier un message
     *   Étant donné un message du jour existant
     *   Quand un administrateur change son titre
     *   Alors le nouveau titre est enregistré
     */
    public function testUpdateMessage()
    {
        $id = $this->motd_model->create_message($this->base_message());
        $this->test_message_ids[] = $id;

        $this->motd_model->update_message($id, array('title' => 'Updated title', 'updated_by' => $this->pilot_a));

        $updated = $this->motd_model->get_message($id);
        $this->assertEquals('Updated title', $updated['title']);
    }

    /**
     * Scénario: Supprimer un message
     *   Étant donné un message du jour existant
     *   Quand un administrateur le supprime
     *   Alors le message n'existe plus
     */
    public function testDeleteMessage()
    {
        $id = $this->motd_model->create_message($this->base_message());

        $this->motd_model->delete_message($id);

        $deleted = $this->motd_model->get_message($id);
        $this->assertEmpty($deleted);
    }

    // ==================== Active messages / period ====================

    /**
     * Scénario: Seuls les messages de la période en cours sont affichés
     *   Étant donné un message en cours, un message terminé et un message à venir
     *   Quand un membre consulte ses messages
     *   Alors il voit le message en cours
     *   Mais ni le message terminé ni le message à venir
     */
    public function testActiveMessagesForUser_ExcludesOutOfPeriodMessages()
    {
        $active_id = $this->motd_model->create_message($this->base_message(array('title' => 'Active')));
        $this->test_message_ids[] = $active_id;

        $expired_id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Expired',
            'start_date' => date('Y-m-d H:i:s', strtotime('-3 days')),
            'end_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        )));
        $this->test_message_ids[] = $expired_id;

        $future_id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Future',
            'start_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date' => date('Y-m-d H:i:s', strtotime('+3 days')),
        )));
        $this->test_message_ids[] = $future_id;

        $titles = array_column(
            $this->motd_model->active_messages_for_user($this->pilot_a),
            'title'
        );

        $this->assertContains('Active', $titles);
        $this->assertNotContains('Expired', $titles);
        $this->assertNotContains('Future', $titles);
    }

    /**
     * Scénario: Un message personnel n'est visible que par son destinataire
     *   Étant donné un message destiné à un seul membre
     *   Quand ce membre et un autre membre consultent leurs messages
     *   Alors le destinataire voit le message
     *   Mais l'autre membre ne le voit pas
     */
    public function testActiveMessagesForUser_TargetUser_OnlyVisibleToTarget()
    {
        $id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Private message',
            'target_type' => 'user',
            'target_user_login' => $this->pilot_b,
        )));
        $this->test_message_ids[] = $id;

        $titles_b = array_column($this->motd_model->active_messages_for_user($this->pilot_b), 'title');
        $titles_a = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');

        $this->assertContains('Private message', $titles_b);
        $this->assertNotContains('Private message', $titles_a);
    }

    /**
     * Scénario: Un message destiné à une liste n'est visible que par ses membres
     *   Étant donné un message destiné à une liste de diffusion
     *   Quand un membre de la liste et un membre extérieur consultent leurs messages
     *   Alors le membre de la liste voit le message
     *   Mais l'autre membre ne le voit pas
     */
    public function testActiveMessagesForUser_TargetList_VisibleToListMember()
    {
        $list_id = $this->email_lists_model->create_list(array(
            'name' => 'TEST_motd_list1',
            'created_by' => $this->test_user_id,
        ));
        $this->assertNotFalse($list_id);
        $this->test_list_ids[] = $list_id;

        $this->email_lists_model->add_manual_member($list_id, $this->pilot_b);

        $id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'List message',
            'target_type' => 'list',
            'target_list_id' => $list_id,
        )));
        $this->test_message_ids[] = $id;

        $titles_member = array_column($this->motd_model->active_messages_for_user($this->pilot_b), 'title');
        $titles_non_member = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');

        $this->assertContains('List message', $titles_member);
        $this->assertNotContains('List message', $titles_non_member);
    }

    /**
     * Scénario: Les messages urgents passent avant les messages d'information
     *   Étant donné un message d'information et un message urgent
     *   Quand un membre consulte ses messages classés par priorité
     *   Alors le message urgent est présenté en premier
     */
    public function testActiveMessagesForUser_SortByPriority()
    {
        $info_id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Info msg', 'level' => 'info',
        )));
        $this->test_message_ids[] = $info_id;

        $urgent_id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Urgent msg', 'level' => 'urgent',
        )));
        $this->test_message_ids[] = $urgent_id;

        $messages = $this->motd_model->active_messages_for_user($this->pilot_a, 'priority');
        $titles = array_column($messages, 'title');

        $pos_urgent = array_search('Urgent msg', $titles);
        $pos_info = array_search('Info msg', $titles);

        $this->assertNotFalse($pos_urgent);
        $this->assertNotFalse($pos_info);
        $this->assertLessThan($pos_info, $pos_urgent, 'Urgent message should sort before an info message');
    }

    // ==================== Alarm entry point ====================

    /**
     * Scénario: L'application peut adresser elle-même un message à un membre
     *   Étant donné une alarme concernant un membre
     *   Quand l'application génère un message pour ce membre
     *   Alors le message est signalé comme automatique
     *   Et il a par défaut le niveau alerte
     */
    public function testGenerateSystemMessage()
    {
        $id = $this->motd_model->generate_system_message(array(
            'content' => 'Alarme generee automatiquement',
            'end_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'target_type' => 'user',
            'target_user_login' => $this->pilot_a,
            'source_type' => 'alarm_medical',
            'source_ref' => 'doc-123',
            'created_by' => $this->pilot_a,
            'updated_by' => $this->pilot_a,
        ));
        $this->assertNotFalse($id);
        $this->test_message_ids[] = $id;

        $message = $this->motd_model->get_message($id);
        $this->assertEquals('system', $message['origin']);
        $this->assertEquals('alarm_medical', $message['source_type']);
        $this->assertEquals('alerte', $message['level'], 'Default level for system messages should be alerte');
    }

    // ==================== Replies ====================

    /**
     * Scénario: Répondre à un message, modifier sa réponse et la supprimer
     *   Étant donné un message du jour
     *   Quand un membre y répond, modifie sa réponse puis la supprime
     *   Alors la réponse est d'abord rattachée au message
     *   Et son nouveau texte est enregistré
     *   Et elle disparaît après sa suppression
     */
    public function testReplyCrud()
    {
        $message_id = $this->motd_model->create_message($this->base_message());
        $this->test_message_ids[] = $message_id;

        $reply_id = $this->motd_replies_model->create_reply(array(
            'message_id' => $message_id,
            'author_login' => $this->pilot_a,
            'content' => 'Une reponse',
            'created_by' => $this->pilot_a,
            'updated_by' => $this->pilot_a,
        ));
        $this->assertNotFalse($reply_id);
        $this->test_reply_ids[] = $reply_id;

        $replies = $this->motd_replies_model->replies_for_message($message_id);
        $this->assertCount(1, $replies);
        $this->assertEquals('Une reponse', $replies[0]['content']);

        $this->motd_replies_model->update_reply($reply_id, array(
            'content' => 'Reponse modifiee',
            'updated_by' => $this->pilot_a,
        ));
        $updated = $this->motd_replies_model->get_reply($reply_id);
        $this->assertEquals('Reponse modifiee', $updated['content']);

        $this->motd_replies_model->delete_reply($reply_id);
        $this->assertEmpty($this->motd_replies_model->get_reply($reply_id));
        $this->test_reply_ids = array_diff($this->test_reply_ids, array($reply_id));
    }

    /**
     * Scénario: Les réponses sont rattachées au bon message
     *   Étant donné deux messages ayant chacun une réponse et un message sans réponse
     *   Quand on demande les réponses des trois messages à la fois
     *   Alors chaque réponse est associée à son message
     *   Et le message sans réponse n'en a aucune
     */
    public function testRepliesForMessages_BatchesAcrossSeveralMessages()
    {
        $message_id_a = $this->motd_model->create_message($this->base_message(array('title' => 'Batch A')));
        $this->test_message_ids[] = $message_id_a;
        $message_id_b = $this->motd_model->create_message($this->base_message(array('title' => 'Batch B')));
        $this->test_message_ids[] = $message_id_b;
        $message_id_c = $this->motd_model->create_message($this->base_message(array('title' => 'Batch C (no reply)')));
        $this->test_message_ids[] = $message_id_c;

        $reply_id_a = $this->motd_replies_model->create_reply(array(
            'message_id' => $message_id_a,
            'author_login' => $this->pilot_a,
            'content' => 'Reponse A',
            'created_by' => $this->pilot_a,
            'updated_by' => $this->pilot_a,
        ));
        $this->test_reply_ids[] = $reply_id_a;
        $reply_id_b = $this->motd_replies_model->create_reply(array(
            'message_id' => $message_id_b,
            'author_login' => $this->pilot_b,
            'content' => 'Reponse B',
            'created_by' => $this->pilot_b,
            'updated_by' => $this->pilot_b,
        ));
        $this->test_reply_ids[] = $reply_id_b;

        $grouped = $this->motd_replies_model->replies_for_messages(array($message_id_a, $message_id_b, $message_id_c));

        $this->assertCount(1, $grouped[$message_id_a]);
        $this->assertEquals('Reponse A', $grouped[$message_id_a][0]['content']);
        $this->assertCount(1, $grouped[$message_id_b]);
        $this->assertEquals('Reponse B', $grouped[$message_id_b][0]['content']);
        $this->assertArrayNotHasKey($message_id_c, $grouped);

        $this->assertEquals(array(), $this->motd_replies_model->replies_for_messages(array()));
    }

    /**
     * Scénario: Seules les personnes concernées accèdent à un message personnel
     *   Étant donné un message écrit par un membre pour un autre membre
     *   Quand différentes personnes veulent y accéder
     *   Alors l'auteur, le destinataire et un administrateur y ont accès
     *   Mais un autre membre n'y a pas accès
     */
    public function testUserCanAccessMessage()
    {
        $message = array(
            'created_by' => $this->pilot_a,
            'target_type' => 'user',
            'target_user_login' => $this->pilot_b,
        );

        $this->assertTrue($this->motd_model->user_can_access_message($message, $this->pilot_a, false), 'Author can access');
        $this->assertTrue($this->motd_model->user_can_access_message($message, $this->pilot_b, false), 'Direct target can access');
        $this->assertFalse($this->motd_model->user_can_access_message($message, 'some_other_login', false), 'Unrelated user cannot access');
        $this->assertTrue($this->motd_model->user_can_access_message($message, 'some_other_login', true), 'Admin can always access');
    }

    // ==================== User state (hide / hide all / acknowledge) ====================

    /**
     * Scénario: Un message masqué n'est plus affiché
     *   Étant donné un message destiné à un membre
     *   Quand ce membre masque le message
     *   Alors le message n'apparaît plus dans ses messages
     *   Mais il reste visible s'il demande à voir aussi les messages masqués
     */
    public function testHideMessage_RemovesFromActiveList()
    {
        $id = $this->motd_model->create_message($this->base_message(array('title' => 'To hide')));
        $this->test_message_ids[] = $id;

        $this->motd_user_state_model->hide_message($id, $this->pilot_a);

        $titles = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');
        $this->assertNotContains('To hide', $titles);

        // Still present when hidden messages are not excluded
        $titles_all = array_column(
            $this->motd_model->active_messages_for_user($this->pilot_a, 'priority', false),
            'title'
        );
        $this->assertContains('To hide', $titles_all);
    }

    /**
     * Scénario: Masquer tous ses messages d'un coup
     *   Étant donné un message déjà pris en compte et un message non lu
     *   Quand le membre masque tous ses messages
     *   Alors aucun des deux n'est plus affiché
     *   Et le premier reste marqué comme pris en compte
     */
    public function testHideAllMessages()
    {
        $id1 = $this->motd_model->create_message($this->base_message(array('title' => 'Msg1')));
        $this->test_message_ids[] = $id1;
        $id2 = $this->motd_model->create_message($this->base_message(array('title' => 'Msg2')));
        $this->test_message_ids[] = $id2;

        // id1 already has a state row (acknowledged, not yet hidden): the
        // bulk upsert must UPDATE it (and preserve "acknowledged") rather
        // than fail on the unique key. id2 has no state row yet: it must be
        // INSERTed. Both go through the same single query.
        $this->motd_user_state_model->acknowledge_message($id1, $this->pilot_a);

        $hidden_count = $this->motd_user_state_model->hide_all_messages($this->pilot_a);
        $this->assertGreaterThanOrEqual(2, $hidden_count);

        $titles = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');
        $this->assertNotContains('Msg1', $titles);
        $this->assertNotContains('Msg2', $titles);

        $state1 = $this->motd_user_state_model->get_state($id1, $this->pilot_a);
        $this->assertEquals(1, $state1['hidden']);
        $this->assertEquals(1, $state1['acknowledged'], 'Hiding all must not clobber a pre-existing acknowledged state');

        $state2 = $this->motd_user_state_model->get_state($id2, $this->pilot_a);
        $this->assertEquals(1, $state2['hidden']);
    }

    /**
     * Lot 3d: a message with dismissible = 0 must not be hideable, neither
     * individually nor via "hide all" (which must still hide the other,
     * dismissible messages).
     *
     * Scénario: Un message non masquable reste affiché
     *   Étant donné un message que l'administrateur a déclaré non masquable
     *   Quand un membre tente de le masquer
     *   Alors la demande est refusée
     *   Et le message reste affiché
     */
    public function testHideMessage_RefusedWhenNotDismissible()
    {
        $id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Not dismissible',
            'dismissible' => 0,
        )));
        $this->test_message_ids[] = $id;

        $result = $this->motd_user_state_model->hide_message($id, $this->pilot_a);
        $this->assertFalse($result, 'hide_message() must refuse a dismissible=0 message');

        $titles = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');
        $this->assertContains('Not dismissible', $titles, 'The message must remain visible');

        $state = $this->motd_user_state_model->get_state($id, $this->pilot_a);
        $this->assertFalse((bool) ($state && $state['hidden']), 'No hidden state should have been written');
    }

    /**
     * Scénario: Masquer tous les messages laisse affichés ceux qui ne sont pas masquables
     *   Étant donné un message masquable et un message non masquable
     *   Quand un membre masque tous ses messages
     *   Alors le message masquable disparaît
     *   Mais le message non masquable reste affiché
     */
    public function testHideAllMessages_SkipsNonDismissible()
    {
        $dismissible_id = $this->motd_model->create_message($this->base_message(array('title' => 'Dismissible one')));
        $this->test_message_ids[] = $dismissible_id;
        $locked_id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Locked one',
            'dismissible' => 0,
        )));
        $this->test_message_ids[] = $locked_id;

        $hidden_count = $this->motd_user_state_model->hide_all_messages($this->pilot_a);
        $this->assertGreaterThanOrEqual(1, $hidden_count);

        $titles = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');
        $this->assertNotContains('Dismissible one', $titles, 'Dismissible message must be hidden');
        $this->assertContains('Locked one', $titles, 'Non-dismissible message must remain visible');
    }

    /**
     * Scénario: Un membre indique qu'il a pris connaissance d'un message
     *   Étant donné un message destiné à un membre
     *   Quand le membre indique en avoir pris connaissance
     *   Alors cette prise en compte est enregistrée avec sa date
     */
    public function testAcknowledgeMessage()
    {
        $id = $this->motd_model->create_message($this->base_message());
        $this->test_message_ids[] = $id;

        $this->motd_user_state_model->acknowledge_message($id, $this->pilot_a);

        $state = $this->motd_user_state_model->get_state($id, $this->pilot_a);
        $this->assertEquals(1, $state['acknowledged']);
        $this->assertNotNull($state['acknowledged_at']);
    }

    /**
     * "Afficher les messages masqués" : reverses hide_all_messages(), and
     * leaves an unrelated acknowledged state untouched.
     *
     * Scénario: Réafficher les messages masqués
     *   Étant donné un membre qui a masqué tous ses messages, dont un déjà pris en compte
     *   Quand il demande à réafficher les messages masqués
     *   Alors tous ses messages sont de nouveau affichés
     *   Et le message déjà pris en compte le reste
     */
    public function testUnhideAllMessages()
    {
        // active_messages_for_user() is scoped to pilot_a globally, not to this
        // test's own fixtures (hide_all_messages()/unhide_all_messages() act on
        // every message visible to the user). Snapshot any message already
        // hidden coming into this test so it can be restored afterwards,
        // keeping the test independent of execution order.
        $previously_hidden_ids = array();
        foreach ($this->motd_model->active_messages_for_user($this->pilot_a, 'priority', FALSE) as $row) {
            if (!empty($row['hidden'])) {
                $previously_hidden_ids[] = $row['id'];
            }
        }

        $id1 = $this->motd_model->create_message($this->base_message(array('title' => 'Msg1')));
        $this->test_message_ids[] = $id1;
        $id2 = $this->motd_model->create_message($this->base_message(array('title' => 'Msg2')));
        $this->test_message_ids[] = $id2;

        $this->motd_user_state_model->acknowledge_message($id1, $this->pilot_a);
        $this->motd_user_state_model->hide_message($id1, $this->pilot_a);
        $this->motd_user_state_model->hide_message($id2, $this->pilot_a);

        $titles_hidden = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');
        $this->assertNotContains('Msg1', $titles_hidden);
        $this->assertNotContains('Msg2', $titles_hidden);

        $unhidden_count = $this->motd_user_state_model->unhide_all_messages($this->pilot_a);
        $this->assertGreaterThanOrEqual(2, $unhidden_count);

        $titles_visible = array_column($this->motd_model->active_messages_for_user($this->pilot_a), 'title');
        $this->assertContains('Msg1', $titles_visible);
        $this->assertContains('Msg2', $titles_visible);

        // acknowledged state on Msg1 must survive the unhide.
        $state = $this->motd_user_state_model->get_state($id1, $this->pilot_a);
        $this->assertEquals(1, $state['acknowledged']);

        foreach ($previously_hidden_ids as $message_id) {
            $this->motd_user_state_model->hide_message($message_id, $this->pilot_a);
        }
    }

    /**
     * The "Tous mes messages" badge counts, among the rows returned by
     * active_messages_for_user(), those with an empty 'acknowledged' field.
     * This confirms that data source is sufficient to derive the unread count.
     *
     * Scénario: Les messages non lus sont ceux qui n'ont pas été pris en compte
     *   Étant donné un membre qui a trois messages, dont un déjà pris en compte
     *   Quand on compte ses messages non lus
     *   Alors le total est de deux
     */
    public function testActiveMessagesForUser_UnreadCountReflectsAcknowledgedState()
    {
        $id1 = $this->motd_model->create_message($this->base_message(array('title' => 'Unread1')));
        $this->test_message_ids[] = $id1;
        $id2 = $this->motd_model->create_message($this->base_message(array('title' => 'Unread2')));
        $this->test_message_ids[] = $id2;
        $id3 = $this->motd_model->create_message($this->base_message(array('title' => 'Acked')));
        $this->test_message_ids[] = $id3;

        $this->motd_user_state_model->acknowledge_message($id3, $this->pilot_a);

        $messages = $this->motd_model->active_messages_for_user($this->pilot_a);
        $unread_count = 0;
        foreach ($messages as $message) {
            if (empty($message['acknowledged'])) {
                $unread_count++;
            }
        }

        $this->assertEquals(2, $unread_count);
    }

    // ==================== Admin list (recipient / acknowledged counts) ====================

    /**
     * Scénario: Un message personnel a un seul destinataire
     *   Étant donné un message destiné à un seul membre
     *   Quand on compte ses destinataires
     *   Alors le total est de un
     */
    public function testRecipientCount_TargetUser()
    {
        $message = array('target_type' => 'user', 'target_user_login' => $this->pilot_b);
        $this->assertEquals(1, $this->motd_model->recipient_count($message));
    }

    /**
     * Scénario: Un message destiné à une liste a autant de destinataires que la liste
     *   Étant donné un message destiné à une liste de deux membres
     *   Quand on compte ses destinataires
     *   Alors le total est de deux
     */
    public function testRecipientCount_TargetList()
    {
        $list_id = $this->email_lists_model->create_list(array(
            'name' => 'TEST_motd_list_count',
            'created_by' => $this->test_user_id,
        ));
        $this->test_list_ids[] = $list_id;
        $this->email_lists_model->add_manual_member($list_id, $this->pilot_a);
        $this->email_lists_model->add_manual_member($list_id, $this->pilot_b);

        $message = array('target_type' => 'list', 'target_list_id' => $list_id);
        $this->assertEquals(2, $this->motd_model->recipient_count($message));
    }

    /**
     * Scénario: Un message général a pour destinataires tous les utilisateurs autorisés
     *   Étant donné un message destiné à tous
     *   Quand on compte ses destinataires
     *   Alors tous les utilisateurs sont comptés, sauf ceux dont l'accès est bloqué
     */
    public function testRecipientCount_TargetAll()
    {
        $expected = (int) $this->db->where('banned', 0)->count_all_results('users');
        $message = array('target_type' => 'all');
        $this->assertEquals($expected, $this->motd_model->recipient_count($message));
    }

    /**
     * Scénario: L'administrateur suit la prise en compte d'un message
     *   Étant donné un message destiné à un seul membre
     *   Quand l'administrateur consulte la liste des messages avant puis après la prise en compte par ce membre
     *   Alors le message a un destinataire
     *   Et le nombre de prises en compte passe de zéro à un
     */
    public function testSelectPage_IncludesRecipientAndAcknowledgedCounts()
    {
        $id = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Count me',
            'target_type' => 'user',
            'target_user_login' => $this->pilot_b,
        )));
        $this->test_message_ids[] = $id;

        $rows = $this->motd_model->select_page(0, 0, array('id' => $id));
        $this->assertCount(1, $rows);
        $this->assertEquals(1, $rows[0]['recipient_count']);
        $this->assertEquals(0, $rows[0]['acknowledged_count'], 'Not yet acknowledged by anyone');

        $this->motd_user_state_model->acknowledge_message($id, $this->pilot_b);

        $rows = $this->motd_model->select_page(0, 0, array('id' => $id));
        $this->assertEquals(1, $rows[0]['acknowledged_count']);
    }

    /**
     * Scénario: Un message ancien reste dans la liste des messages de l'administrateur
     *   Étant donné un message du jour publié il y a deux ans
     *   Et plus de cinquante messages publiés depuis
     *   Quand l'administrateur consulte la liste des messages du jour
     *   Alors le message ancien y figure encore
     */
    public function testSelectPage_KeepsMessagesBeyondOneServerPage()
    {
        $per_page = defined('PER_PAGE') ? PER_PAGE : 50;
        $ancien = $this->motd_model->create_message($this->base_message(array(
            'title' => 'Message ancien',
            'start_date' => date('Y-m-d H:i:s', strtotime('-2 years')),
            'end_date' => date('Y-m-d H:i:s', strtotime('-2 years +1 day')),
        )));
        $this->test_message_ids[] = $ancien;
        for ($i = 0; $i < $per_page; $i++) {
            $this->test_message_ids[] = $this->motd_model->create_message($this->base_message(array(
                'title' => 'Message récent ' . $i,
            )));
        }

        $ids = array_column($this->motd_model->select_page($per_page, 0), 'id');

        $this->assertGreaterThan($per_page, count($ids));
        $this->assertContains((string) $ancien, array_map('strval', $ids));
    }

    // ==================== User prefs ====================

    /**
     * Scénario: Présentation par défaut des messages
     *   Étant donné un membre qui n'a jamais réglé l'affichage de ses messages
     *   Quand on consulte ses préférences
     *   Alors la rubrique des messages est repliée
     *   Et les messages sont classés par priorité
     */
    public function testGetPrefs_DefaultsWhenNoneStored()
    {
        $prefs = $this->motd_user_prefs_model->get_prefs($this->pilot_a);
        $this->assertEquals(1, $prefs['section_collapsed']);
        $this->assertEquals('priority', $prefs['sort_by']);
    }

    /**
     * Scénario: Les préférences d'affichage des messages sont conservées
     *   Étant donné un membre qui déplie la rubrique et classe ses messages par date
     *   Quand il replie ensuite la rubrique
     *   Alors chaque réglage est retrouvé tel qu'il a été choisi en dernier
     */
    public function testSavePrefs_CreatesThenUpdates()
    {
        $this->motd_user_prefs_model->save_prefs($this->pilot_a, array(
            'section_collapsed' => 0,
            'sort_by' => 'date',
        ));

        $prefs = $this->motd_user_prefs_model->get_prefs($this->pilot_a);
        $this->assertEquals(0, $prefs['section_collapsed']);
        $this->assertEquals('date', $prefs['sort_by']);

        $this->motd_user_prefs_model->save_prefs($this->pilot_a, array(
            'section_collapsed' => 1,
        ));
        $prefs_updated = $this->motd_user_prefs_model->get_prefs($this->pilot_a);
        $this->assertEquals(1, $prefs_updated['section_collapsed']);
    }
}
