<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Pages statiques
 *
 * Import d'une archive de page : une archive exportée recrée la même page,
 * en brouillon réservé aux administrateurs ; une archive invalide est
 * refusée sans rien créer. Pages, images et archives sont créées et
 * supprimées par chaque test.
 */
class PagesStatiquesImportTest extends TestCase
{
    private $CI;
    private $lib;
    /** Configuration des pages d'origine, NULL tant qu'elle est intacte */
    private $config_pages = NULL;
    private $pages = array();
    private $temporaires = array();

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->model('pages_model');
        $this->CI->load->model('pages_emplacements_model');
        $this->CI->load->library('pages_statiques');
        $this->lib = $this->CI->pages_statiques;
    }

    protected function tearDown(): void
    {
        if ($this->config_pages !== NULL) {
            $this->CI->config->set_item('pages_statiques',
                $this->config_pages);
        }
        foreach ($this->pages as $id) {
            $page = $this->CI->pages_model->get_by_id('id', $id);
            if ($page) {
                $this->lib->supprimer_page($page);
            }
        }
        foreach ($this->temporaires as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
    }

    private function png($largeur = 12, $hauteur = 8)
    {
        $img = imagecreatetruecolor($largeur, $hauteur);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 200));
        ob_start();
        imagepng($img);
        return ob_get_clean();
    }

    private function nombre_de_pages()
    {
        return (int) $this->CI->db->query('SELECT COUNT(*) AS n FROM pages')
            ->row()->n;
    }

    /**
     * Archive construite entrée par entrée.
     *
     * @param array $entrees nom => contenu
     */
    private function archive(array $entrees)
    {
        $f = tempnam(sys_get_temp_dir(), 'gvv-test-import-');
        $this->temporaires[] = $f;
        $zip = new ZipArchive();
        $zip->open($f, ZipArchive::OVERWRITE);
        foreach ($entrees as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();
        return $f;
    }

    private function description(array $plus = array())
    {
        return json_encode($plus + array('format' => 'gvv-page',
            'version' => 1, 'titre' => 'Page importée', 'slug' => 'importee'));
    }

    /**
     * Archive valide de base, à laquelle chaque test retire ou ajoute.
     */
    private function entrees_valides()
    {
        return array(
            'page.json' => $this->description(),
            'importee.md' => "# Titre\n\n![Plan](plan.png)\n",
            'plan.png' => $this->png(),
        );
    }

    private function importer_refuse($fichier, $erreur)
    {
        $avant = $this->nombre_de_pages();
        $res = $this->lib->importer($fichier);
        if (isset($res['page'])) {
            $this->pages[] = $res['page']['id'];
        }
        $this->assertSame($erreur, isset($res['erreur']) ? $res['erreur'] : NULL);
        $this->assertSame($avant, $this->nombre_de_pages());
    }

    /**
     * Scénario: Une page exportée puis importée est recréée à l'identique, en brouillon
     *   Étant donné une page publiée et publique, illustrée de deux images, placée dans un menu
     *   Quand un administrateur télécharge son archive puis l'importe
     *   Alors une nouvelle page est créée avec le même titre, le même texte et les mêmes images
     *   Et elle est en brouillon, réservée aux administrateurs du club, placée nulle part
     *   Et comme l'adresse d'origine est prise, elle reçoit une adresse voisine
     */
    public function testExportPuisImport_PageIdentique()
    {
        $slug = 'test-import-' . uniqid();
        $id = $this->CI->pages_model->create(array(
            'slug' => $slug, 'titre' => 'Consignes 🛩️ été',
            'markdown' => "# Avant le vol 🛩️\n\n![Plan](plan.png)\n\n![Porte](porte.jpg)\n",
            'etat' => 'publiee', 'acces' => 'public',
        ));
        $this->pages[] = $id;
        $source = $this->CI->pages_model->get_by_id('id', $id);
        $this->CI->pages_emplacements_model->create(array('page_id' => $id,
            'type' => 'menu', 'menu' => 'aide', 'libelle' => 'Consignes',
            'ordre' => 0));
        $dir = $this->lib->repertoire_images($id);
        mkdir($dir, 0770, TRUE);
        file_put_contents($dir . '/plan.png', $this->png());
        $img = imagecreatetruecolor(10, 10);
        imagejpeg($img, $dir . '/porte.jpg');

        $archive = $this->lib->archive($source);
        $this->temporaires[] = $archive;
        $res = $this->lib->importer($archive);

        $this->assertArrayHasKey('page', $res);
        $copie = $res['page'];
        $this->pages[] = $copie['id'];
        $this->assertNotEquals($id, $copie['id']);
        $this->assertSame($source['titre'], $copie['titre']);
        $this->assertSame($source['markdown'], $copie['markdown']);
        $this->assertSame('brouillon', $copie['etat']);
        $this->assertSame('roles', $copie['acces']);
        $this->assertSame(array('club-admin'),
            $this->CI->pages_model->roles($copie['id']));
        $this->assertSame(array(),
            $this->CI->pages_emplacements_model->de_la_page($copie['id']));
        $this->assertSame($slug, $res['slug_voulu']);
        $this->assertSame($slug . '-2', $copie['slug']);

        $images = array_column($this->lib->images($copie), 'nom');
        sort($images);
        $this->assertSame(array('plan.png', 'porte.jpg'), $images);
        $dir_copie = $this->lib->repertoire_images($copie['id']);
        $this->assertFileEquals($dir . '/plan.png', $dir_copie . '/plan.png');
        $this->assertFileEquals($dir . '/porte.jpg', $dir_copie . '/porte.jpg');
    }

    /**
     * Scénario: Une archive valide crée sa page à l'adresse qu'elle propose
     *   Étant donné une archive de page dont l'adresse est libre
     *   Quand l'administrateur l'importe
     *   Alors la page est créée à cette adresse, avec son image
     */
    public function testImport_AdresseLibre()
    {
        $slug = 'test-import-libre-' . uniqid();
        $entrees = $this->entrees_valides();
        $entrees['page.json'] = $this->description(array('slug' => $slug));

        $res = $this->lib->importer($this->archive($entrees));

        $this->assertArrayHasKey('page', $res);
        $this->pages[] = $res['page']['id'];
        $this->assertSame($slug, $res['page']['slug']);
        $this->assertSame(array('plan.png'),
            array_column($this->lib->images($res['page']), 'nom'));
    }

    /**
     * Scénario: Une archive qui n'est pas une archive de page est refusée
     *   Étant donné un fichier qui n'est pas un zip
     *   Ou une archive sans description de page
     *   Ou dont la description annonce un autre format
     *   Ou qui vient d'une version plus récente de GVV
     *   Quand l'administrateur l'importe
     *   Alors elle est refusée avec la raison
     *   Et aucune page n'est créée
     */
    public function testImport_FormatInconnu_Refuse()
    {
        $pas_zip = tempnam(sys_get_temp_dir(), 'gvv-test-import-');
        $this->temporaires[] = $pas_zip;
        file_put_contents($pas_zip, 'pas une archive');
        $this->importer_refuse($pas_zip, 'pages_import_illisible');

        $sans = $this->entrees_valides();
        unset($sans['page.json']);
        $this->importer_refuse($this->archive($sans), 'pages_import_format');

        $autre = $this->entrees_valides();
        $autre['page.json'] = $this->description(array('format' => 'autre'));
        $this->importer_refuse($this->archive($autre), 'pages_import_format');

        $future = $this->entrees_valides();
        $future['page.json'] = $this->description(array('version' => 2));
        $this->importer_refuse($this->archive($future), 'pages_import_version');
    }

    /**
     * Scénario: Une archive sans texte, ou avec deux textes, est refusée
     *   Étant donné une archive de page sans fichier de texte
     *   Ou avec deux fichiers de texte
     *   Quand l'administrateur l'importe
     *   Alors elle est refusée avec la raison
     *   Et aucune page n'est créée
     */
    public function testImport_TexteAbsentOuDouble_Refuse()
    {
        $sans = $this->entrees_valides();
        unset($sans['importee.md']);
        $this->importer_refuse($this->archive($sans), 'pages_import_sans_md');

        $double = $this->entrees_valides();
        $double['autre.md'] = 'Autre texte';
        $this->importer_refuse($this->archive($double),
            'pages_import_plusieurs_md');
    }

    /**
     * Scénario: Une archive qui sortirait de son répertoire est refusée
     *   Étant donné une archive de page dont une entrée remonte d'un répertoire
     *   Ou dont une entrée est rangée dans un sous-répertoire
     *   Quand l'administrateur l'importe
     *   Alors elle est refusée en nommant l'entrée
     *   Et aucune page n'est créée, aucun fichier n'est écrit
     */
    public function testImport_EntreeHorsRepertoire_Refuse()
    {
        $remonte = $this->entrees_valides();
        $remonte['../evil.png'] = $this->png();
        $this->importer_refuse($this->archive($remonte), 'pages_import_entree');

        $sous = $this->entrees_valides();
        $sous['images/plan.png'] = $this->png();
        $this->importer_refuse($this->archive($sous), 'pages_import_entree');

        $this->assertFileNotExists(
            dirname($this->lib->repertoire_images(1)) . '/../evil.png');
    }

    /**
     * Scénario: Une archive contenant autre chose que des images est refusée
     *   Étant donné une archive de page contenant un fichier texte
     *   Ou un script déguisé en image
     *   Ou une image dont l'extension ne correspond pas au contenu
     *   Quand l'administrateur l'importe
     *   Alors elle est refusée en nommant le fichier
     *   Et aucune page n'est créée
     */
    public function testImport_FichierNonImage_Refuse()
    {
        $texte = $this->entrees_valides();
        $texte['notes.txt'] = 'du texte';
        $this->importer_refuse($this->archive($texte), 'pages_import_pas_image');

        $deguise = $this->entrees_valides();
        $deguise['photo.png'] = '<?php echo "x"; ?>';
        $this->importer_refuse($this->archive($deguise), 'pages_import_pas_image');

        $mauvaise = $this->entrees_valides();
        $mauvaise['photo.jpg'] = $this->png();
        $this->importer_refuse($this->archive($mauvaise), 'pages_import_pas_image');
    }

    /**
     * Scénario: Une archive dont le contenu décompressé est trop volumineux est refusée
     *   Étant donné une archive de page valide
     *   Et dont les images, chacune de taille autorisée, dépassent ensemble le volume permis à l'import
     *   Quand un administrateur l'importe
     *   Alors l'archive est refusée parce qu'elle est trop volumineuse
     *   Et aucune page n'est créée
     *   Mais une archive dont le volume reste dans la limite est importée
     */
    public function testImport_ContenuTotalTropVolumineux_Refuse()
    {
        $this->config_pages = $this->CI->config->item('pages_statiques');
        // 40 Ko au total, pour des images de 15 Ko chacune
        $this->CI->config->set_item('pages_statiques',
            array('pages_import_max_ko' => 40) + $this->config_pages);
        $image = $this->png() . str_repeat("\0", 15000);

        // Sous le plafond : acceptée
        $deux = $this->entrees_valides();
        $deux['a.png'] = $image;
        $deux['b.png'] = $image;
        $res = $this->lib->importer($this->archive($deux));
        $this->assertArrayHasKey('page', $res);
        $this->pages[] = $res['page']['id'];

        $quatre = $this->entrees_valides();
        foreach (array('a', 'b', 'c', 'd') as $nom) {
            $quatre[$nom . '.png'] = $image;
        }
        $this->importer_refuse($this->archive($quatre),
            'pages_import_trop_volumineuse');
    }
}
