<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PanneSql.php';

/**
 * PHPUnit MySQL Tests — Webhook HelloAsso (EF2)
 *
 * Teste la méthode process_order_event() du modèle paiements_en_ligne_model :
 *  - type=provisionnement → écriture créée, transaction completed
 *  - type=bar             → débit compte pilote 411, crédit compte bar 7xx
 *  - payment state != 'Authorized' → transaction failed, aucune écriture
 *  - idempotence : même webhook deux fois → une seule écriture
 *  - type=cotisation_tresorier → deux écritures atomiques, solde net pilote inchangé
 *  - transaction introuvable → status=error, aucune écriture
 *
 * Prérequis : l'utilisateur asterix et une section ayant un compte bar. Les
 * comptes 411 d'asterix et 467 sont créés s'ils manquent, puis supprimés.
 *
 * @see application/models/paiements_en_ligne_model.php
 * @feature Paiements en ligne
 */
class PaiementsEnLigneWebhookTest extends TestCase
{
    use PanneSql;

    protected static $CI;
    protected $db;
    protected $model;

    /** Raison de skip si les prérequis sont absents (null = prérequis OK) */
    protected static $skip_reason = null;

    /** IDs d'écritures créées (nettoyage tearDown) */
    protected $created_ecriture_ids = array();
    /** IDs de transactions créées (nettoyage tearDown) */
    protected $created_transaction_ids = array();
    /** IDs de config insérés (nettoyage tearDown) */
    protected $created_config_ids = array();
    /** Ligne config compte_passage existante avant setUp (pour restauration) */
    protected $original_compte_passage = null;
    /** Comptes de la section avant le test */
    private $comptes;

    // Données lues ou créées par setUpBeforeClass()
    protected static $club_id;
    protected static $user_id;          // asterix
    protected static $compte_pilote_id; // 411 d'asterix dans la section
    protected static $bar_account_id;   // compte bar de la section
    protected static $compte_passage_id; // premier 467 de la section
    /** Comptes créés pour ces tests */
    protected static $comptes_crees = array();

    public static function setUpBeforeClass(): void
    {
        self::$CI = &get_instance();
        self::$CI->load->database();
        self::$CI->load->model('paiements_en_ligne_model');
        self::$CI->load->model('ecritures_model');
        self::$CI->load->model('comptes_model');

        // Vérifier prérequis : tables et comptes
        $tables_ok = self::$CI->db->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('paiements_en_ligne', 'paiements_en_ligne_config')"
        )->row_array();
        if ((int) $tables_ok['cnt'] < 2) {
            self::$skip_reason = 'Tables paiements_en_ligne manquantes — migration 097 non appliquée';
            return;
        }

        $section = self::$CI->db->query('SELECT s.id, s.bar_account_id'
            . ' FROM sections s JOIN comptes c ON c.id = s.bar_account_id'
            . ' AND c.club = s.id WHERE s.id > 0 ORDER BY s.id LIMIT 1')
            ->row_array();
        $user = self::$CI->db->where('username', 'asterix')
            ->get('users')->row_array();
        if (!$section || !$user) {
            self::$skip_reason = $section ? 'Utilisateur asterix absent'
                : 'Aucune section avec un compte bar';
            return;
        }
        self::$club_id = (int) $section['id'];
        self::$bar_account_id = (int) $section['bar_account_id'];
        self::$user_id = (int) $user['id'];
        self::$compte_pilote_id = self::compte('411', 'asterix');
        self::$compte_passage_id = self::compte('467');
    }

    /** Compte de la section, créé s'il n'existe pas */
    private static function compte($codec, $pilote = null)
    {
        self::$CI->db->where('club', self::$club_id)->where('codec', $codec);
        if ($pilote) {
            self::$CI->db->where('pilote', $pilote);
        }
        $ligne = self::$CI->db->order_by('id', 'ASC')->get('comptes')
            ->row_array();
        if ($ligne) {
            return (int) $ligne['id'];
        }
        self::$CI->db->insert('comptes', array('nom' => 'phpunit webhook',
            'codec' => $codec, 'pilote' => $pilote, 'actif' => 1,
            'saisie_par' => 'phpunit', 'club' => self::$club_id));
        return self::$comptes_crees[] = (int) self::$CI->db->insert_id();
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$comptes_crees as $id) {
            self::$CI->db->where('id', $id)->delete('comptes');
        }
        self::$comptes_crees = array();
    }

    protected function setUp(): void
    {
        if (self::$skip_reason !== null) {
            $this->markTestSkipped(self::$skip_reason);
        }
        $this->db    = self::$CI->db;
        $this->model = self::$CI->paiements_en_ligne_model;
        $this->created_ecriture_ids    = array();
        $this->created_transaction_ids = array();
        $this->created_config_ids      = array();
        $this->original_compte_passage = null;
        // Les écritures changent les cumuls des comptes : remis à la fin
        $this->comptes = GvvTestLignes::relever($this->db, 'comptes',
            'club = ' . self::$club_id);

        // Lire la config existante avant toute modification (pour restauration en tearDown)
        $existing = $this->db
            ->where('plateforme', 'helloasso')
            ->where('club', self::$club_id)
            ->where('param_key', 'compte_passage')
            ->get('paiements_en_ligne_config')->row_array();
        $this->original_compte_passage = $existing ?: null;

        // Configurer compte_passage pour club=4 (ID du compte 467)
        $ok = $this->model->upsert_config('helloasso', 'compte_passage', (string) self::$compte_passage_id,
            self::$club_id, 'phpunit');
        $this->assertTrue($ok, 'Impossible d\'insérer la config compte_passage');

        // Si la ligne n'existait pas avant, on la supprime en tearDown ; sinon on restaure la valeur
        if (!$existing) {
            $row = $this->db
                ->where('plateforme', 'helloasso')
                ->where('club', self::$club_id)
                ->where('param_key', 'compte_passage')
                ->get('paiements_en_ligne_config')->row_array();
            if ($row) {
                $this->created_config_ids[] = (int) $row['id'];
            }
        }
    }

    protected function tearDown(): void
    {
        if (self::$skip_reason !== null) {
            return;
        }
        $this->reparer();
        GvvTestLignes::remettre($this->db, $this->comptes);
        // 1. Nullifier ecriture_id dans paiements_en_ligne pour lever la FK avant suppression
        if (!empty($this->created_ecriture_ids)) {
            $this->db->where_in('ecriture_id', $this->created_ecriture_ids)
                     ->update('paiements_en_ligne', array('ecriture_id' => null));
        }
        // 2. Supprimer les transactions créées
        foreach ($this->created_transaction_ids as $id) {
            $this->db->where('id', $id)->delete('paiements_en_ligne');
        }
        // 3. Supprimer les écritures (FK levée, comptes mis à jour par delete inverse n'est pas requis ici)
        foreach ($this->created_ecriture_ids as $id) {
            $this->db->where('id', $id)->delete('ecritures');
        }
        // 4. Restaurer ou supprimer la config compte_passage
        if ($this->original_compte_passage) {
            // La ligne existait avant le test : restaurer la valeur et updated_by d'origine
            $this->db
                ->where('plateforme', 'helloasso')
                ->where('club', self::$club_id)
                ->where('param_key', 'compte_passage')
                ->update('paiements_en_ligne_config', array(
                    'param_value' => $this->original_compte_passage['param_value'],
                    'updated_by'  => $this->original_compte_passage['updated_by'],
                ));
        } else {
            // La ligne a été insérée par le test : la supprimer
            foreach ($this->created_config_ids as $id) {
                $this->db->where('id', $id)->delete('paiements_en_ligne_config');
            }
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Crée une transaction pending et retourne son transaction_id (chaîne unique).
     */
    private function createPendingTransaction($type, $overrides = array())
    {
        $txid = 'test-wh-' . $type . '-' . uniqid();
        $defaults = array(
            'user_id'        => self::$user_id,
            'montant'        => 20.00,
            'plateforme'     => 'helloasso',
            'club'           => self::$club_id,
            'transaction_id' => $txid,
            'metadata'       => json_encode(array(
                'type'               => $type,
                'description'        => 'Test ' . $type,
                'gvv_transaction_id' => $txid,
            )),
            'created_by'     => 'phpunit',
        );
        $data = array_merge($defaults, $overrides);
        $id = $this->model->create_transaction($data);
        $this->assertIsInt($id);
        $this->created_transaction_ids[] = $id;
        return $txid;
    }

    /**
     * Construit un payload Order HelloAsso minimal.
     */
    private function buildOrderPayload($txid, $type, $payment_state = 'Authorized', $extra_meta = array())
    {
        $meta = array_merge(array(
            'type'               => $type,
            'description'        => 'Test ' . $type,
            'gvv_transaction_id' => $txid,
        ), $extra_meta);

        return array(
            'metadata' => $meta,
            'payments' => array(
                array(
                    'state'  => $payment_state,
                    'amount' => 2000,
                ),
            ),
        );
    }

    // ── Tests provisionnement ─────────────────────────────────────────────────

    /**
     * Scénario: Un provisionnement payé crédite le compte du pilote
     *   Étant donné un provisionnement de 20 euros en attente
     *   Quand HelloAsso notifie le paiement autorisé
     *   Alors la transaction est terminée et datée
     *   Et une écriture débite le compte de passage et crédite le compte du pilote de 20 euros
     *   Et cette écriture porte la référence HelloAsso
     */
    public function testProvisionnementCreatesEcritureAndCompletesTransaction()
    {
        $txid = $this->createPendingTransaction('provisionnement');
        $payload = $this->buildOrderPayload($txid, 'provisionnement');

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok'], 'Résultat attendu ok=true : ' . ($result['error'] ?? ''));
        $this->assertEquals('completed', $result['status']);
        $this->assertGreaterThan(0, $result['ecriture_id']);
        $this->created_ecriture_ids[] = $result['ecriture_id'];

        // Transaction en base = completed
        $tx = $this->model->get_by_transaction_id($txid);
        $this->assertEquals('completed', $tx['statut']);
        $this->assertEquals($result['ecriture_id'], (int) $tx['ecriture_id']);
        $this->assertNotEmpty($tx['date_paiement']);

        // Écriture : débit compte_passage, crédit compte_pilote
        $ecriture = $this->db->where('id', $result['ecriture_id'])->get('ecritures')->row_array();
        $this->assertIsArray($ecriture);
        $this->assertEquals(self::$compte_passage_id, (int) $ecriture['compte1']);
        $this->assertEquals(self::$compte_pilote_id,  (int) $ecriture['compte2']);
        $this->assertEquals('20.00', number_format((float) $ecriture['montant'], 2, '.', ''));
        $this->assertStringStartsWith('HelloAsso:', $ecriture['num_cheque']);
    }

    /**
     * Scénario: Le club d'une notification est retrouvé par la référence de la transaction
     *   Étant donné une transaction en attente dans un club
     *   Quand une notification cite la référence de cette transaction
     *   Alors le club est identifié
     */
    public function testResolveClubIdFromOrderDataByTransactionId()
    {
        $txid = $this->createPendingTransaction('provisionnement');
        $payload = $this->buildOrderPayload($txid, 'provisionnement');

        $club_id = $this->model->resolve_club_id_from_order_data($payload);

        $this->assertEquals(self::$club_id, $club_id);
    }

    /**
     * Scénario: Le club d'une notification est retrouvé par la référence de paiement HelloAsso
     *   Étant donné une transaction en attente rattachée à une session de paiement HelloAsso
     *   Quand une notification cite seulement la référence de cette session
     *   Alors le club est identifié
     */
    public function testResolveClubIdFromOrderDataByCheckoutIntentId()
    {
        $txid = $this->createPendingTransaction('provisionnement');
        $checkout_intent_id = 'ha-checkout-' . uniqid();
        $this->assertTrue($this->model->attach_checkout_info($txid, $checkout_intent_id, 'https://example.test/checkout'));

        $payload = array(
            'id' => 'evt-' . uniqid(),
            'order' => 'order-' . uniqid(),
            'checkoutIntentId' => $checkout_intent_id,
            'payments' => array(array('state' => 'Authorized', 'amount' => 1000)),
            'items' => array(array(
                'payments' => array(array('state' => 'Authorized', 'amount' => 1000)),
                'meta' => array('createdAt' => date('c')),
            )),
        );

        $club_id = $this->model->resolve_club_id_from_order_data($payload);

        $this->assertEquals(self::$club_id, $club_id);
    }

    // ── Tests bar ─────────────────────────────────────────────────────────────

    /**
     * Scénario: Une consommation de bar payée débite le pilote et crédite le bar
     *   Étant donné une consommation de bar de 20 euros en attente pour un pilote
     *   Quand HelloAsso notifie le paiement autorisé
     *   Alors la transaction est terminée
     *   Et une écriture de 20 euros débite le compte du pilote et crédite le compte du bar
     */
    public function testBarDebitePiloteCreditBar()
    {
        $txid = $this->createPendingTransaction('bar');
        $payload = $this->buildOrderPayload($txid, 'bar');

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok'], $result['error'] ?? '');
        $this->assertEquals('completed', $result['status']);
        $this->created_ecriture_ids[] = $result['ecriture_id'];

        // Écriture : débit compte_pilote 411, crédit bar 7xx
        $ecriture = $this->db->where('id', $result['ecriture_id'])->get('ecritures')->row_array();
        $this->assertIsArray($ecriture);
        $this->assertEquals(self::$compte_pilote_id, (int) $ecriture['compte1']);
        $this->assertEquals(self::$bar_account_id,   (int) $ecriture['compte2']);
        $this->assertEquals('20.00', number_format((float) $ecriture['montant'], 2, '.', ''));
    }

    // ── Tests bar_externe ─────────────────────────────────────────────────────

    /**
     * Scénario: Une consommation de bar d'un visiteur crédite le bar sans compte pilote
     *   Étant donné une consommation de bar en attente pour un visiteur
     *   Quand HelloAsso notifie le paiement autorisé
     *   Alors la transaction est terminée
     *   Et une écriture débite le compte de passage et crédite le compte du bar
     *   Et son libellé cite le nom du visiteur
     */
    public function testBarExterneDebitPassageCreditBar()
    {
        // bar_externe : pas de user_id pilote, mais la transaction peut avoir user_id=0
        // Le user_id ne sert pas pour bar_externe (pas de compte pilote)
        // On crée une transaction avec user_id=429 mais le type bar_externe l'ignore
        $txid = $this->createPendingTransaction('bar_externe', array(
            'metadata' => json_encode(array(
                'type'               => 'bar_externe',
                'description'        => 'Test bar externe',
                'gvv_transaction_id' => 'test-wh-bar_externe-dummy', // sera remplacé
                'payer_name'         => 'Jean Dupont',
            )),
        ));
        // Reconstruire avec le bon txid dans metadata
        $this->db->where('transaction_id', $txid)->update('paiements_en_ligne', array(
            'metadata' => json_encode(array(
                'type'               => 'bar_externe',
                'description'        => 'Cafés bar',
                'gvv_transaction_id' => $txid,
                'payer_name'         => 'Jean Dupont',
            )),
        ));

        $payload = $this->buildOrderPayload($txid, 'bar_externe', 'Authorized', array(
            'payer_name' => 'Jean Dupont',
        ));

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok'], $result['error'] ?? '');
        $this->assertEquals('completed', $result['status']);
        $this->created_ecriture_ids[] = $result['ecriture_id'];

        $ecriture = $this->db->where('id', $result['ecriture_id'])->get('ecritures')->row_array();
        $this->assertEquals(self::$compte_passage_id, (int) $ecriture['compte1']);
        $this->assertEquals(self::$bar_account_id,    (int) $ecriture['compte2']);
        $this->assertStringContainsString('Jean Dupont', $ecriture['description']);
    }

    // ── Tests decouverte ─────────────────────────────────────────────────────

    /**
     * Scénario: Un bon de vol de découverte payé crédite le compte prévu
     *   Étant donné un bon de vol de découverte en attente avec son compte de destination
     *   Quand HelloAsso notifie le paiement autorisé
     *   Alors la transaction est terminée
     *   Et une écriture débite le compte de passage et crédite le compte de destination
     */
    public function testDecouverteDebitPassageCreditDestination()
    {
        $txid = 'test-wh-decouverte-' . uniqid();
        $destination_compte = self::$bar_account_id;

        $id = $this->model->create_transaction(array(
            'user_id'        => 0,
            'montant'        => 55.00,
            'plateforme'     => 'helloasso',
            'club'           => self::$club_id,
            'transaction_id' => $txid,
            'metadata'       => json_encode(array(
                'type'                  => 'decouverte',
                'description'           => 'Bon decouverte test',
                'product_reference'     => 'VD-TEST',
                'compte_destination_id' => $destination_compte,
                'gvv_transaction_id'    => $txid,
            )),
            'created_by' => 'phpunit',
        ));
        $this->assertIsInt($id);
        $this->created_transaction_ids[] = $id;

        $payload = $this->buildOrderPayload($txid, 'decouverte', 'Authorized', array(
            'product_reference'     => 'VD-TEST',
            'compte_destination_id' => $destination_compte,
        ));

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok'], $result['error'] ?? '');
        $this->assertEquals('completed', $result['status']);
        $this->assertEquals('decouverte', $result['type']);
        $this->created_ecriture_ids[] = $result['ecriture_id'];

        $ecriture = $this->db->where('id', $result['ecriture_id'])->get('ecritures')->row_array();
        $this->assertEquals(self::$compte_passage_id, (int) $ecriture['compte1']);
        $this->assertEquals($destination_compte, (int) $ecriture['compte2']);
    }

    // ── Tests état de paiement non autorisé ──────────────────────────────────

    /**
     * Scénario: Un paiement non autorisé ne crée aucune écriture
     *   Étant donné un provisionnement en attente
     *   Quand HelloAsso notifie un paiement qui n'est pas autorisé
     *   Alors la transaction est en échec
     *   Et aucune écriture n'est créée
     */
    public function testPaymentStateNotAuthorizedMarksTransactionFailed()
    {
        $txid = $this->createPendingTransaction('provisionnement');
        $payload = $this->buildOrderPayload($txid, 'provisionnement', 'Pending');

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok']);
        $this->assertEquals('failed', $result['status']);

        // Aucune écriture créée
        $count = $this->db
            ->where('num_cheque', 'HelloAsso:' . $txid)
            ->count_all_results('ecritures');
        $this->assertEquals(0, $count);

        // Transaction marquée failed
        $tx = $this->model->get_by_transaction_id($txid);
        $this->assertEquals('failed', $tx['statut']);
    }

    /**
     * Scénario: Un paiement annulé met la transaction en échec
     *   Étant donné une consommation de bar en attente
     *   Quand HelloAsso notifie un paiement annulé
     *   Alors la transaction est en échec
     */
    public function testPaymentStateCancelledMarksTransactionFailed()
    {
        $txid = $this->createPendingTransaction('bar');
        $payload = $this->buildOrderPayload($txid, 'bar', 'Cancelled');

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok']);
        $this->assertEquals('failed', $result['status']);
        $tx = $this->model->get_by_transaction_id($txid);
        $this->assertEquals('failed', $tx['statut']);
    }

    // ── Test idempotence ──────────────────────────────────────────────────────

    /**
     * Scénario: Une notification reçue deux fois ne compte qu'une fois
     *   Étant donné un provisionnement en attente
     *   Quand HelloAsso envoie deux fois la même notification de paiement
     *   Alors la seconde est reconnue comme déjà traitée
     *   Et une seule écriture existe
     */
    public function testIdempotenceSecondCallSkipsProcessing()
    {
        $txid = $this->createPendingTransaction('provisionnement');
        $payload = $this->buildOrderPayload($txid, 'provisionnement');

        // Premier appel
        $r1 = $this->model->process_order_event($payload, self::$club_id);
        $this->assertEquals('completed', $r1['status']);
        $this->created_ecriture_ids[] = $r1['ecriture_id'];

        // Deuxième appel identique
        $r2 = $this->model->process_order_event($payload, self::$club_id);
        $this->assertEquals('already_completed', $r2['status']);

        // Une seule écriture dans la base
        $count = $this->db
            ->where('num_cheque', 'HelloAsso:' . $txid)
            ->count_all_results('ecritures');
        $this->assertEquals(1, $count, 'Idempotence : exactement une écriture attendue');
    }

    // ── Test cotisation_tresorier (double écriture atomique) ──────────────────

    /**
     * Scénario: Une cotisation encaissée laisse le solde du pilote inchangé
     *   Étant donné une cotisation en attente pour un pilote
     *   Quand HelloAsso notifie le paiement autorisé
     *   Alors la transaction est terminée
     *   Et deux écritures sont créées
     *   Et le solde du pilote ne change pas
     */
    public function testCotisationTresorierCreatesTwoEcrituresAtomically()
    {
        // Utiliser bar_account_id (763) comme compte de destination cotisation
        // pour éviter d'insérer un compte avec codec='417' (FK planc non satisfaite en test)
        $compte_cotisation_id = self::$bar_account_id;

        $txid = 'test-wh-cot-tres-' . uniqid();
        $id = $this->model->create_transaction(array(
            'user_id'        => self::$user_id,
            'montant'        => 120.00,
            'plateforme'     => 'helloasso',
            'club'           => self::$club_id,
            'transaction_id' => $txid,
            'metadata'       => json_encode(array(
                'type'                 => 'cotisation_tresorier',
                'description'          => 'Cotisation 2026',
                'gvv_transaction_id'   => $txid,
                'compte_cotisation_id' => $compte_cotisation_id,
            )),
            'created_by' => 'phpunit',
        ));
        $this->assertIsInt($id);
        $this->created_transaction_ids[] = $id;

        $payload = $this->buildOrderPayload($txid, 'cotisation_tresorier', 'Authorized', array(
            'compte_cotisation_id' => $compte_cotisation_id,
        ));

        // Solde pilote AVANT
        $solde_avant = self::$CI->ecritures_model->solde_compte(self::$compte_pilote_id);

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertTrue($result['ok'], $result['error'] ?? '');
        $this->assertEquals('completed', $result['status']);

        // Deux écritures doivent exister avec le num_cheque correspondant
        $ecritures = $this->db
            ->where('num_cheque', 'HelloAsso:' . $txid)
            ->get('ecritures')->result_array();
        $this->assertCount(2, $ecritures, 'Exactement deux écritures attendues pour cotisation_tresorier');

        foreach ($ecritures as $e) {
            $this->created_ecriture_ids[] = (int) $e['id'];
        }

        // Solde pilote APRÈS : inchangé (les deux écritures s'annulent)
        $solde_apres = self::$CI->ecritures_model->solde_compte(self::$compte_pilote_id);
        $this->assertEquals(
            round((float) $solde_avant, 2),
            round((float) $solde_apres, 2),
            'Le solde net du pilote doit être inchangé après cotisation_tresorier'
        );
    }

    // ── Test transaction introuvable ──────────────────────────────────────────

    /**
     * Scénario: Une notification sur une transaction inconnue est en erreur
     *   Étant donné une référence ne correspondant à aucune transaction
     *   Quand HelloAsso notifie un paiement avec cette référence
     *   Alors le traitement est en erreur
     */
    public function testUnknownTransactionIdReturnsError()
    {
        $payload = $this->buildOrderPayload('txid-inexistant-' . uniqid(), 'provisionnement');

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertFalse($result['ok']);
        $this->assertEquals('error', $result['status']);
    }

    /**
     * Scénario: Une notification sans référence de transaction est en erreur
     *   Étant donné une notification de paiement sans référence de transaction
     *   Quand elle est traitée
     *   Alors le traitement est en erreur
     */
    public function testMissingGvvTransactionIdReturnsError()
    {
        // Payload sans gvv_transaction_id dans les metadata
        $payload = array(
            'metadata' => array('type' => 'provisionnement'),
            'payments' => array(array('state' => 'Authorized', 'amount' => 1000)),
        );

        $result = $this->model->process_order_event($payload, self::$club_id);

        $this->assertFalse($result['ok']);
        $this->assertEquals('error', $result['status']);
    }

    /**
     * Scénario: Un paiement interrompu par une panne pourra être repris
     *   Étant donné une cotisation en attente pour un pilote
     *   Quand HelloAsso notifie le paiement autorisé
     *   Et qu'une panne empêche la seconde des deux écritures
     *   Alors la première écriture n'est pas conservée
     *   Et la transaction reste en attente
     *   Et une nouvelle notification la termine, avec ses deux écritures
     */
    public function testInterruptedPaymentCanBeProcessedAgain()
    {
        $extra = array('compte_cotisation_id' => self::$bar_account_id);
        $txid = 'test-wh-panne-' . uniqid();
        $this->createPendingTransaction('cotisation_tresorier', array(
            'transaction_id' => $txid,
            'metadata' => json_encode($extra + array(
                'type' => 'cotisation_tresorier',
                'gvv_transaction_id' => $txid))));
        $payload = $this->buildOrderPayload($txid, 'cotisation_tresorier',
            'Authorized', $extra);
        $ecritures = function () use ($txid) {
            return $this->db->where('num_cheque', 'HelloAsso:' . $txid)
                ->get('ecritures')->result_array();
        };
        $this->provoquer_panne('ecritures', 'INSERT', 'NEW.compte1 = '
            . self::$compte_pilote_id . " AND NEW.num_cheque = 'HelloAsso:"
            . $txid . "'");
        try {
            $this->vraie_base();
            $r = $this->model->process_order_event($payload, self::$club_id);

            $this->assertFalse($r['ok']);
            $this->assertCount(0, $ecritures());
            $this->assertEquals($this->comptes, GvvTestLignes::relever(
                $this->db, 'comptes', $this->comptes['condition']));
            $this->assertSame('pending', $this->db
                ->where('transaction_id', $txid)
                ->get('paiements_en_ligne')->row()->statut);

            $this->reparer();
            $r = $this->model->process_order_event($payload, self::$club_id);
            $this->assertSame('completed', $r['status']);
            $this->assertCount(2, $ecritures());
        } finally {
            $this->created_ecriture_ids = array_merge(
                $this->created_ecriture_ids,
                array_column($ecritures(), 'id'));
        }
    }
}
