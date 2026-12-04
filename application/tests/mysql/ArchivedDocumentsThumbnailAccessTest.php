<?php

use PHPUnit\Framework\TestCase;

/**
 * Vignettes et aperçus des documents archivés et des justificatifs, servis par
 * des routes qui contrôlent les droits (plan multi-clubs, lot 1, étape 4).
 *
 * Tests HTTP contre gvv.net, avec les utilisateurs de test. Le test crée ses
 * types de documents, ses documents, son justificatif et leurs fichiers dans
 * un répertoire qui lui est propre, et supprime le tout en tearDown, y compris
 * les vignettes générées par le serveur et un éventuel document déposé.
 *
 * @feature Documents archivés
 */
class ArchivedDocumentsThumbnailAccessTest extends TestCase
{
    const PDF_FIXTURE = 'data/attachments/documents/small_invoice_90kb.pdf';

    private $db;
    private $marker;
    private $dir_ref;
    private $type_ids = array();
    private $doc_ids = array();
    private $attachment_id;
    private $cookies = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $this->marker = 'test_vignettes_' . time() . '_' . rand(1000, 9999);
        $this->dir_ref = 'documents/' . $this->marker . '/';
        $dir = gvv_upload_path($this->dir_ref);

        copy(APPPATH . 'tests/' . self::PDF_FIXTURE, $dir . 'personnel.pdf');
        copy(APPPATH . 'tests/' . self::PDF_FIXTURE, $dir . 'prive.pdf');
        copy(APPPATH . 'tests/' . self::PDF_FIXTURE, $dir . 'justificatif.pdf');
        file_put_contents($dir . 'page.html', '<html><body><script>document.title="x"</script></body></html>');

        $this->type_ids['pilot'] = $this->add_type('pilot', 0);
        $this->type_ids['private'] = $this->add_type('club', 1);

        $this->doc_ids['personnel'] = $this->add_doc($this->type_ids['pilot'], 'testuser', 'personnel.pdf', 'application/pdf');
        $this->doc_ids['html'] = $this->add_doc($this->type_ids['pilot'], 'testuser', 'page.html', 'text/html');
        $this->doc_ids['prive'] = $this->add_doc($this->type_ids['private'], null, 'prive.pdf', 'application/pdf');

        $this->db->insert('attachments', array(
            'referenced_table' => 'ecritures',
            'referenced_id'    => '0',
            'description'      => $this->marker,
            'file'             => $this->dir_ref . 'justificatif.pdf',
            'club'             => 0,
        ));
        $this->attachment_id = $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $cookie);
        }
        // Document éventuellement déposé par le test de dépôt
        $uploaded = $this->db->where('description', $this->marker)->get('archived_documents')->result_array();
        foreach ($uploaded as $doc) {
            $file = gvv_file_path('uploads', $doc['file_path']);
            if ($file) {
                @unlink($file);
                @unlink(dirname($file) . '/thumb_' . pathinfo($file, PATHINFO_FILENAME) . '.jpg');
            }
            $this->doc_ids[] = $doc['id'];
        }
        if ($this->doc_ids) {
            $this->db->where_in('id', array_values($this->doc_ids))->delete('archived_documents');
        }
        if ($this->type_ids) {
            $this->db->where_in('id', array_values($this->type_ids))->delete('document_types');
        }
        if ($this->attachment_id) {
            $this->db->where('id', $this->attachment_id)->delete('attachments');
        }
        $dir = Gvv_storage::racine('uploads') . '/' . $this->dir_ref;
        if (is_dir($dir)) {
            foreach (glob($dir . '*') as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    private function add_type($scope, $is_private)
    {
        $this->db->insert('document_types', array(
            'code'          => 'tv' . substr(md5($this->marker), 0, 8) . '_' . $scope,
            'name'          => 'Test vignettes ' . $scope,
            'scope'         => $scope,
            'required'      => 0,
            'has_expiration' => 0,
            'active'        => 1,
            'is_private'    => $is_private,
            'created_by'    => 'phpunit',
            'created_at'    => date('Y-m-d H:i:s'),
        ));
        return $this->db->insert_id();
    }

    private function add_doc($type_id, $pilot_login, $file, $mime)
    {
        $this->db->insert('archived_documents', array(
            'document_type_id'  => $type_id,
            'pilot_login'       => $pilot_login,
            'file_path'         => $this->dir_ref . $file,
            'original_filename' => $file,
            'description'       => 'fixture ' . $this->marker,
            'uploaded_by'       => 'phpunit',
            'uploaded_at'       => date('Y-m-d H:i:s'),
            'is_current_version' => 1,
            'mime_type'         => $mime,
            'validation_status' => 'approved',
        ));
        return $this->db->insert_id();
    }

    private function login($user)
    {
        $cookie = GvvTestHttp::login($user, 'password');
        $this->assertNotEmpty($cookie, "connexion de $user");
        $this->cookies[] = $cookie;
        return $cookie;
    }

    private function get($route, $cookie)
    {
        return GvvTestHttp::get(GvvTestHttp::base_url() . $route, $cookie);
    }

    private function header($response, $name)
    {
        foreach ($response['headers'] as $h) {
            if (stripos($h, $name . ':') === 0) {
                return trim(substr($h, strlen($name) + 1));
            }
        }
        return null;
    }

    private function assertJpeg($response, $message)
    {
        $this->assertSame(200, $response['status'], $message);
        $this->assertSame('image/jpeg', $this->header($response, 'Content-Type'), $message);
        $this->assertSame("\xFF\xD8", substr($response['body'], 0, 2), $message);
    }

    /**
     * Scénario: Un membre voit la vignette de son propre document
     *   Étant donné un document PDF personnel d'un membre, sans vignette encore
     *   Quand ce membre affiche la vignette du document
     *   Alors la vignette est produite et affichée
     *   Et une vignette déjà reçue n'est pas renvoyée tant qu'elle n'a pas changé
     */
    public function testThumbnail_OwnerSeesThumbnailOfOwnPdf()
    {
        $cookie = $this->login('testuser');
        $route = 'archived_documents/thumbnail/' . $this->doc_ids['personnel'];
        $first = $this->get($route, $cookie);
        $this->assertJpeg($first, 'propriétaire');

        $etag = $this->header($first, 'ETag');
        $this->assertNotEmpty($etag);
        $again = GvvTestHttp::get(GvvTestHttp::base_url() . $route, $cookie,
            array('headers' => "If-None-Match: $etag\r\n"));
        $this->assertSame(304, $again['status']);
        $this->assertSame('', $again['body']);
    }

    /**
     * Scénario: Un membre ne voit pas la vignette du document personnel d'un autre
     *   Étant donné un document PDF personnel d'un membre
     *   Quand un autre membre, sans responsabilité au club, demande sa vignette
     *   Alors la vignette ne lui est pas montrée
     */
    public function testThumbnail_OtherMemberIsRefused()
    {
        $cookie = $this->login('testplanchiste');
        $response = $this->get('archived_documents/thumbnail/' . $this->doc_ids['personnel'], $cookie);
        $this->assertSame(404, $response['status']);
        $this->assertNotSame("\xFF\xD8", substr($response['body'], 0, 2));
    }

    /**
     * Scénario: La vignette d'un document privé est réservée au bureau
     *   Étant donné un document du club d'un type privé
     *   Quand un membre qui n'est pas au bureau demande sa vignette
     *   Alors elle ne lui est pas montrée
     *   Mais un membre du bureau la voit
     */
    public function testThumbnail_PrivateDocumentReservedToBureau()
    {
        $route = 'archived_documents/thumbnail/' . $this->doc_ids['prive'];
        $this->assertSame(404, $this->get($route, $this->login('testuser'))['status']);
        $this->assertJpeg($this->get($route, $this->login('testbureau')), 'bureau');
    }

    /**
     * Scénario: Le document personnel d'un membre n'est ouvert que par lui et les responsables
     *   Étant donné un document PDF personnel d'un membre
     *   Quand un autre membre, sans responsabilité au club, demande à le voir, l'afficher ou le télécharger
     *   Alors il est renvoyé vers ses propres documents, sans recevoir le fichier
     *   Mais le propriétaire le télécharge
     *   Et un membre du conseil d'administration le télécharge aussi
     */
    public function testPersonalDocument_ViewPreviewDownloadReservedToOwnerAndAdmins()
    {
        $id = $this->doc_ids['personnel'];
        $other = $this->login('testplanchiste');
        foreach (array('view', 'preview', 'download') as $action) {
            $response = $this->get('archived_documents/' . $action . '/' . $id, $other);
            $this->assertSame(302, $response['status'], $action);
            $this->assertStringContainsString('archived_documents/my_documents', (string) $response['location'], $action);
            $this->assertStringNotContainsString('%PDF', $response['body'], $action);
        }
        foreach (array('testuser' => 'propriétaire', 'testca' => 'conseil') as $user => $who) {
            $response = $this->get('archived_documents/download/' . $id, $this->login($user));
            $this->assertSame(200, $response['status'], $who);
            $this->assertStringStartsWith('%PDF', $response['body'], $who);
        }
    }

    /**
     * Scénario: Un document téléchargé garde son nom d'origine, accents compris
     *   Étant donné un document personnel déposé sous un nom accentué
     *   Quand son propriétaire le télécharge
     *   Alors le fichier lui est proposé sous ce nom exact
     *   Et les navigateurs anciens reçoivent un nom sans accent, lisible
     */
    public function testDownload_KeepsAccentedOriginalFilename()
    {
        $id = $this->doc_ids['personnel'];
        $this->db->where('id', $id)->update('archived_documents', array('original_filename' => 'Certificat médical.pdf'));
        $response = $this->get('archived_documents/download/' . $id, $this->login('testuser'));
        $this->assertSame(200, $response['status']);
        $disposition = (string) $this->header($response, 'Content-Disposition');
        $this->assertStringContainsString("filename*=UTF-8''Certificat%20m%C3%A9dical.pdf", $disposition);
        $this->assertRegExp('/filename="Certificat m_+dical\.pdf"/', $disposition);
    }

    /**
     * Scénario: Le fichier d'un document privé est réservé au bureau
     *   Étant donné un document du club d'un type privé
     *   Quand un membre qui n'est pas au bureau demande à l'afficher ou le télécharger
     *   Alors le fichier ne lui est pas envoyé
     *   Mais un membre du bureau le télécharge
     */
    public function testPrivateDocument_FileReservedToBureau()
    {
        $id = $this->doc_ids['prive'];
        $member = $this->login('testuser');
        foreach (array('preview', 'download') as $action) {
            $response = $this->get('archived_documents/' . $action . '/' . $id, $member);
            $this->assertStringNotContainsString('%PDF', $response['body'], $action);
            $this->assertNotSame('application/pdf', $this->header($response, 'Content-Type'), $action);
        }
        $response = $this->get('archived_documents/download/' . $id, $this->login('testbureau'));
        $this->assertSame(200, $response['status']);
        $this->assertStringStartsWith('%PDF', $response['body']);
    }

    /**
     * Scénario: Un document qui n'est ni une image ni un PDF est téléchargé, pas affiché
     *   Étant donné un document personnel au format HTML, enregistré avant que
     *     ce format ne soit refusé
     *   Quand son propriétaire demande à l'afficher
     *   Alors le fichier lui est proposé en téléchargement
     *   Et le navigateur ne l'interprète pas comme une page
     *   Mais un document PDF s'affiche dans le navigateur
     */
    public function testPreview_NonImageNonPdfIsDownloadedNotDisplayed()
    {
        $cookie = $this->login('testuser');
        $html = $this->get('archived_documents/preview/' . $this->doc_ids['html'], $cookie);
        $this->assertSame(200, $html['status']);
        $this->assertStringStartsWith('attachment', $this->header($html, 'Content-Disposition'));
        $this->assertSame('application/octet-stream', $this->header($html, 'Content-Type'));
        $this->assertSame('nosniff', $this->header($html, 'X-Content-Type-Options'));

        $pdf = $this->get('archived_documents/preview/' . $this->doc_ids['personnel'], $cookie);
        $this->assertStringStartsWith('inline', $this->header($pdf, 'Content-Disposition'));
        $this->assertSame('application/pdf', $this->header($pdf, 'Content-Type'));
    }

    /**
     * Scénario: Le dépôt d'une page HTML est refusé avec un message
     *   Étant donné un membre qui ajoute un document personnel
     *   Quand le fichier choisi est une page HTML
     *   Alors le dépôt est refusé
     *   Et le membre voit que ce type de fichier n'est pas autorisé
     */
    public function testUpload_HtmlFileIsRefusedWithMessage()
    {
        $cookie = $this->login('testuser');
        $response = GvvTestHttp::post_multipart(
            GvvTestHttp::base_url() . 'archived_documents/formValidation/' . CREATION,
            array(
                'document_type_id' => $this->type_ids['pilot'],
                'description'      => $this->marker,
                'source'           => 'pilot',
            ),
            array('userfile' => array(
                'path' => Gvv_storage::racine('uploads') . '/' . $this->dir_ref . 'page.html',
                'type' => 'text/html',
                'filename' => 'page.html',
            )),
            $cookie
        );
        $this->assertSame(200, $response['status']);
        $this->assertStringContainsString('pas autoris', html_entity_decode($response['body'], ENT_QUOTES, 'UTF-8'));
        $this->assertSame(0, $this->db->where('description', $this->marker)->count_all_results('archived_documents'));
    }

    /**
     * Scénario: La vignette d'un justificatif est réservée à ceux qui voient les justificatifs
     *   Étant donné un justificatif comptable au format PDF
     *   Quand un membre du bureau demande sa vignette
     *   Alors elle est affichée
     *   Mais un simple membre ne la voit pas
     */
    public function testAttachmentThumbnail_ReservedToBureau()
    {
        $route = 'attachments/thumbnail/' . $this->attachment_id;
        $this->assertJpeg($this->get($route, $this->login('testbureau')), 'bureau');
        $this->assertSame(404, $this->get($route, $this->login('testuser'))['status']);
    }

    /**
     * Scénario: Aucun fichier ne peut être traité en donnant seulement son chemin
     *   Étant donné un membre connecté
     *   Quand il demande la production d'une vignette en indiquant le chemin
     *     d'un fichier déposé, sans passer par un document
     *   Alors la demande n'aboutit pas
     */
    public function testThumbnailGeneration_ByFilePathNoLongerExists()
    {
        $cookie = $this->login('testuser');
        foreach (array('archived_documents/generate_thumbnail', 'attachments/generate_thumbnail') as $route) {
            $response = GvvTestHttp::post(GvvTestHttp::base_url() . $route,
                array('file_path' => $this->dir_ref . 'prive.pdf'), $cookie);
            $this->assertSame(404, $response['status'], $route);
        }
        $this->assertFalse(file_exists(Gvv_storage::racine('uploads') . '/' . $this->dir_ref . 'thumb_prive.jpg'));
    }
}
