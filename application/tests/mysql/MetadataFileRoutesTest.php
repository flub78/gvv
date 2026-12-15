<?php

use PHPUnit\Framework\TestCase;

/**
 * Photos, signatures et justificatifs affichés par le rendu générique des
 * métadonnées : servis par la route de leur module, qui contrôle les droits
 * (plan multi-clubs, lot 1, étape 5).
 *
 * Tests HTTP contre gvv.net. La photo et la signature d'un utilisateur de test
 * sont remplacées par des fichiers du test, puis rétablies en tearDown ; le
 * justificatif et les fichiers créés sont supprimés.
 */
class MetadataFileRoutesTest extends TestCase
{
    const MEMBER = 'testplanchiste';

    private $db;
    private $marker;
    private $saved_member;
    private $files = array();
    private $attachment_id;
    private $cookies = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;
        $this->marker = 'test_routes_' . time() . '_' . rand(1000, 9999);

        $this->saved_member = $this->db->select('photo, signature_path')
            ->where('mlogin', self::MEMBER)->get('membres')->row_array();
        $this->assertNotEmpty($this->saved_member, 'membre de test ' . self::MEMBER);

        $png = $this->png();
        $photo = $this->marker . '.png';
        $this->files[] = gvv_upload_path('photos/') . $photo;
        // Rangée avec la photo : le répertoire des signatures appartient au
        // serveur web, le test ne peut pas y écrire.
        $signature = 'photos/' . $this->marker . '_signature.png';
        $this->files[] = gvv_upload_path('photos/') . $this->marker . '_signature.png';
        $justificatif = 'attachments/' . $this->marker . '.png';
        $this->files[] = gvv_upload_path('attachments/') . $this->marker . '.png';
        foreach ($this->files as $file) {
            file_put_contents($file, $png);
        }

        $this->db->where('mlogin', self::MEMBER)
            ->update('membres', array('photo' => $photo, 'signature_path' => $signature));

        $this->db->insert('attachments', array(
            'referenced_table' => 'ecritures',
            'referenced_id'    => '0',
            'description'      => $this->marker,
            'file'             => $justificatif,
            'club'             => 0,
        ));
        $this->attachment_id = $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        foreach ($this->cookies as $cookie) {
            GvvTestHttp::get(GvvTestHttp::base_url() . 'auth/logout', $cookie);
        }
        if ($this->saved_member) {
            // Requête explicite : update() écrirait NULL à la place d'une chaîne vide
            $valeurs = array();
            foreach ($this->saved_member as $colonne => $valeur) {
                $valeurs[] = "`$colonne` = " . ($valeur === null ? 'NULL' : $this->db->escape($valeur));
            }
            $this->db->query('UPDATE membres SET ' . implode(', ', $valeurs)
                . ' WHERE mlogin = ' . $this->db->escape(self::MEMBER));
        }
        if ($this->attachment_id) {
            $this->db->where('id', $this->attachment_id)->delete('attachments');
        }
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /** Petite image PNG valide */
    private function png()
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        imagedestroy($image);
        return ob_get_clean();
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

    private function assertPng($response, $message)
    {
        $this->assertSame(200, $response['status'], $message);
        $this->assertSame('image/png', $this->header($response, 'Content-Type'), $message);
        $this->assertSame("\x89PNG", substr($response['body'], 0, 4), $message);
    }

    /**
     * @feature Membres
     * Scénario: La photo d'un membre est visible des membres connectés
     *   Étant donné un membre qui a une photo
     *   Quand un autre membre connecté affiche cette photo
     *   Alors la photo lui est montrée
     *   Mais une personne non connectée ne la voit pas
     *   Et un membre sans photo n'en montre aucune
     */
    public function testMemberPhoto_VisibleToLoggedInMembersOnly()
    {
        $route = 'membre/photo/' . self::MEMBER;
        $this->assertPng($this->get($route, $this->login('testuser')), 'membre connecté');

        $anonymous = $this->get($route);
        $this->assertNotSame(200, $anonymous['status']);
        $this->assertNotSame("\x89PNG", substr($anonymous['body'], 0, 4));

        $this->db->where('mlogin', self::MEMBER)->update('membres', array('photo' => null));
        $this->assertSame(404, $this->get($route, $this->login('testuser'))['status']);
    }

    /**
     * @feature Membres
     * Scénario: La signature d'un membre n'est visible que de lui et des administrateurs
     *   Étant donné un membre qui a enregistré sa signature
     *   Quand il affiche sa signature
     *   Alors elle lui est montrée
     *   Et un administrateur du club la voit aussi
     *   Mais un autre membre ne la voit pas
     */
    public function testMemberSignature_OwnerAndAdminOnly()
    {
        $route = 'membre/signature_image/' . self::MEMBER;
        $this->assertPng($this->get($route, $this->login(self::MEMBER)), 'le membre');
        $this->assertPng($this->get($route, $this->login('testadmin')), 'administrateur');
        $this->assertSame(404, $this->get($route, $this->login('testuser'))['status']);
    }

    /**
     * @feature Pièces jointes
     * Scénario: Un justificatif est visible de ceux qui consultent les justificatifs
     *   Étant donné un justificatif comptable sous forme d'image
     *   Quand un membre du bureau l'affiche
     *   Alors l'image lui est montrée
     *   Mais un simple membre ne la voit pas
     */
    public function testAttachmentFile_ReservedToBureau()
    {
        $route = 'attachments/file/' . $this->attachment_id;
        $this->assertPng($this->get($route, $this->login('testbureau')), 'bureau');
        $this->assertSame(404, $this->get($route, $this->login('testuser'))['status']);
    }

    /**
     * @feature Membres
     * Scénario: Les pages n'adressent plus directement les fichiers déposés
     *   Étant donné un membre qui a une photo
     *   Et un justificatif sous forme d'image
     *   Quand un administrateur affiche la fiche du membre et la liste des justificatifs
     *   Alors la photo apparaît sur la fiche
     *   Et aucun lien de ces pages ne mène directement aux fichiers déposés
     */
    public function testPages_NoDirectLinkToUploadedFiles()
    {
        $cookie = $this->login('testadmin');
        $fiche = $this->get('membre/edit/' . self::MEMBER, $cookie);
        $this->assertSame(200, $fiche['status']);
        $this->assertStringContainsString('membre/photo/' . self::MEMBER, $fiche['body']);
        $this->assertSame(0, preg_match('#(src|href)="[^"]*/uploads/#', $fiche['body']), 'fiche du membre');

        $liste = $this->get('attachments/page', $cookie);
        $this->assertSame(200, $liste['status']);
        $this->assertSame(0, preg_match('#(src|href)="[^"]*/uploads/#', $liste['body'], $m), 'liste des justificatifs : ' . ($m[0] ?? ''));
    }
}
