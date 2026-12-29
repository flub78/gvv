<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL/HTTP test for the instructor-signature prefill guard in
 * Forms_public::_resolve_gvv_source() (case 'instructor').
 *
 * Use-case: an instructor pre-fills their own reference signature
 * (membres.signature_path) when generating an attestation/fiche de test for
 * their own students. The guard ensures `instructor.signature` only resolves
 * when the currently authenticated user is the instructor designated by the
 * `instructor_login` URL/session parameter — in every other case (nobody
 * logged in, or logged in as someone else) the signature widget must stay
 * blank. See doc/design_notes/remplissage_formulaires_design.md#9-signatures.
 *
 * Same HTTP harness as FormsSubmissionEditTest — Forms_public is only
 * testable through a real HTTP round-trip against the dev server (session-
 * carried login state, no curl available in this environment).
 */
class FormsInstructorSignaturePrefillGuardTest extends TestCase
{
    /** @var RealDatabase */
    private $db;
    private $form_id;
    private $slug;
    private $instructor_login = 'abraracourcix';
    private $signature_relpath;
    private $previous_signature_path;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;

        $user = $this->db->select('username')->from('users')->where('username', $this->instructor_login)->get()->row_array();
        if (!$user) {
            $this->markTestSkipped('Test user "' . $this->instructor_login . '" absent (voir bin/create_test_users.sh).');
        }

        $membre = $this->db->select('signature_path')->from('membres')->where('mlogin', $this->instructor_login)->get()->row_array();
        $this->previous_signature_path = $membre ? $membre['signature_path'] : null;

        $this->signature_relpath = 'tests/sig_guard_' . uniqid() . '.png';
        $abs_path = gvv_upload_path('tests/') . basename($this->signature_relpath);
        file_put_contents($abs_path, 'fake-signature-bytes-for-prefill-test');

        $this->db->where('mlogin', $this->instructor_login)->update('membres', array('signature_path' => $this->signature_relpath));

        $ts = time() . '_' . rand(1000, 9999);
        $this->slug = 'sig-guard-test-' . $ts;

        $this->db->insert('forms', array(
            'code'            => 'sig_guard_test_' . $ts,
            'title'           => 'Signature guard test',
            'public_slug'     => $this->slug,
            'status'          => 'published',
            'required_params' => 'instructor',
            'club'            => null, // formulaire global : pas de contrôle d'accès par section à contourner ici
        ));
        $this->form_id = $this->db->insert_id();

        $this->db->insert('form_pages', array(
            'form_id'      => $this->form_id,
            'page_number'  => 1,
            'title'        => 'Page 1',
            'content_html' => '<div data-gvv-type="signature" data-gvv-name="sig" data-gvv-source="instructor.signature">Signature</div>',
        ));
    }

    protected function tearDown(): void
    {
        $this->db->where('form_id', $this->form_id)->delete('form_submissions');
        $this->db->where('form_id', $this->form_id)->delete('form_pages');
        $this->db->where('id', $this->form_id)->delete('forms');

        $abs_path = gvv_upload_path() . $this->signature_relpath;
        if (file_exists($abs_path)) {
            unlink($abs_path);
        }

        // Remove the uploads/tests/ scratch directory created in setUp — @rmdir
        // is a no-op if another file is still in it, so this never destroys data.
        @rmdir(gvv_upload_path() . 'tests');

        // Requête explicite : update() écrirait NULL à la place d'une chaîne vide
        $this->db->query('UPDATE membres SET signature_path = '
            . ($this->previous_signature_path === null ? 'NULL' : $this->db->escape($this->previous_signature_path))
            . ' WHERE mlogin = ' . $this->db->escape($this->instructor_login));
    }

    private function form_url()
    {
        return GvvTestHttp::base_url() . 'forms/' . $this->slug . '?instructor_login=' . $this->instructor_login;
    }

    /**
     * Scénario: La signature d'un instructeur n'est pas dévoilée à un visiteur
     *   Étant donné un instructeur qui a enregistré sa signature
     *   Et un formulaire préparé pour lui
     *   Quand un visiteur non connecté ouvre ce formulaire
     *   Alors la signature de l'instructeur n'est pas préremplie
     */
    public function testSignatureNotPrefilledWhenNobodyIsLoggedIn()
    {
        $result = GvvTestHttp::get($this->form_url());
        $this->assertNotNull($result['body']);
        $this->assertStringNotContainsString('data-sig-prefill="1"', $result['body']);
    }

    /**
     * Scénario: La signature d'un instructeur n'est pas utilisable par un autre utilisateur
     *   Étant donné un instructeur qui a enregistré sa signature
     *   Et un formulaire préparé pour lui
     *   Quand un autre utilisateur connecté ouvre ce formulaire
     *   Alors la signature de l'instructeur n'est pas préremplie
     */
    public function testSignatureNotPrefilledForADifferentLoggedInUser()
    {
        $cookie = GvvTestHttp::login('testadmin');
        $this->assertNotNull($cookie, 'Login as testadmin should succeed and return a session cookie.');

        $result = GvvTestHttp::get($this->form_url(), $cookie);
        $this->assertStringNotContainsString('data-sig-prefill="1"', $result['body']);
    }

    /**
     * Scénario: L'instructeur connecté retrouve sa signature préremplie
     *   Étant donné un instructeur qui a enregistré sa signature
     *   Et un formulaire préparé pour lui
     *   Quand il se connecte et ouvre ce formulaire
     *   Alors sa signature est préremplie
     */
    public function testSignaturePrefilledWhenTheInstructorIsLoggedInAsThemselves()
    {
        $cookie = GvvTestHttp::login($this->instructor_login);
        $this->assertNotNull($cookie, 'Login as the instructor should succeed and return a session cookie.');

        $result = GvvTestHttp::get($this->form_url(), $cookie);
        $this->assertStringContainsString('data-sig-prefill="1"', $result['body']);
    }

    /**
     * A reference signature stored as a JPEG (uploaded image, not a drawn PNG) must
     * be pre-filled with its real MIME type carried in data-sig-prefill-mime — the
     * widget JS builds the data URI from that attribute instead of assuming PNG.
     * Regression: JPEG signatures rendered blank because the pipeline hard-coded
     * "data:image/png;base64,".
     *
     * Scénario: Une signature déposée sous forme de photo est préremplie elle aussi
     *   Étant donné un instructeur dont la signature est une image au format JPEG
     *   Quand il se connecte et ouvre un formulaire préparé pour lui
     *   Alors sa signature est préremplie dans son format d'origine
     */
    public function testJpegReferenceSignatureCarriesItsRealMimeType()
    {
        if (!function_exists('imagejpeg')) {
            $this->markTestSkipped('GD extension with JPEG support is required.');
        }

        $jpeg_relpath = 'tests/sig_guard_' . uniqid() . '.jpg';
        $jpeg_abs     = gvv_upload_path('tests/') . basename($jpeg_relpath);
        $im = imagecreatetruecolor(60, 20);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagejpeg($im, $jpeg_abs);
        imagedestroy($im);
        $this->db->where('mlogin', $this->instructor_login)->update('membres', array('signature_path' => $jpeg_relpath));

        try {
            $cookie = GvvTestHttp::login($this->instructor_login);
            $this->assertNotNull($cookie, 'Login as the instructor should succeed and return a session cookie.');

            $result = GvvTestHttp::get($this->form_url(), $cookie);
            $this->assertStringContainsString('data-sig-prefill="1"', $result['body']);
            $this->assertStringContainsString('data-sig-prefill-mime="image/jpeg"', $result['body']);
        } finally {
            $this->db->where('mlogin', $this->instructor_login)->update('membres', array('signature_path' => $this->signature_relpath));
            if (file_exists($jpeg_abs)) {
                unlink($jpeg_abs);
            }
        }
    }
}
