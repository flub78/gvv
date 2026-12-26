<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Envoi par email d'un document archivé, depuis la liste des documents :
 * pages et demandes par HTTP. Aucun email n'est envoyé. Le test crée ses
 * documents et les supprime.
 *
 * @feature Documents archivés
 */
class ArchivedDocumentsSendTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $type;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->db->insert('membres', array('mlogin' => $this->prefixe . 'p',
            'mnom' => 'Dupont' . $this->prefixe, 'mprenom' => 'Jean',
            'memail' => $this->prefixe . '@example.org'));
        $this->db->insert('document_types', array('code' => $this->prefixe,
            'name' => 'Licence ' . $this->prefixe, 'scope' => 'pilot',
            'required' => 0, 'has_expiration' => 0, 'storage_by_year' => 0,
            'active' => 1, 'display_order' => 99));
        $this->type = (int) $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->db->where('document_type_id', $this->type)
            ->delete('archived_documents');
        $this->db->where('id', $this->type)->delete('document_types');
        $this->db->where('mlogin', $this->prefixe . 'p')->delete('membres');
        $this->supprimer_comptes();
    }

    private function creer_document($description, $pilote, $machine)
    {
        $this->db->insert('archived_documents', array(
            'document_type_id' => $this->type, 'pilot_login' => $pilote,
            'file_path' => 'test/' . $this->prefixe . '.pdf',
            'original_filename' => $this->prefixe . '.pdf',
            'uploaded_by' => 'phpunit', 'uploaded_at' => date('Y-m-d H:i:s'),
            'is_current_version' => 1, 'validation_status' => 'approved',
            'description' => $description, 'machine_immat' => $machine));
        return (int) $this->db->insert_id();
    }

    /**
     * Scénario: L'email d'envoi d'un document est préparé pour son titulaire
     *   Étant donné un document décrit, rattaché à un pilote et à un aéronef
     *   Et un document sans description, sans pilote ni aéronef
     *   Quand un membre du conseil affiche la liste des documents
     *   Alors l'objet proposé pour le premier donne sa description, le nom du pilote et l'aéronef
     *   Et le destinataire proposé est le pilote
     *   Et l'objet proposé pour le second est le type du document, sans destinataire
     */
    public function testEmailIsPreparedForDocumentHolder()
    {
        $complet = $this->creer_document('Certificat « médical »',
            $this->prefixe . 'p', 'F-CGVV');
        $minimal = $this->creer_document('', null, null);

        $r = $this->ouvrir('archived_documents/page',
            $this->connecter_role('ca'));
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $r['body']);
        $emails = array();
        foreach ((new DOMXPath($dom))->query('//button[@data-doc-id]') as $b) {
            $emails[(int) $b->getAttribute('data-doc-id')] = array(
                $b->getAttribute('data-subject'),
                $b->getAttribute('data-recipient'));
        }
        $this->assertArrayHasKey($complet, $emails);
        $this->assertArrayHasKey($minimal, $emails);
        $this->assertSame(array('Certificat « médical » - Jean Dupont'
            . $this->prefixe . ' - F-CGVV',
            $this->prefixe . '@example.org'), $emails[$complet]);
        $this->assertSame(array('Licence ' . $this->prefixe, ''),
            $emails[$minimal]);
    }

    /**
     * Scénario: Un simple membre n'envoie pas de document par email
     *   Étant donné un document archivé
     *   Quand un simple membre ou un trésorier demande son envoi par email
     *   Alors l'envoi lui est refusé
     *   Mais un membre du conseil est seulement invité à indiquer un destinataire quand il l'a oublié
     */
    public function testOrdinaryMemberCannotSendDocument()
    {
        $doc = $this->creer_document('Certificat', $this->prefixe . 'p', null);
        $lang = array();
        require APPPATH . 'language/french/archived_documents_lang.php';
        $refus = $lang['archived_documents_email_access_denied'];
        // Sans destinataire : aucun email ne part, même si le droit manque
        $envoyer = function ($role) use ($doc) {
            return html_entity_decode(GvvTestHttp::post(
                $this->url("archived_documents/send_email/$doc"),
                array('recipients' => '', 'subject' => 'Test', 'body' => 'Test'),
                $this->connecter_role($role))['body'], ENT_QUOTES, 'UTF-8');
        };
        foreach (array(null, 'tresorier') as $role) {
            $this->assertStringContainsString(
                $refus, $envoyer($role), $role ?: 'membre');
        }
        $reponse = $envoyer('ca');
        $this->assertStringNotContainsString($refus, $reponse);
        $this->assertStringContainsString('Destinataires', $reponse);
    }
}
