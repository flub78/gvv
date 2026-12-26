<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Acceptation de documents
 *
 * Les décisions sur les documents à accepter n'acceptent que POST (jeton
 * CSRF) : un lien piégé ne peut plus faire accepter un document à un membre
 * connecté, ni activer un document du club.
 *
 * Requêtes HTTP réelles sur gvv.net (GvvTestHttp). Le document, destiné au
 * seul membre de test, est créé et supprimé par le test.
 */
class AcceptationsPostObligatoireTest extends TestCase
{
    const TITRE = 'PHPUnit POST obligatoire';
    const MEMBRE = 'testuser';

    private $db;
    private $item_id;
    private $record_id;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $CI->load->database();
        $this->db = $CI->db;
        $this->nettoyer();

        // Inactif et sans caractère bloquant : sans effet sur les autres
        // tests qui utilisent le même membre
        $this->db->insert('acceptance_items', array(
            'title' => self::TITRE,
            'category' => 'document',
            'target_type' => 'internal',
            'mandatory_level' => 'optional',
            'target_user_login' => self::MEMBRE,
            'active' => 0,
            'created_by' => 'testadmin',
            'created_at' => date('Y-m-d H:i:s'),
        ));
        $this->item_id = $this->db->insert_id();
        $this->db->insert('acceptance_records', array(
            'item_id' => $this->item_id,
            'user_login' => self::MEMBRE,
            'status' => 'accepted',
            'acted_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
        ));
        $this->record_id = $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
    }

    private function nettoyer()
    {
        $items = $this->db->where('title', self::TITRE)
            ->get('acceptance_items')->result_array();
        foreach ($items as $item) {
            $this->db->where('source_type', 'acceptance_item')
                ->where('source_ref', (string) $item['id'])
                ->delete('motd_messages');
            $this->db->where('item_id', $item['id'])
                ->delete('acceptance_records');
            $this->db->where('id', $item['id'])->delete('acceptance_items');
        }
    }

    private function actif()
    {
        return (int) $this->db->where('id', $this->item_id)
            ->get('acceptance_items')->row()->active;
    }

    private function statut()
    {
        return $this->db->where('id', $this->record_id)
            ->get('acceptance_records')->row()->status;
    }

    private function connexion($utilisateur)
    {
        $cookie = GvvTestHttp::login($utilisateur);
        $this->assertNotNull($cookie, "Connexion de $utilisateur");
        return $cookie;
    }

    private function ouvrir_lien($route, $cookie)
    {
        // Requête sans jeton, comme un lien piégé
        $response = GvvTestHttp::get(GvvTestHttp::base_url() . $route,
            $cookie, array('csrf' => FALSE));
        $this->assertSame(405, $response['status'], $route);
        $this->assertStringContainsString("Aucune donnée n'a été modifiée",
            $response['body']);
    }

    /**
     * Scénario: Un simple lien ne décide pas à la place du membre
     *   Étant donné un membre connecté et un document déjà accepté par lui
     *   Quand il ouvre un lien qui accepte ou refuse ce document
     *   Alors la demande est refusée avec un message qui l'explique
     *   Et sa décision est inchangée
     */
    public function testLienNeDecidePasPourLeMembre()
    {
        $this->db->where('id', $this->item_id)
            ->update('acceptance_items', array('active' => 1));
        $cookie = $this->connexion(self::MEMBRE);

        $this->ouvrir_lien('acceptance/refuse/' . $this->item_id, $cookie);
        $this->assertSame('accepted', $this->statut());

        $this->db->where('id', $this->record_id)
            ->update('acceptance_records', array('status' => 'pending'));
        $this->ouvrir_lien('acceptance/accept/' . $this->item_id, $cookie);
        $this->assertSame('pending', $this->statut());
    }

    /**
     * Scénario: Un simple lien ne change ni un document ni une acceptation
     *   Étant donné un administrateur connecté
     *   Et un document inactif, déjà accepté par un membre
     *   Quand il ouvre un lien qui active le document ou annule l'acceptation
     *   Alors la demande est refusée avec un message qui l'explique
     *   Et le document reste inactif et l'acceptation est conservée
     */
    public function testLienNeChangeRienPourLAdministrateur()
    {
        $cookie = $this->connexion('testadmin');

        $this->ouvrir_lien('acceptance_admin/toggle_active/' . $this->item_id,
            $cookie);
        $this->assertSame(0, $this->actif());

        $this->ouvrir_lien('acceptance_admin/reset_approval/'
            . $this->record_id, $cookie);
        $this->assertSame('accepted', $this->statut());
    }

    /**
     * Scénario: L'administrateur agit depuis les écrans de GVV
     *   Étant donné un administrateur connecté
     *   Et un document inactif, déjà accepté par un membre
     *   Quand il active le document puis annule l'acceptation depuis GVV
     *   Alors le document est actif
     *   Et le membre doit de nouveau se prononcer
     */
    public function testLesActionsDeLAdministrateurFonctionnent()
    {
        $cookie = $this->connexion('testadmin');
        $base = GvvTestHttp::base_url() . 'acceptance_admin/';

        GvvTestHttp::post($base . 'toggle_active/' . $this->item_id,
            array(), $cookie);
        $this->assertSame(1, $this->actif());

        GvvTestHttp::post($base . 'reset_approval/' . $this->record_id,
            array(), $cookie);
        $this->assertSame('pending', $this->statut());
    }
}
