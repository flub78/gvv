<?php

use PHPUnit\Framework\TestCase;

/**
 * Fichiers de la comptabilité, des procédures, des cartes de membre et images
 * publiques : servis par la route de leur module, qui contrôle les droits
 * (plan multi-clubs, lot 1, étape 6).
 *
 * Tests HTTP contre gvv.net. Le test crée ses écriture, justificatif,
 * procédures, fond de carte et image publique, avec leurs fichiers, et
 * supprime le tout en tearDown.
 */
class ModuleFileRoutesTest extends TestCase
{
    const PDF_FIXTURE = 'data/attachments/documents/small_invoice_90kb.pdf';
    /** Année sans fond de carte réel */
    const CARTE_YEAR = 2099;

    private $db;
    private $marker;
    private $files = array();
    private $dirs = array();
    private $ecriture_id;
    private $attachment_id;
    private $procedure_ids = array();
    private $config_ids = array();
    private $cookies = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $this->marker = 'test_modules_' . time() . '_' . rand(1000, 9999);
    }

    protected function tearDown(): void
    {
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $cookie);
        }
        if ($this->attachment_id) {
            $this->db->where('id', $this->attachment_id)->delete('attachments');
        }
        if ($this->ecriture_id) {
            $this->db->where('id', $this->ecriture_id)->delete('ecritures');
        }
        if ($this->procedure_ids) {
            $this->db->where_in('id', $this->procedure_ids)->delete('procedures');
        }
        if ($this->config_ids) {
            $this->db->where_in('id', $this->config_ids)->delete('configuration');
        }
        foreach ($this->files as $file) {
            foreach (array($file, dirname($file) . '/thumb_' . pathinfo($file, PATHINFO_FILENAME) . '.jpg') as $f) {
                if (is_file($f)) {
                    unlink($f);
                }
            }
        }
        foreach (array_reverse($this->dirs) as $dir) {
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    private function png()
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        imagedestroy($image);
        return ob_get_clean();
    }

    private function put($path, $content)
    {
        file_put_contents($path, $content);
        $this->files[] = $path;
        return $path;
    }

    private function login($user)
    {
        $cookie = GvvTestHttp::login($user, 'password');
        $this->assertNotEmpty($cookie, "connexion de $user");
        $this->cookies[] = $cookie;
        return $cookie;
    }

    private function get($route, $cookie = null)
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

    private function assertServed($response, $type, $message)
    {
        $this->assertSame(200, $response['status'], $message);
        $this->assertSame($type, $this->header($response, 'Content-Type'), $message);
    }

    private function add_procedure($status)
    {
        $name = 'tp' . substr(md5($this->marker . $status), 0, 10);
        $this->db->insert('procedures', array(
            'name' => $name, 'title' => 'Test fichiers ' . $status, 'status' => $status,
            'created_by' => 'phpunit', 'created_at' => date('Y-m-d H:i:s'),
        ));
        $this->procedure_ids[] = $this->db->insert_id();
        $dir = gvv_upload_path('procedures/' . $name . '/');
        $this->dirs[] = rtrim($dir, '/');
        $this->put($dir . 'schema.png', $this->png());
        return $this->db->insert_id();
    }

    /**
     * @feature Comptabilité
     * Scénario: Le titulaire d'un compte voit les justificatifs de ses écritures
     *   Étant donné une écriture du compte d'un membre, avec un justificatif PDF
     *   Quand ce membre affiche les justificatifs de l'écriture, puis le justificatif et sa vignette
     *   Alors ils lui sont montrés
     *   Et un membre du bureau voit aussi le justificatif
     *   Mais un autre membre ne le voit pas, ni dans la liste ni seul
     */
    public function testComptaAttachment_OwnerAndBureauOnly()
    {
        $owner = $this->db->select('id')->where(array('pilote' => 'testuser', 'codec' => 411))->get('comptes')->row_array();
        $other = $this->db->select('id')->where("(pilote IS NULL OR pilote = '')", null, false)->limit(1)->get('comptes')->row_array();
        $this->assertNotEmpty($owner, 'compte de testuser');
        $this->assertNotEmpty($other, 'compte sans titulaire');
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'), 'date_op' => date('Y-m-d'),
            'compte1' => $owner['id'], 'compte2' => $other['id'], 'montant' => 0,
            'description' => $this->marker, 'saisie_par' => 'phpunit',
        ));
        $this->ecriture_id = $this->db->insert_id();
        // Sous-répertoire créé en écriture pour le groupe du serveur web, qui y
        // range la vignette, comme les répertoires réels des justificatifs
        $dir = gvv_upload_path('attachments/' . $this->marker . '/');
        $this->dirs[] = rtrim($dir, '/');
        $file = $this->put($dir . 'facture.pdf',
            file_get_contents(APPPATH . 'tests/' . self::PDF_FIXTURE));
        $this->db->insert('attachments', array(
            'referenced_table' => 'ecritures', 'referenced_id' => (string) $this->ecriture_id,
            'description' => $this->marker, 'file' => gvv_file_ref('uploads', $file), 'club' => 0,
        ));
        $this->attachment_id = $this->db->insert_id();

        $owner_cookie = $this->login('testuser');
        $section = $this->get('compta/get_attachments_section/' . $this->ecriture_id, $owner_cookie);
        $this->assertStringContainsString('compta/attachment_file/' . $this->attachment_id, $section['body'], 'liste du titulaire');
        $other_section = $this->get('compta/get_attachments_section/' . $this->ecriture_id, $this->login('testplanchiste'));
        $this->assertStringNotContainsString('compta/attachment_file/' . $this->attachment_id, $other_section['body'], 'liste d\'un autre membre');
        $this->assertServed($this->get('compta/attachment_file/' . $this->attachment_id, $owner_cookie), 'application/pdf', 'titulaire');
        $this->assertServed($this->get('compta/attachment_thumbnail/' . $this->attachment_id, $owner_cookie), 'image/jpeg', 'vignette');
        $this->assertServed($this->get('compta/attachment_file/' . $this->attachment_id, $this->login('testbureau')), 'application/pdf', 'bureau');
        $this->assertSame(404, $this->get('compta/attachment_file/' . $this->attachment_id, $this->login('testplanchiste'))['status']);
    }

    /**
     * @feature Procédures
     * Scénario: Les fichiers d'une procédure suivent sa publication
     *   Étant donné une procédure publiée et une procédure en préparation,
     *     chacune avec une image jointe
     *   Quand un membre affiche l'image de la procédure publiée
     *   Alors elle lui est montrée
     *   Mais l'image de la procédure en préparation ne lui est pas montrée
     *   Et un membre du conseil d'administration la voit
     *   Et un nom de fichier qui sort du répertoire de la procédure est refusé
     */
    public function testProcedureFiles_FollowPublicationRights()
    {
        $published = $this->add_procedure('published');
        $draft = $this->add_procedure('draft');

        $member = $this->login('testuser');
        $this->assertServed($this->get("procedures/file/$published/schema.png", $member), 'image/png', 'publiée');
        $download = $this->get("procedures/download/$published/schema.png", $member);
        $this->assertStringStartsWith('attachment', (string) $this->header($download, 'Content-Disposition'));
        $this->assertSame(404, $this->get("procedures/file/$draft/schema.png", $member)['status']);
        $this->assertServed($this->get("procedures/file/$draft/schema.png", $this->login('testca')), 'image/png', 'CA');
        $this->assertSame(404, $this->get("procedures/file/$published/..%2F..%2Fattachments", $member)['status']);
    }

    /**
     * @feature Procédures
     * Scénario: Seul le conseil d'administration gère les fichiers d'une procédure
     *   Étant donné une procédure publiée avec une image jointe
     *   Quand un simple membre ouvre la gestion des fichiers ou supprime l'image
     *   Alors l'accès lui est refusé
     *   Et l'image est toujours là
     *   Mais un membre du conseil d'administration ouvre la gestion des fichiers
     *   Et sa suppression d'un fichier désigné hors du répertoire de la procédure n'a aucun effet
     */
    public function testProcedureFiles_ManagementReservedToCa()
    {
        $published = $this->add_procedure('published');
        $published_file = end($this->files);
        $this->add_procedure('draft');
        $other_file = end($this->files);
        $other_name = basename(dirname($other_file));

        $member = $this->login('testuser');
        $this->assertNotSame(200, $this->get("procedures/attachments/$published", $member)['status']);
        $this->get("procedures/delete_file/$published/schema.png", $member);
        $this->assertFileExists($published_file, 'image après la demande du membre');

        $ca = $this->login('testca');
        $this->assertSame(200, $this->get("procedures/attachments/$published", $ca)['status']);
        $this->get("procedures/delete_file/$published/..%2F$other_name%2Fschema.png", $ca);
        $this->assertFileExists($other_file, 'fichier de l\'autre procédure');
    }

    /**
     * @feature Cartes de membre
     * Scénario: Le fond des cartes de membre est réservé au conseil d'administration
     *   Étant donné un fond de carte recto configuré pour une année
     *   Quand un membre du conseil d'administration l'affiche
     *   Alors il lui est montré
     *   Mais un simple membre ne le voit pas
     */
    public function testCarteFond_ReservedToCa()
    {
        $file = $this->put(gvv_upload_path('configuration/') . $this->marker . '.png', $this->png());
        $this->db->insert('configuration', array(
            'cle' => 'carte_recto_' . self::CARTE_YEAR, 'valeur' => gvv_file_ref('uploads', $file),
        ));
        $this->config_ids[] = $this->db->insert_id();

        $route = 'cartes_membre/fond/recto/' . self::CARTE_YEAR;
        $this->assertServed($this->get($route, $this->login('testca')), 'image/png', 'CA');
        $this->assertNotSame(200, $this->get($route, $this->login('testuser'))['status']);
    }

    /**
     * @feature Vols de découverte
     * Scénario: Les images publiques du club sont visibles sans connexion
     *   Étant donné une photo dans le carrousel de la page publique des vols de découverte
     *   Quand une personne non connectée l'affiche
     *   Alors elle lui est montrée
     *   Mais un fichier qui n'est pas une image n'est pas servi
     *   Et aucun fichier hors des images publiques n'est atteignable
     */
    public function testPublicFiles_ImagesOnlyWithoutLogin()
    {
        // Sous-répertoire lisible par le serveur web quel que soit le groupe
        // du répertoire parent (assets/images/ en mode historique n'est pas setgid)
        $dir = Gvv_storage::chemin('public') . $this->marker . '/';
        mkdir($dir);
        chmod($dir, 0755);
        $this->dirs[] = rtrim($dir, '/');
        $this->put($dir . 'photo.png', $this->png());
        $this->put($dir . 'notes.txt', 'texte');

        $this->assertServed($this->get('public_files/' . $this->marker . '/photo.png'), 'image/png', 'image publique');
        $this->assertSame(404, $this->get('public_files/' . $this->marker . '/notes.txt')['status']);
        $this->assertSame(404, $this->get('public_files/..%2F..%2Fuploads%2Fphotos%2Fx.png')['status']);
    }

    /**
     * @feature Calendrier et présences
     * Scénario: Les images des cartes de préparation des vols sont réservées aux membres
     *   Étant donné une carte de préparation des vols illustrée par une image déposée
     *   Quand un membre connecté l'affiche
     *   Alors l'image lui est montrée
     *   Mais une personne non connectée ne la voit pas
     *   Et aucun autre fichier n'est atteignable par ce chemin
     */
    public function testPreparationCardImage_MembersOnly()
    {
        $file = $this->put(gvv_upload_path('preparation_cards/') . $this->marker . '.png', $this->png());
        $route = 'meteo/card_image/' . basename($file);

        $this->assertServed($this->get($route, $this->login('testuser')), 'image/png', 'membre connecté');
        $this->assertNotSame(200, $this->get($route)['status'], 'non connecté');
        $this->assertSame(404, $this->get('meteo/card_image/..%2Fphotos%2F' . basename($file), $this->login('testuser'))['status']);
    }

    /**
     * @feature Configuration
     * Scénario: Le logo du club n'est montré qu'à ceux qui peuvent consulter les paramètres du club
     *   Étant donné les paramètres du club
     *   Quand un simple membre demande le logo du club
     *   Alors il ne lui est pas montré
     *   Et un paramètre qui n'est pas une image n'est jamais servi comme fichier
     */
    public function testClubLogo_NotServedToMembersNorForOtherSettings()
    {
        $this->assertNotSame(200, $this->get('parametres/image/logo_club', $this->login('testuser'))['status']);
        $this->assertSame(404, $this->get('parametres/image/nom_club', $this->login('testca'))['status']);
    }
}
