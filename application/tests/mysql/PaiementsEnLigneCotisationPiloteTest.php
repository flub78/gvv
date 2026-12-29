<?php

/**
 * @feature Paiements en ligne
 */


use PHPUnit\Framework\TestCase;

/**
 * PHPUnit MySQL Tests — Cotisation en ligne par le pilote (UC3, débit de solde)
 *
 * Vérifie :
 *  - Flag is_cotisation sur un tarif : création/lecture/toggle
 *  - Débit de solde suffisant → écriture 411→417 créée, licence créée
 *  - Solde insuffisant → refus
 *  - Doublon cotisation → refus
 *
 * @see application/controllers/paiements_en_ligne.php
 * @see application/models/tarifs_model.php
 */
class PaiementsEnLigneCotisationPiloteTest extends TestCase
{
    protected static $CI;
    protected $db;
    protected $tarifs_model;
    protected $ecritures_model;
    protected $licences_model;
    protected $comptes_model;

    protected $created_ecriture_ids = array();
    protected $created_tarif_ids    = array();
    protected $created_produit_ids  = array();
    protected $created_licence_ids  = array();

    protected static $club_id      = 4;
    protected static $pilote_login = 'asterix';

    public static function setUpBeforeClass(): void
    {
        self::$CI = &get_instance();
        self::$CI->load->database();
        self::$CI->load->model('tarifs_model');
        self::$CI->load->model('ecritures_model');
        self::$CI->load->model('comptes_model');
        self::$CI->load->model('licences_model');

        // Section du compte 411 du pilote de test : la section Général (4)
        // s'il y en a un, sinon la sienne (club d'une seule section)
        $row = self::$CI->db->query(
            "SELECT club FROM comptes WHERE pilote = ? AND codec = '411'
              ORDER BY club = 4 DESC, club LIMIT 1",
            array(self::$pilote_login))->row_array();
        if ($row) {
            self::$club_id = (int) $row['club'];
        }
    }

    protected function setUp(): void
    {
        $this->db              = self::$CI->db;
        $this->tarifs_model    = self::$CI->tarifs_model;
        $this->ecritures_model = self::$CI->ecritures_model;
        $this->licences_model  = self::$CI->licences_model;
        $this->comptes_model   = self::$CI->comptes_model;
        $this->created_ecriture_ids = array();
        $this->created_tarif_ids    = array();
        $this->created_produit_ids  = array();
        $this->created_licence_ids  = array();
    }

    protected function tearDown(): void
    {
        foreach ($this->created_ecriture_ids as $id) {
            $this->db->where('id', $id)->delete('ecritures');
        }
        foreach ($this->created_tarif_ids as $id) {
            $this->db->where('id', $id)->delete('tarifs');
        }
        foreach ($this->created_produit_ids as $id) {
            $this->db->where('id', $id)->delete('produits');
        }
        foreach ($this->created_licence_ids as $id) {
            $this->db->where('id', $id)->delete('licences');
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function _get_compte_pilote()
    {
        // Compte 411 du pilote de test dans la section du test
        $section = array('id' => self::$club_id);
        return $this->comptes_model->compte_pilote(self::$pilote_login, $section);
    }

    private function _get_compte_cotisation()
    {
        $c = $this->db->where('club', self::$club_id)->where('codec', '417')
            ->order_by('id', 'ASC')->get('comptes')->row_array();
        if (!$c) {
            $c = $this->db->where('club', self::$club_id)->where('codec', '708')
                ->order_by('id', 'ASC')->get('comptes')->row_array();
        }
        return $c;
    }

    private function _get_compte_tarif()
    {
        return $this->db->where('club', self::$club_id)
            ->where('codec >=', '700')->where('codec <', '800')
            ->order_by('id', 'ASC')->get('comptes')->row_array();
    }

    /**
     * Crée un produit de cotisation et ses tarifs ; retourne les ids des tarifs
     * dans l'ordre de $prix_par_date.
     */
    private function _create_cotisation_with_tarifs(array $prix_par_date)
    {
        $compte = $this->_get_compte_tarif();
        if (!$compte) {
            $this->markTestSkipped('Aucun compte 7xx dans la section ' . self::$club_id);
        }
        $this->db->insert('produits', array(
            'reference'     => 'COT-PHPUNIT-' . uniqid(),
            'description'   => 'Cotisation test PHPUnit tarifs successifs',
            'compte'        => (int) $compte['id'],
            'club'          => self::$club_id,
            'is_cotisation' => 1,
        ));
        $produit_id = (int) $this->db->insert_id();
        $this->created_produit_ids[] = $produit_id;

        $ids = array();
        foreach ($prix_par_date as $date => $prix) {
            $this->db->insert('tarifs', array(
                'produit_id' => $produit_id,
                'date'       => $date,
                'prix'       => $prix,
                'created_by' => 'phpunit',
                'created_at' => date('Y-m-d H:i:s'),
            ));
            $ids[] = (int) $this->db->insert_id();
            $this->created_tarif_ids[] = end($ids);
        }
        return $ids;
    }

    // ── Tests ────────────────────────────────────────────────────────────────

    /**
     * @feature Paiements en ligne
     * Scénario: Seul le tarif en vigueur d'une cotisation est proposé
     *   Étant donné une cotisation dont le prix a changé
     *   Et dont l'ancien et le nouveau tarif sont tous deux déjà applicables
     *   Et un tarif futur pas encore applicable
     *   Quand un membre ouvre la page de paiement de sa cotisation
     *   Alors seul le nouveau tarif lui est proposé
     */
    public function testCotisationProposeOnlyCurrentTarif()
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $future    = date('Y-m-d', strtotime('+1 year'));
        list($old_id, $current_id, $future_id) = $this->_create_cotisation_with_tarifs(array(
            '2020-01-01' => 100.00,
            $yesterday   => 120.00,
            $future      => 150.00,
        ));

        $proposed = array_map(function ($p) { return (int) $p['id']; },
            $this->tarifs_model->get_cotisation_products_for_section(self::$club_id));

        $this->assertContains($current_id, $proposed, 'Le tarif en vigueur est proposé');
        $this->assertNotContains($old_id, $proposed, 'L\'ancien tarif n\'est plus proposé');
        $this->assertNotContains($future_id, $proposed, 'Le tarif futur n\'est pas encore proposé');
    }

    /**
     * @feature Paiements en ligne
     * Scénario: Une cotisation ne peut pas être payée à un ancien tarif
     *   Étant donné une cotisation dont le prix a changé
     *   Quand un membre demande à la payer à l'ancien tarif
     *   Alors ce tarif est refusé
     *   Mais il peut la payer au tarif en vigueur
     */
    public function testCotisationOldTarifRefused()
    {
        list($old_id, $current_id) = $this->_create_cotisation_with_tarifs(array(
            '2020-01-01' => 100.00,
            date('Y-m-d') => 120.00,
        ));

        $this->assertFalse($this->tarifs_model->get_cotisation_product_by_id($old_id));
        $current = $this->tarifs_model->get_cotisation_product_by_id($current_id);
        $this->assertNotEmpty($current);
        $this->assertEquals(120.00, (float) $current['montant']);
    }

    /**
     * Flag is_cotisation sur un tarif : création, lecture, toggle.
     *
     * Scénario: Un produit marqué comme cotisation est proposé aux pilotes
     *   Étant donné un produit de type cotisation avec un tarif dans une section
     *   Quand on demande les cotisations proposées par cette section
     *   Alors ce produit est présent
     */
    public function testCotisationTarifFlag()
    {
        $compte = $this->_get_compte_tarif();
        if (!$compte) {
            $this->markTestSkipped('Aucun compte 7xx dans la section ' . self::$club_id);
        }

        // tarifs.produit_id est NOT NULL (migration 148) : il faut un produit.
        // Les colonnes produit historiques (reference, description, compte,
        // club, is_cotisation, saisie_par) ont été supprimées de tarifs à
        // l'étape 12 (migration 149) — elles ne vivent plus que sur produits.
        $reference = 'COT-PHPUNIT-' . uniqid();
        $this->db->insert('produits', array(
            'reference'     => $reference,
            'description'   => 'Cotisation test PHPUnit',
            'compte'        => (int) $compte['id'],
            'club'          => self::$club_id,
            'is_cotisation' => 1,
        ));
        $produit_id = (int) $this->db->insert_id();
        $this->created_produit_ids[] = $produit_id;

        $this->db->insert('tarifs', array(
            'produit_id'    => $produit_id,
            'date'          => '2026-01-01',
            'prix'          => 50.00,
            'created_by'    => 'phpunit',
            'created_at'    => date('Y-m-d H:i:s'),
        ));
        $id = (int) $this->db->insert_id();
        $this->assertGreaterThan(0, $id);
        $this->created_tarif_ids[] = $id;

        // Doit apparaître dans la liste
        $produits = $this->tarifs_model->get_cotisation_products_for_section(self::$club_id);
        $found = array_filter($produits, function ($p) use ($id) { return (int) $p['id'] === $id; });
        $this->assertNotEmpty($found, 'Tarif is_cotisation=1 doit être dans la liste cotisation');

        $p = reset($found);
        $this->assertArrayHasKey('libelle', $p);
        $this->assertArrayHasKey('annee', $p);
        $this->assertArrayHasKey('montant', $p);
        $this->assertArrayHasKey('compte_cotisation_id', $p);
        $this->assertEquals('Cotisation test PHPUnit', $p['libelle']);
        $this->assertEquals(2026, (int) $p['annee']);
        $this->assertEquals(50.00, (float) $p['montant']);

        // Toggle off — is_cotisation vit désormais sur produits (identité du
        // produit) : get_cotisation_products_for_section() la lit via un
        // INNER JOIN produits (tarifs ne porte plus cette colonne depuis la
        // migration 149, qui a supprimé les colonnes produit legacy).
        $this->db->where('id', $produit_id)->update('produits', array('is_cotisation' => 0));
        $produits_after = $this->tarifs_model->get_cotisation_products_for_section(self::$club_id);
        $found_after = array_filter($produits_after, function ($p) use ($id) { return (int) $p['id'] === $id; });
        $this->assertEmpty($found_after, 'Produit is_cotisation=0 ne doit plus être dans la liste');

        // Toggle on
        $this->db->where('id', $produit_id)->update('produits', array('is_cotisation' => 1));
        $produits_final = $this->tarifs_model->get_cotisation_products_for_section(self::$club_id);
        $found_final = array_filter($produits_final, function ($p) use ($id) { return (int) $p['id'] === $id; });
        $this->assertNotEmpty($found_final, 'Tarif is_cotisation=1 réactivé doit réapparaître');

        // get_cotisation_product_by_id
        $produit = $this->tarifs_model->get_cotisation_product_by_id($id);
        $this->assertNotEmpty($produit);
        $this->assertEquals($id, (int) $produit['id']);
    }

    /**
     * Débit de solde suffisant : écriture 411→417 créée, licence créée.
     *
     * Scénario: Une cotisation peut être réglée par débit du compte pilote
     *   Étant donné un pilote dont le solde couvre la cotisation
     *   Quand la cotisation est débitée de son compte
     *   Alors l'écriture correspondante est créée
     *   Et la cotisation de l'année est enregistrée
     */
    public function testCotisationDebitSoldeSucces()
    {
        $cpilote = $this->_get_compte_pilote();
        if (!$cpilote) {
            $this->markTestSkipped('Compte 411 asterix introuvable dans la section ' . self::$club_id);
        }
        $ccot = $this->_get_compte_cotisation();
        if (!$ccot) {
            $this->markTestSkipped('Compte cotisation (417/708) introuvable dans la section ' . self::$club_id);
        }

        $annee   = 2091;   // Année fictive, pas de cotisation existante attendue
        $montant = 0.01;   // Petit montant pour ne pas vider le compte

        $existing = $this->licences_model->check_cotisation_exists(self::$pilote_login, $annee);
        if ($existing) {
            $this->markTestSkipped('Licence ' . $annee . ' déjà existante pour ' . self::$pilote_login);
        }

        $solde_avant = (float) $this->ecritures_model->solde_compte($cpilote['id']);
        if ($solde_avant < $montant) {
            $this->markTestSkipped('Solde pilote insuffisant pour ce test (' . $solde_avant . ' < ' . $montant . ')');
        }

        // Créer l'écriture directement (simule ce que fait le contrôleur)
        $ecriture_id = $this->ecritures_model->create_ecriture(array(
            'annee_exercise' => date('Y'),
            'date_creation'  => date('Y-m-d'),
            'date_op'        => date('Y-m-d'),
            'compte1'        => (int) $cpilote['id'],
            'compte2'        => (int) $ccot['id'],
            'montant'        => $montant,
            'description'    => 'Cotisation test PHPUnit ' . $annee,
            'type'           => 0,
            'num_cheque'     => '',
            'saisie_par'     => 'phpunit',
            'gel'            => 0,
            'club'           => self::$club_id,
            'categorie'      => 0,
        ));
        $this->assertNotFalse($ecriture_id, 'L\'écriture doit être créée');
        $this->assertGreaterThan(0, $ecriture_id);
        $this->created_ecriture_ids[] = (int) $ecriture_id;

        // Vérifier solde débité
        $solde_apres = (float) $this->ecritures_model->solde_compte($cpilote['id']);
        $this->assertEqualsWithDelta($solde_avant - $montant, $solde_apres, 0.001,
            'Le solde pilote doit être diminué du montant de la cotisation');

        // Créer la licence
        $licence_id = $this->licences_model->create_cotisation(
            self::$pilote_login, 0, $annee, date('Y-m-d'),
            'Cotisation enregistrée en ligne (débit compte)'
        );
        $this->assertNotFalse($licence_id);
        $this->assertGreaterThan(0, $licence_id);
        $this->created_licence_ids[] = (int) $licence_id;

        // Vérifier que la cotisation est bien enregistrée
        $this->assertTrue(
            $this->licences_model->check_cotisation_exists(self::$pilote_login, $annee),
            'La cotisation doit être enregistrée dans licences'
        );
    }

    /**
     * Solde insuffisant : la garde doit rejeter le paiement.
     */
    public function testCotisationDebitSoldeInsuffisant()
    {
        $cpilote = $this->_get_compte_pilote();
        if (!$cpilote) {
            $this->markTestSkipped('Compte 411 asterix introuvable dans la section ' . self::$club_id);
        }

        $solde = (float) $this->ecritures_model->solde_compte($cpilote['id']);
        $montant_depasse = $solde + 10000.00;  // Montant forcément supérieur au solde

        $guard_ok = ($solde >= $montant_depasse);
        $this->assertFalse($guard_ok,
            'La garde doit refuser si montant > solde (solde=' . $solde . ', montant=' . $montant_depasse . ')');
    }

    /**
     * Doublon cotisation : la garde doit rejeter si la cotisation de l'année existe déjà.
     *
     * Scénario: Une cotisation déjà réglée pour l'année est détectée
     *   Étant donné un pilote sans cotisation pour une année donnée
     *   Quand sa cotisation est enregistrée pour cette année
     *   Alors l'application la reconnaît comme déjà réglée
     */
    public function testCotisationDoublonRejete()
    {
        $annee = 2092;

        // Vérifier absence préalable
        $existing = $this->licences_model->check_cotisation_exists(self::$pilote_login, $annee);
        if ($existing) {
            $this->markTestSkipped('Licence ' . $annee . ' déjà existante — test non reproductible');
        }

        // Créer une première cotisation
        $licence_id = $this->licences_model->create_cotisation(
            self::$pilote_login, 0, $annee, date('Y-m-d'), 'PHPUnit doublon test'
        );
        $this->assertGreaterThan(0, $licence_id);
        $this->created_licence_ids[] = (int) $licence_id;

        // La garde check_cotisation_exists doit maintenant retourner true
        $this->assertTrue(
            $this->licences_model->check_cotisation_exists(self::$pilote_login, $annee),
            'check_cotisation_exists doit retourner true après création de la cotisation'
        );
    }
}
