<?php

use PHPUnit\Framework\TestCase;

/**
 * Adresse du titulaire d'un document archivé, proposée pour le lui envoyer.
 * L'objet proposé et le droit d'envoi sont testés par
 * ArchivedDocumentsSendTest, le message par Playwright
 * (archived-documents-email.spec.js).
 */
class ArchivedDocumentsHolderAddressTest extends TestCase
{
    /** @var object CI instance */
    private $CI;
    /** @var Archived_documents_model */
    private $model;

    private $pilot_login; // pilote créé par le test
    private $type_id;
    private $doc_id;

    protected function setUp(): void
    {
        $this->CI = &get_instance();

        if (!isset($this->CI->gvvmetadata)) {
            $this->CI->gvvmetadata = new MockGvvMetadata();
        }

        $this->CI->db->trans_start();

        if (!class_exists('Common_Model')) {
            require_once APPPATH . 'models/common_model.php';
        }
        if (!class_exists('Archived_documents_model')) {
            require_once APPPATH . 'models/archived_documents_model.php';
        }

        $this->CI->gvv_model = new Archived_documents_model();
        $this->model = $this->CI->gvv_model;

        $this->_create_fixtures();
    }

    protected function tearDown(): void
    {
        $this->CI->db->trans_rollback();
    }

    private function _create_fixtures()
    {
        $ts = time();

        // Pilote créé par le test (annulé avec la transaction) : aucun
        // membre du club testé n'est supposé exister
        $this->pilot_login = 'tad_' . getmypid();
        $this->CI->db->insert('membres', [
            'mlogin' => $this->pilot_login, 'mnom' => 'Archive',
            'mprenom' => 'Pilote', 'memail' => $this->pilot_login . '@test.invalid',
            'msexe' => 'M', 'actif' => 1, 'ext' => 0, 'm25ans' => 0,
        ]);

        $this->CI->db->insert('document_types', [
            'code'           => 'email_test_' . $ts,
            'name'           => 'Type test email',
            'scope'          => 'pilot',
            'required'       => 0,
            'has_expiration' => 0,
            'storage_by_year'=> 0,
            'active'         => 1,
            'display_order'  => 99,
        ]);
        $this->type_id = $this->CI->db->insert_id();

        // Document with description + pilot
        $this->CI->db->insert('archived_documents', [
            'document_type_id'   => $this->type_id,
            'pilot_login'        => $this->pilot_login,
            'section_id'         => null,
            'file_path'          => 'test/email_test.pdf',
            'original_filename'  => 'email_test.pdf',
            'uploaded_by'        => 'test',
            'uploaded_at'        => date('Y-m-d H:i:s'),
            'is_current_version' => 1,
            'validation_status'  => 'approved',
            'description'        => 'Certificat médical',
            'machine_immat'      => 'F-CGVV',
        ]);
        $this->doc_id = $this->CI->db->insert_id();
    }

    /**
     * @feature Documents archivés
     * Scénario: La liste des documents connaît l'adresse de leur titulaire
     *   Étant donné un document rattaché à un pilote qui a une adresse email
     *   Quand on établit la liste des documents
     *   Alors le document y figure avec l'adresse de ce pilote
     */
    public function testGetFilteredDocumentsIncludesPilotEmail()
    {
        $docs = $this->model->get_filtered_documents([]);

        $found = array_filter($docs, function($d) {
            return $d['file_path'] === 'test/email_test.pdf';
        });

        $this->assertNotEmpty($found, 'Le document de test doit être dans la liste');

        $doc = array_values($found)[0];
        $this->assertSame($this->pilot_login . '@test.invalid',
            $doc['pilot_email'], 'adresse du titulaire');
    }
}
