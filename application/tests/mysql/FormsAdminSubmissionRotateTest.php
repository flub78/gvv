<?php

use PHPUnit\Framework\TestCase;

/**
 * MySQL/HTTP tests for Forms_admin::submission_rotate() (Lot 9, étape 4).
 *
 * Comme pour FormsUploadSubmitTest, ce contrôleur (redirect()/session/rôle admin)
 * n'est testable qu'en HTTP réel (pas de curl dans cet environnement : wrapper
 * http de PHP, avec gestion manuelle du cookie de session pour l'authentification).
 */
class FormsAdminSubmissionRotateTest extends TestCase
{
    /** @var RealDatabase */
    private $db;
    private $form_id;
    private $submission_id;
    private $file_id;
    private $upload_dir;
    private $file_path;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;

        $ts = time() . '_' . rand(1000, 9999);

        $this->db->insert('forms', array(
            'code'                  => 'rotate_test_' . $ts,
            'title'                 => 'Rotate test',
            'public_slug'           => 'rotate-test-' . $ts,
            'status'                => 'published',
            'allow_upload_response' => 1,
        ));
        $this->form_id = $this->db->insert_id();

        $this->db->insert('form_submissions', array(
            'form_id'            => $this->form_id,
            'submission_uuid'    => 'sub_rotate_' . $ts,
            'status'             => 'submitted',
            'submission_method'  => 'upload',
            'upload_comment'     => 'Rotate test comment',
            'submitted_at'       => date('Y-m-d H:i:s'),
        ));
        $this->submission_id = $this->db->insert_id();

        $this->upload_dir = rtrim(gvv_upload_path('reponses/' . $this->form_id . '/'), '/');

        $fixture = APPPATH . 'tests/data/attachments/images/small_receipt_scan_600x400.png';
        $this->assertFileExists($fixture);
        $this->file_path = $this->upload_dir . '/reponse_' . $this->submission_id . '.png';
        copy($fixture, $this->file_path);

        $this->db->insert('form_submission_files', array(
            'submission_id' => $this->submission_id,
            'widget_name'   => 'uploaded_response',
            'original_name' => 'scan.png',
            'stored_name'   => basename($this->file_path),
            'mime_type'     => 'image/png',
            'size_bytes'    => filesize($this->file_path),
            'storage_path'  => gvv_file_ref('uploads', $this->file_path),
        ));
        $this->file_id = $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->db->where('submission_id', $this->submission_id)->delete('form_submission_files');
        $this->db->where('id', $this->submission_id)->delete('form_submissions');
        $this->db->where('id', $this->form_id)->delete('forms');

        if (is_dir($this->upload_dir)) {
            foreach (glob($this->upload_dir . '/*') as $f) {
                @unlink($f);
            }
            @rmdir($this->upload_dir);
        }
    }

    private function http_post($url, $cookie = null)
    {
        return GvvTestHttp::post($url, array(), $cookie)['headers'];
    }

    private function location_header(array $headers)
    {
        foreach ($headers as $h) {
            if (stripos($h, 'Location:') === 0) {
                return trim(substr($h, strlen('Location:')));
            }
        }
        return null;
    }

    /**
     * @feature Formulaires
     * Scénario: L'administrateur redresse un scan reçu de travers
     *   Étant donné une réponse à un formulaire envoyée sous forme d'image
     *   Quand l'administrateur la fait pivoter d'un quart de tour
     *   Alors sa largeur et sa hauteur sont échangées
     */
    public function testAuthenticatedAdminCanRotateUploadedResponse()
    {
        $cookie = GvvTestHttp::login();
        $this->assertNotNull($cookie, 'La connexion admin doit renvoyer un cookie de session.');

        $before = getimagesize($this->file_path);

        $headers = $this->http_post(
            GvvTestHttp::base_url() . 'forms_admin/submission_rotate/' . $this->form_id . '/' . $this->submission_id . '/cw',
            $cookie
        );

        $location = $this->location_header($headers);
        $this->assertNotNull($location);
        $this->assertStringContainsString('forms_admin/submissions/' . $this->form_id, $location);

        clearstatcache(true, $this->file_path);
        $after = getimagesize($this->file_path);
        $this->assertSame($before[1], $after[0], 'La largeur après rotation doit être l\'ancienne hauteur');
        $this->assertSame($before[0], $after[1], 'La hauteur après rotation doit être l\'ancienne largeur');
    }

    /**
     * @feature Formulaires
     * Scénario: Un visiteur non connecté ne peut pas faire pivoter un fichier
     *   Étant donné une réponse à un formulaire envoyée sous forme d'image
     *   Quand un visiteur non connecté demande sa rotation
     *   Alors il est invité à se connecter
     *   Et l'image est inchangée
     */
    public function testUnauthenticatedRequestDoesNotRotateAndRedirectsToLogin()
    {
        $before = getimagesize($this->file_path);

        $headers = $this->http_post(
            GvvTestHttp::base_url() . 'forms_admin/submission_rotate/' . $this->form_id . '/' . $this->submission_id . '/cw',
            null
        );

        $location = $this->location_header($headers);
        $this->assertNotNull($location);
        $this->assertStringContainsString('auth/login', $location, 'Sans session, le contrôleur doit rediriger vers le login (contrôle d\'accès hérité de MY_Controller).');

        clearstatcache(true, $this->file_path);
        $after = getimagesize($this->file_path);
        $this->assertSame($before[0], $after[0]);
        $this->assertSame($before[1], $after[1]);
    }

    /**
     * @feature Formulaires
     * Scénario: Un simple lien ne fait pas pivoter un fichier
     *   Étant donné un administrateur connecté
     *   Et une réponse à un formulaire envoyée sous forme d'image
     *   Quand il ouvre un lien qui demande la rotation de l'image
     *   Alors la demande est refusée avec un message qui l'explique
     *   Et l'image est inchangée
     */
    public function testLinkDoesNotRotate()
    {
        $cookie = GvvTestHttp::login();
        $this->assertNotNull($cookie, 'Connexion admin');
        $before = md5_file($this->file_path);

        // Requête sans jeton, comme un lien piégé
        $response = GvvTestHttp::get(GvvTestHttp::base_url()
            . 'forms_admin/submission_rotate/' . $this->form_id . '/'
            . $this->submission_id . '/cw', $cookie, array('csrf' => FALSE));

        $this->assertSame(405, $response['status']);
        $this->assertStringContainsString("Aucune donnée n'a été modifiée",
            $response['body']);
        $this->assertSame($before, md5_file($this->file_path));
    }

    /**
     * @feature Formulaires
     * Scénario: Une rotation dans un sens inconnu est refusée
     *   Étant donné une réponse à un formulaire envoyée sous forme d'image
     *   Quand l'administrateur demande une rotation dans un sens inconnu
     *   Alors l'image est inchangée
     */
    public function testInvalidDirectionIsRejected()
    {
        $cookie = GvvTestHttp::login();
        $before = getimagesize($this->file_path);

        $headers = $this->http_post(
            GvvTestHttp::base_url() . 'forms_admin/submission_rotate/' . $this->form_id . '/' . $this->submission_id . '/sideways',
            $cookie
        );

        $location = $this->location_header($headers);
        $this->assertNotNull($location);
        $this->assertStringContainsString('forms_admin/submissions/' . $this->form_id, $location);

        clearstatcache(true, $this->file_path);
        $after = getimagesize($this->file_path);
        $this->assertSame($before[0], $after[0]);
        $this->assertSame($before[1], $after[1]);
    }
}
