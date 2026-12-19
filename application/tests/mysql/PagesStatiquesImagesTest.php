<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Pages statiques
 *
 * Images jointes à une page statique : contrôle des fichiers téléversés,
 * nommage, suppression. Chaque test crée sa page et la supprime, avec ses
 * images, à la fin.
 */
class PagesStatiquesImagesTest extends TestCase
{
    private $CI;
    private $lib;
    private $pages = array();
    private $temporaires = array();
    private $max_ko;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->library('pages_statiques');
        $this->lib = $this->CI->pages_statiques;
        $this->max_ko = $this->CI->config->item('pages_image_max_ko',
            'pages_statiques');
    }

    protected function tearDown(): void
    {
        $this->CI->config->set_item('pages_statiques',
            array('pages_image_max_ko' => $this->max_ko));
        foreach ($this->pages as $page) {
            $this->lib->supprimer_page($page);
        }
        foreach ($this->temporaires as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
    }

    private function page()
    {
        $slug = 'test-images-' . uniqid();
        $id = $this->CI->pages_model->create(array(
            'slug' => $slug, 'titre' => 'Images', 'markdown' => '',
            'etat' => 'brouillon', 'acces' => 'roles',
        ));
        $page = $this->CI->pages_model->get_by_id('id', $id);
        $this->pages[] = $page;
        return $page;
    }

    /** Fichier temporaire au contenu donné */
    private function fichier($contenu)
    {
        $f = tempnam(sys_get_temp_dir(), 'pgimg');
        file_put_contents($f, $contenu);
        $this->temporaires[] = $f;
        return $f;
    }

    /** Image réelle produite par GD : png, jpeg, gif ou webp */
    private function image($format, $cote = 4)
    {
        $im = imagecreatetruecolor($cote, $cote);
        // Pixels variés : l'image ne se comprime pas à presque rien
        for ($x = 0; $x < $cote; $x++) {
            for ($y = 0; $y < $cote; $y++) {
                imagesetpixel($im, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        ob_start();
        call_user_func('image' . $format, $im);
        $contenu = ob_get_clean();
        imagedestroy($im);
        return $this->fichier($contenu);
    }

    /**
     * Scénario: L'administrateur joint une photo à une page
     *   Étant donné une page
     *   Quand l'administrateur y joint une photo nommée « Plan Piste été.PNG »
     *   Alors la photo est rangée sous un nom simple à citer dans le texte
     *   Et elle apparaît dans la liste des images de la page
     */
    public function testAjout_ImageAcceptee_NomSimplifie()
    {
        $page = $this->page();

        $res = $this->lib->ajouter_image($page, $this->image('png'),
            'Plan Piste été.PNG');

        $this->assertSame(array('nom' => 'plan-piste-ete.png'), $res);
        $noms = array_column($this->lib->images($page), 'nom');
        $this->assertSame(array('plan-piste-ete.png'), $noms);
    }

    /**
     * Scénario: Les formats d'image courants sont acceptés
     *   Étant donné une page
     *   Quand l'administrateur joint une image JPEG, GIF puis WebP
     *   Alors les trois images sont jointes à la page
     */
    public function testAjout_FormatsCourantsAcceptes()
    {
        $page = $this->page();

        foreach (array('jpeg' => 'photo.jpg', 'gif' => 'anim.gif',
            'webp' => 'dessin.webp') as $format => $nom) {
            $res = $this->lib->ajouter_image($page, $this->image($format), $nom);
            $this->assertSame(array('nom' => $nom), $res, $format);
        }
        $this->assertCount(3, $this->lib->images($page));
    }

    /**
     * Scénario: Le nom suit la vraie nature de l'image
     *   Étant donné une page
     *   Quand l'administrateur joint une photo JPEG nommée comme une image PNG
     *   Alors elle est rangée avec l'extension d'une photo JPEG
     */
    public function testAjout_ExtensionCorrigeeSelonLeContenu()
    {
        $page = $this->page();

        $res = $this->lib->ajouter_image($page, $this->image('jpeg'),
            'photo.png');

        $this->assertSame(array('nom' => 'photo.jpg'), $res);
    }

    /**
     * Scénario: Un fichier qui n'est pas une image est refusé
     *   Étant donné une page
     *   Quand l'administrateur joint un texte déguisé en image
     *   Ou un dessin vectoriel SVG, qui peut contenir du script
     *   Alors le fichier est refusé avec un message sur les formats acceptés
     *   Et la page n'a aucune image
     */
    public function testAjout_NonImageEtSvgRefuses()
    {
        $page = $this->page();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg">'
            . '<script>alert(1)</script></svg>';

        $faux = $this->lib->ajouter_image($page,
            $this->fichier('pas une image'), 'faux.png');
        $vectoriel = $this->lib->ajouter_image($page, $this->fichier($svg),
            'logo.svg');

        $this->assertSame('pages_image_type', $faux['erreur']);
        $this->assertSame('pages_image_type', $vectoriel['erreur']);
        $this->assertSame(array(), $this->lib->images($page));
    }

    /**
     * Scénario: Une image trop lourde est refusée
     *   Étant donné une taille maximale d'image d'un kilo-octet
     *   Quand l'administrateur joint une image plus lourde
     *   Alors elle est refusée et le message rappelle la taille maximale
     */
    public function testAjout_ImageTropLourdeRefusee()
    {
        $page = $this->page();
        $this->CI->config->set_item('pages_statiques',
            array('pages_image_max_ko' => 1));

        $res = $this->lib->ajouter_image($page, $this->image('png', 100),
            'grande.png');

        $this->assertSame('pages_image_trop_grande', $res['erreur']);
        $this->assertSame(1, $res['param']);
        $this->assertSame(array(), $this->lib->images($page));
    }

    /**
     * Scénario: Une image déjà jointe n'est pas remplacée par mégarde
     *   Étant donné une page qui a une image « plan.png »
     *   Quand l'administrateur joint une autre image du même nom
     *   Alors elle est refusée et le message nomme l'image existante
     *   Et l'image d'origine reste inchangée
     */
    public function testAjout_NomDejaPrisRefuse()
    {
        $page = $this->page();
        $this->lib->ajouter_image($page, $this->image('png'), 'plan.png');
        $chemin = $this->lib->repertoire_images($page['id']) . '/plan.png';
        $avant = md5_file($chemin);

        $res = $this->lib->ajouter_image($page, $this->image('png', 8),
            'plan.png');

        $this->assertSame('pages_image_existe', $res['erreur']);
        $this->assertSame('plan.png', $res['param']);
        $this->assertSame($avant, md5_file($chemin));
    }

    /**
     * Scénario: L'administrateur retire une image de la page
     *   Étant donné une page qui a une image
     *   Quand l'administrateur la supprime
     *   Alors la page n'a plus d'image
     *   Mais un nom qui désigne un fichier hors de la page ne supprime rien
     */
    public function testSuppressionImage()
    {
        $page = $this->page();
        $this->lib->ajouter_image($page, $this->image('png'), 'plan.png');

        $this->assertFalse($this->lib->supprimer_image($page, '../plan.png'));
        $this->assertTrue($this->lib->supprimer_image($page, 'plan.png'));
        $this->assertSame(array(), $this->lib->images($page));
    }

    /**
     * Scénario: Supprimer une page supprime aussi ses images et ses accès
     *   Étant donné une page réservée à un rôle, avec une image
     *   Quand l'administrateur supprime la page
     *   Alors la page, ses rôles et ses images disparaissent
     */
    public function testSuppressionPage_AvecImagesEtRoles()
    {
        $page = $this->page();
        $this->CI->pages_model->definir_roles($page['id'], array('ca'));
        $this->lib->ajouter_image($page, $this->image('png'), 'plan.png');
        $dir = $this->lib->repertoire_images($page['id']);

        $this->assertTrue($this->lib->supprimer_page($page));

        $this->assertNull($this->CI->pages_model->get_by_slug($page['slug']));
        $this->assertSame(array(), $this->CI->pages_model->roles($page['id']));
        $this->assertDirectoryNotExists($dir);
    }
}
