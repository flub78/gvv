<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Documents archivés
 *
 * La validation d'un document archivé et le réglage de son alerte
 * n'acceptent que POST (jeton CSRF) : un lien piégé ne peut plus valider un
 * document à la place d'un responsable.
 *
 * Requêtes HTTP réelles sur gvv.net (GvvTestHttp). Le document est créé et
 * supprimé par le test.
 */
class ArchivedDocumentsPostObligatoireTest extends TestCase
{
    const DESCRIPTION = 'PHPUnit POST obligatoire';

    private $db;
    private $id;
    private $cookie;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $CI->load->database();
        $this->db = $CI->db;
        $this->tearDown();
        $this->db->insert('archived_documents', array(
            'original_filename' => 'phpunit.pdf',
            'description' => self::DESCRIPTION,
            'file_path' => 'phpunit/absent.pdf',
            'is_current_version' => 1,
            'validation_status' => 'pending',
            'alarm_disabled' => 0,
            'uploaded_by' => 'testadmin',
            'uploaded_at' => date('Y-m-d H:i:s'),
        ));
        $this->id = $this->db->insert_id();
        $this->cookie = GvvTestHttp::login();
        $this->assertNotNull($this->cookie, 'Connexion admin');
    }

    protected function tearDown(): void
    {
        $this->db->where('description', self::DESCRIPTION)
            ->delete('archived_documents');
    }

    private function document()
    {
        return $this->db->where('id', $this->id)
            ->get('archived_documents')->row_array();
    }

    private function url($action)
    {
        return GvvTestHttp::base_url() . "archived_documents/$action/"
            . $this->id;
    }

    /**
     * Scénario: Un simple lien ne valide ni ne refuse un document
     *   Étant donné un administrateur connecté et un document en attente
     *   Quand il ouvre un lien qui valide ou refuse le document, ou qui change son alerte
     *   Alors la demande est refusée avec un message qui l'explique
     *   Et le document est inchangé
     */
    public function testLienNeChangePasLeDocument()
    {
        $avant = $this->document();
        foreach (array('approve', 'reject', 'toggle_alarm') as $action) {
            // Requête sans jeton, comme un lien piégé
            $r = GvvTestHttp::get($this->url($action), $this->cookie,
                array('csrf' => FALSE));
            $this->assertSame(405, $r['status'], $action);
            $this->assertStringContainsString(
                "Aucune donnée n'a été modifiée", $r['body']);
            $this->assertSame($avant, $this->document(), $action);
        }
    }

    /**
     * Scénario: Un responsable valide un document depuis GVV
     *   Étant donné un administrateur connecté et un document en attente
     *   Quand il change l'alerte du document puis le valide depuis GVV
     *   Alors l'alerte est désactivée et le document est validé
     */
    public function testActionsDepuisGvvFonctionnent()
    {
        GvvTestHttp::post($this->url('toggle_alarm'), array(), $this->cookie);
        $this->assertSame(1, (int) $this->document()['alarm_disabled']);

        GvvTestHttp::post($this->url('approve'), array(), $this->cookie);
        $this->assertSame('approved', $this->document()['validation_status']);
    }

    /**
     * Scénario: Un responsable refuse un document depuis GVV
     *   Étant donné un administrateur connecté et un document en attente
     *   Quand il refuse le document en donnant un motif
     *   Alors le document est refusé
     */
    public function testRefusDepuisGvvFonctionne()
    {
        GvvTestHttp::post($this->url('reject'),
            array('rejection_reason' => 'Illisible'), $this->cookie);
        $this->assertSame('rejected', $this->document()['validation_status']);
    }
}
