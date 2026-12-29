<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL/HTTP tests for the association stamp (Lot 17 / EF19):
 * Forms_admin::stamp_upload()/stamp_delete() and the stamp rendering rules
 * (real image in the admin answer view, never on the public form).
 *
 * Same HTTP harness as FormsPdfTemplateTest. The tests work on the global
 * stamp, which is shared with real use of the tested club: it is snapshotted in
 * setUp() and restored identically in tearDown().
 */
class FormsStampTest extends TestCase
{
    /** @var RealDatabase */
    private $db;
    /** @var Forms_file_storage */
    private $storage;
    private $saved_global_stamp;
    private $stamp_dir_existed;
    private $form_id;
    private $submission_id;
    private $code;
    private $slug;
    private $tmp_files = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $CI->load->library('forms_file_storage');
        $this->storage = $CI->forms_file_storage;

        $this->stamp_dir_existed = is_dir($this->storage->stamp_dir());
        $this->saved_global_stamp = $this->storage->has_stamp(null)
            ? file_get_contents($this->storage->stamp_path(null))
            : null;
        $this->storage->delete_stamp(null);

        $ts = time() . '_' . rand(1000, 9999);
        $this->code = 'stamp_test_' . $ts;
        $this->slug = 'stamp-test-' . $ts;
        $html = '<div style="position:relative"><p>Attestation</p>'
              . '<div data-gvv-type="stamp" style="position:absolute; right:0; width:4cm">'
              . '<img src="/assets/images/forms-widgets/stamp-placeholder.svg" alt="Tampon"> Tampon de l\'association</div></div>';

        $this->db->insert('forms', array(
            'code'        => $this->code,
            'title'       => 'Stamp test',
            'public_slug' => $this->slug,
            'status'      => 'published',
        ));
        $this->form_id = $this->db->insert_id();
        $this->db->insert('form_pages', array(
            'form_id'      => $this->form_id,
            'page_number'  => 1,
            'title'        => 'Page 1',
            'content_html' => $html,
        ));
        $this->storage->write_page($this->code, 1, $html);

        $this->db->insert('form_submissions', array(
            'form_id'         => $this->form_id,
            'submission_uuid' => 'stamp-test-' . $ts,
            'status'          => 'submitted',
            'submitted_at'    => date('Y-m-d H:i:s'),
        ));
        $this->submission_id = $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        try {
            // The file left by a test was written by the web server (www-data):
            // unlink it first so the restored copy belongs to the test runner,
            // which write_stamp() can then chmod.
            $this->storage->delete_stamp(null);
            if ($this->saved_global_stamp !== null) {
                $this->storage->write_stamp(null, $this->saved_global_stamp);
            }
            if (!$this->stamp_dir_existed && is_dir($this->storage->stamp_dir())) {
                @unlink($this->storage->stamp_dir() . '/.htaccess');
                @rmdir($this->storage->stamp_dir());
            }
        } finally {
            $this->db->where('id', $this->submission_id)->delete('form_submissions');
            $this->db->where('form_id', $this->form_id)->delete('form_pages');
            $this->db->where('id', $this->form_id)->delete('forms');
            $this->storage->delete_form_dir($this->code);
            foreach ($this->tmp_files as $f) {
                @unlink($f);
            }
        }
    }

    private function png_file($with_alpha, $color = 0)
    {
        $img = imagecreatetruecolor(8, 8);
        if ($with_alpha) {
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, $color, 0, 0, 127));
        } else {
            imagefill($img, 0, 0, imagecolorallocate($img, $color, 0, 0));
        }
        $path = tempnam(sys_get_temp_dir(), 'gvv_stamp_') . '.png';
        imagepng($img, $path);
        imagedestroy($img);
        $this->tmp_files[] = $path;
        return $path;
    }

    private function http_get($url, $cookie = null)
    {
        return GvvTestHttp::get($url, $cookie)['body'];
    }

    private function upload_stamp($scope, $path, $type, $cookie, $origin = 'site')
    {
        $origin = $origin === 'site' ? GvvTestHttp::origine() : $origin;
        $response = GvvTestHttp::post_multipart(GvvTestHttp::base_url() . 'forms_admin/stamp_upload/' . $scope,
            array(), array('stamp' => array('path' => $path, 'type' => $type)), $cookie,
            array('headers' => $origin !== null ? "Origin: $origin\r\n" : ''));
        return $response['headers'];
    }

    private function http_post($url, $cookie, $origin = 'site')
    {
        $origin = $origin === 'site' ? GvvTestHttp::origine() : $origin;
        return GvvTestHttp::request('POST', $url, $cookie, array('content' => '', 'headers' => $origin !== null ? "Origin: $origin\r\n" : ''))['headers'];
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
     * Scénario: Un administrateur dépose le tampon du club
     *   Étant donné une image PNG à fond transparent
     *   Quand un administrateur la dépose comme tampon du club
     *   Alors un message confirme l'enregistrement, sans avertissement
     *   Et un aperçu du tampon s'affiche
     */
    public function testUploadTransparentPngStoresGlobalStampAndShowsPreview()
    {
        $cookie = GvvTestHttp::login();
        $this->assertNotNull($cookie);
        $png = $this->png_file(true);

        $headers = $this->upload_stamp('global', $png, 'image/png', $cookie);

        $this->assertStringContainsString('forms_admin/config', (string) $this->location_header($headers));
        $this->assertSame(file_get_contents($png), file_get_contents($this->storage->stamp_path(null)));

        $page = $this->http_get(GvvTestHttp::base_url() . 'forms_admin/config', $cookie);
        $this->assertStringContainsString('Tampon enregistré.', $page);
        $this->assertStringNotContainsString('alert-warning', $page);
        $this->assertStringContainsString('data:image/png;base64,' . base64_encode(file_get_contents($png)), $page);
    }

    /**
     * Scénario: Un tampon à fond opaque est accepté avec un avertissement
     *   Étant donné une image PNG sans transparence
     *   Quand un administrateur la dépose comme tampon du club
     *   Alors le tampon est enregistré
     *   Et un avertissement s'affiche
     */
    public function testOpaquePngIsAcceptedWithWarning()
    {
        $cookie = GvvTestHttp::login();
        $png = $this->png_file(false);

        $this->upload_stamp('global', $png, 'image/png', $cookie);

        $this->assertTrue($this->storage->has_stamp(null));
        $page = $this->http_get(GvvTestHttp::base_url() . 'forms_admin/config', $cookie);
        $this->assertStringContainsString('alert-warning', $page);
    }

    /**
     * Scénario: Un tampon qui n'est pas une image PNG est refusé
     *   Étant donné une image au format JPEG
     *   Quand un administrateur la dépose comme tampon du club
     *   Alors le tampon n'est pas enregistré
     *   Et un message indique que le tampon doit être une image PNG
     */
    public function testNonPngIsRejected()
    {
        $cookie = GvvTestHttp::login();
        $img = imagecreatetruecolor(8, 8);
        $jpg = tempnam(sys_get_temp_dir(), 'gvv_stamp_') . '.jpg';
        imagejpeg($img, $jpg);
        imagedestroy($img);
        $this->tmp_files[] = $jpg;

        $this->upload_stamp('global', $jpg, 'image/jpeg', $cookie);

        $this->assertFalse($this->storage->has_stamp(null));
        $page = $this->http_get(GvvTestHttp::base_url() . 'forms_admin/config', $cookie);
        $this->assertStringContainsString('Le tampon doit être une image PNG.', $page);
    }

    /**
     * Scénario: Un tampon ne peut pas être déposé pour une section inconnue
     *   Étant donné un administrateur connecté
     *   Quand il dépose un tampon pour une section qui n'existe pas
     *   Alors le tampon n'est pas enregistré
     *   Et un message signale que la destination du tampon est inconnue
     */
    public function testUnknownScopeIsRejected()
    {
        $cookie = GvvTestHttp::login();
        $png = $this->png_file(true);

        $this->upload_stamp('999999', $png, 'image/png', $cookie);

        $this->assertFalse($this->storage->has_stamp(999999));
        $page = $this->http_get(GvvTestHttp::base_url() . 'forms_admin/config', $cookie);
        $this->assertStringContainsString('Portée de tampon inconnue.', $page);
    }

    /**
     * Scénario: Un visiteur ne peut pas déposer de tampon
     *   Étant donné un visiteur non connecté
     *   Quand il tente de déposer le tampon du club
     *   Alors il est invité à se connecter
     *   Et aucun tampon n'est enregistré
     */
    public function testUnauthenticatedUploadRedirectsToLogin()
    {
        $headers = $this->upload_stamp('global', $this->png_file(true), 'image/png', null);

        $this->assertStringContainsString('auth/login', (string) $this->location_header($headers));
        $this->assertFalse($this->storage->has_stamp(null));
    }

    /**
     * Scénario: Un administrateur supprime le tampon du club
     *   Étant donné un tampon du club enregistré
     *   Quand un administrateur le supprime
     *   Alors le club n'a plus de tampon
     */
    public function testDeleteRemovesGlobalStamp()
    {
        $cookie = GvvTestHttp::login();
        $this->storage->write_stamp(null, file_get_contents($this->png_file(true)));

        $this->http_post(GvvTestHttp::base_url() . 'forms_admin/stamp_delete/global', $cookie);

        $this->assertFalse($this->storage->has_stamp(null));
    }

    /**
     * Scénario: Le tampon n'apparaît que dans les réponses consultées par un administrateur
     *   Étant donné un tampon du club et un formulaire qui le prévoit
     *   Quand un visiteur ouvre le formulaire, puis un administrateur consulte une réponse
     *   Alors le visiteur ne voit qu'un emplacement réservé, jamais le vrai tampon
     *   Et l'administrateur voit le vrai tampon sur la réponse
     */
    public function testStampShownInAdminAnswerViewButNeverOnPublicForm()
    {
        $cookie = GvvTestHttp::login();
        $png = file_get_contents($this->png_file(true, 200));
        $this->storage->write_stamp(null, $png);
        $data_uri = 'data:image/png;base64,' . base64_encode($png);

        $public = $this->http_get(GvvTestHttp::base_url() . 'forms/' . $this->slug);
        $this->assertStringContainsString('stamp-placeholder.svg', $public);
        $this->assertStringNotContainsString($data_uri, $public);
        $this->assertStringNotContainsString('.tampons', $public);

        $view = $this->http_get(
            GvvTestHttp::base_url() . 'forms_admin/submission_view/' . $this->form_id . '/' . $this->submission_id,
            $cookie
        );
        $this->assertStringContainsString($data_uri, $view);
        $this->assertStringNotContainsString('stamp-placeholder.svg', $view);
    }

    /**
     * Scénario: Un autre site ne peut pas faire déposer un tampon à un administrateur
     *   Étant donné un administrateur connecté
     *   Quand une page d'un autre site déclenche un dépôt de tampon en son nom
     *   Alors le tampon n'est pas enregistré
     *   Et un message indique que la demande est refusée
     */
    public function testUploadFromForeignOriginIsRefused()
    {
        $cookie = GvvTestHttp::login();

        $this->upload_stamp('global', $this->png_file(true), 'image/png', $cookie, 'https://evil.example');

        $this->assertFalse($this->storage->has_stamp(null), 'Un dépôt venant d\'un autre site ne doit rien écrire.');
        $page = $this->http_get(GvvTestHttp::base_url() . 'forms_admin/config', $cookie);
        $this->assertStringContainsString('Requête refusée', $page);
    }

    /**
     * Scénario: Un dépôt de tampon dont la provenance est inconnue est refusé
     *   Étant donné un administrateur connecté
     *   Quand un dépôt de tampon arrive en son nom sans indiquer de quelle page il provient
     *   Alors le tampon n'est pas enregistré
     */
    public function testUploadWithoutOriginNorRefererIsRefused()
    {
        $cookie = GvvTestHttp::login();

        $this->upload_stamp('global', $this->png_file(true), 'image/png', $cookie, null);

        $this->assertFalse($this->storage->has_stamp(null));
    }

    /**
     * Scénario: Un autre site ne peut pas faire supprimer le tampon par un administrateur
     *   Étant donné un administrateur connecté et un tampon du club enregistré
     *   Quand une page d'un autre site déclenche la suppression du tampon en son nom
     *   Alors le tampon est conservé sans modification
     */
    public function testDeleteFromForeignOriginIsRefused()
    {
        $cookie = GvvTestHttp::login();
        $png = file_get_contents($this->png_file(true));
        $this->storage->write_stamp(null, $png);

        $this->http_post(GvvTestHttp::base_url() . 'forms_admin/stamp_delete/global', $cookie, GvvTestHttp::origine() . '.evil.example');

        $this->assertTrue($this->storage->has_stamp(null), 'Une suppression venant d\'un autre site doit être refusée.');
        $this->assertSame($png, file_get_contents($this->storage->stamp_path(null)));
    }
}
