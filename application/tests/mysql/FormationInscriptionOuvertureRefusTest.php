<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Formation
 *
 * Refus d'ouvrir une formation, par HTTP sur gvv.net. Le test crée son
 * programme et son inscription, et les supprime.
 */
class FormationInscriptionOuvertureRefusTest extends TestCase
{
    private $db;
    private $programme_id;
    private $cookie;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $code = 'test_refus_' . time() . '_' . rand(1000, 9999);
        $this->db->insert('formation_programmes', array(
            'code' => $code,
            'titre' => 'Programme de test ' . $code,
            'contenu_markdown' => '# Test',
            'version' => 1,
            'statut' => 'actif',
            'date_creation' => date('Y-m-d H:i:s'),
        ));
        $this->programme_id = (int) $this->db->insert_id();
        $this->db->insert('formation_inscriptions', array(
            'pilote_id' => 'asterix',
            'programme_id' => $this->programme_id,
            'version_programme' => 1,
            'statut' => 'ouverte',
            'date_ouverture' => date('Y-m-d'),
            'commentaires' => 'Test refus ' . $code,
        ));
    }

    protected function tearDown(): void
    {
        if ($this->cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $this->cookie);
        }
        $this->db->where('programme_id', $this->programme_id)->delete('formation_inscriptions');
        $this->db->where('id', $this->programme_id)->delete('formation_programmes');
    }

    /**
     * Scénario: Ouvrir une seconde fois la même formation à un pilote est refusé avec un message
     *   Étant donné un pilote qui suit déjà une formation ouverte
     *   Quand un responsable ouvre pour ce pilote une nouvelle inscription à la même formation
     *   Alors l'inscription n'est pas créée
     *   Et un message lui explique que ce pilote a déjà cette formation ouverte
     */
    public function testOuverture_DejaOuverte_RefusAvecMessage()
    {
        $this->cookie = GvvTestHttp::login('testadmin', 'password');
        $this->assertNotEmpty($this->cookie);

        $response = GvvTestHttp::post(GvvTestHttp::base_url() . 'formation_inscriptions/store', array(
            'pilote_id' => 'asterix',
            'programme_id' => $this->programme_id,
            'instructeur_referent_id' => '',
            'date_ouverture' => date('Y-m-d'),
            'commentaire' => 'seconde ouverture',
        ), $this->cookie);

        $this->assertSame(200, $response['status']);
        $this->assertStringContainsString('id="erreur-ouverture"', $response['body']);
        $this->assertStringContainsString('déjà une formation ouverte pour ce programme', $response['body']);
        $this->assertSame(1, $this->db->where('programme_id', $this->programme_id)
            ->count_all_results('formation_inscriptions'));
    }
}
