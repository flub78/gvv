<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit tests for Forms_file_storage (Lot 2-bis) — on-disk representation
 * of a form's content under uploads/formulaires/{code}/, the source of truth
 * for form content since migration 165/166 (see doc/prds/remplissage_formulaires_prd.md
 * EF2-bis).
 *
 * The library is given a throwaway temp directory as its forms directory,
 * so this test never touches the club's real forms. That directory is wiped
 * between tests (tearDown) and removed at the end.
 */
class FormsFileStorageTest extends TestCase
{
    private $storage;
    private static $tmp_root;

    public static function setUpBeforeClass(): void
    {
        require_once APPPATH . 'libraries/Forms_file_storage.php';

        self::$tmp_root = sys_get_temp_dir() . '/gvv_test_ffs_' . uniqid();
        mkdir(self::$tmp_root, 0770, true);
    }

    public static function tearDownAfterClass(): void
    {
        self::_rrmdir_static(self::$tmp_root);
    }

    protected function setUp(): void
    {
        $this->storage = new Forms_file_storage(array('base_dir' => self::$tmp_root . '/uploads/formulaires'));
    }

    protected function tearDown(): void
    {
        // Wipe the forms directory so the next test starts clean
        self::_rrmdir_static(self::$tmp_root . '/uploads');
    }

    private static function _rrmdir_static($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $path = $dir . '/' . $f;
            is_dir($path) ? self::_rrmdir_static($path) : unlink($path);
        }
        rmdir($dir);
    }

    // -------------------------------------------------------------------
    // safe_code() / form_dir()
    // -------------------------------------------------------------------

    /**
     * Scénario: Le code d'un formulaire ne peut pas désigner un autre emplacement
     *   Étant donné des codes de formulaire contenant des caractères dangereux ou des espaces
     *   Quand on les utilise pour ranger un formulaire
     *   Alors les caractères dangereux et les espaces superflus sont retirés
     *   Et un code correct est inchangé
     */
    public function testSafeCodeStripsUnsafeCharactersAndTrimsDashes()
    {
        $this->assertSame('inscription_bia', $this->storage->safe_code('inscription_bia'));
        $this->assertSame('a-b-c', $this->storage->safe_code('a/../b?c'));
        $this->assertSame('code', $this->storage->safe_code('  code  '));
    }

    // -------------------------------------------------------------------
    // write_page() / read_page() — standalone-document envelope
    // -------------------------------------------------------------------

    /**
     * Scénario: Une page de formulaire enregistrée peut être ouverte seule
     *   Étant donné le contenu d'une page de formulaire
     *   Quand on l'enregistre
     *   Alors le fichier obtenu est un document complet, avec la présentation du formulaire
     *   Et il contient le texte de la page
     */
    public function testWritePageWrapsFragmentInStandaloneHtmlDocument()
    {
        $this->storage->write_page('mon-form', 1, '<p>Bonjour</p>');

        $raw = file_get_contents($this->storage->form_dir('mon-form') . '/page01.html');

        $this->assertStringStartsWith('<!DOCTYPE html>', $raw);
        $this->assertStringContainsString('<link rel="stylesheet" href="style.css">', $raw);
        $this->assertStringContainsString('<body class="forms-public-root">', $raw);
        $this->assertStringContainsString('<p>Bonjour</p>', $raw);
    }

    /**
     * Scénario: Une page de formulaire est relue telle qu'elle a été écrite
     *   Étant donné une page de formulaire enregistrée
     *   Quand on la relit
     *   Alors son contenu est identique à celui d'origine
     */
    public function testReadPageReturnsOriginalFragmentUnwrapped()
    {
        $fragment = "<form>\n  <input type=\"text\" name=\"nom\">\n</form>";
        $this->storage->write_page('mon-form', 1, $fragment);

        $this->assertSame($fragment, $this->storage->read_page('mon-form', 1));
    }

    /**
     * Scénario: La page d'un formulaire inconnu n'existe pas
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on lit sa première page
     *   Alors aucun contenu n'est obtenu
     */
    public function testReadPageReturnsNullWhenPageDoesNotExist()
    {
        $this->assertNull($this->storage->read_page('inexistant', 1));
    }

    /**
     * Scénario: Les pages enregistrées par une ancienne version restent lisibles
     *   Étant donné une page enregistrée sous son ancienne forme
     *   Quand on la relit
     *   Alors son contenu est obtenu en entier
     */
    public function testReadPageUnwrapsLegacyUnwrappedFileForBackwardCompatibility()
    {
        // Files written before the write-time envelope was introduced are bare
        // fragments with no <body> tag — read_page() must return them as-is
        // rather than losing content.
        $this->storage->ensure_dir('legacy-form');
        file_put_contents($this->storage->form_dir('legacy-form') . '/page01.html', '<p>Ancien contenu</p>');

        $this->assertSame('<p>Ancien contenu</p>', $this->storage->read_page('legacy-form', 1));
    }

    /**
     * Scénario: Les pages d'un formulaire ne se mélangent pas
     *   Étant donné un formulaire de deux pages enregistrées
     *   Quand on relit chacune d'elles
     *   Alors chaque page a son propre contenu
     */
    public function testWriteThenReadRoundTripsForMultiplePages()
    {
        $this->storage->write_page('multi', 1, '<p>Page un</p>');
        $this->storage->write_page('multi', 2, '<p>Page deux</p>');

        $this->assertSame('<p>Page un</p>', $this->storage->read_page('multi', 1));
        $this->assertSame('<p>Page deux</p>', $this->storage->read_page('multi', 2));
    }

    /**
     * Scénario: Supprimer une page de formulaire
     *   Étant donné une page de formulaire enregistrée
     *   Quand on la supprime
     *   Alors elle n'existe plus
     */
    public function testDeletePageRemovesFile()
    {
        $this->storage->write_page('mon-form', 1, '<p>x</p>');
        $this->assertTrue($this->storage->page_exists('mon-form', 1));

        $this->storage->delete_page('mon-form', 1);

        $this->assertFalse($this->storage->page_exists('mon-form', 1));
        $this->assertNull($this->storage->read_page('mon-form', 1));
    }

    // -------------------------------------------------------------------
    // write_css() / read_css()
    // -------------------------------------------------------------------

    /**
     * Scénario: La présentation d'un formulaire est relue telle qu'elle a été écrite
     *   Étant donné un formulaire
     *   Quand on enregistre sa présentation puis on la relit
     *   Alors elle est identique
     */
    public function testWriteThenReadCssRoundTrips()
    {
        $this->storage->write_css('mon-form', 'body { color: red; }');

        $this->assertSame('body { color: red; }', $this->storage->read_css('mon-form'));
    }

    /**
     * Scénario: Un formulaire sans présentation propre n'en fournit pas
     *   Étant donné un formulaire sans présentation enregistrée
     *   Quand on lit sa présentation
     *   Alors aucune présentation n'est obtenue
     */
    public function testReadCssReturnsNullWhenAbsent()
    {
        $this->assertNull($this->storage->read_css('inexistant'));
    }

    // -------------------------------------------------------------------
    // .htaccess / ensure_dir()
    // -------------------------------------------------------------------

    /**
     * Scénario: Les fichiers d'un formulaire ne sont pas accessibles directement depuis Internet
     *   Étant donné un nouveau formulaire
     *   Quand son espace de rangement est créé
     *   Alors l'accès direct à cet espace est interdit
     */
    public function testEnsureDirCreatesDenyAllHtaccess()
    {
        $this->storage->ensure_dir('mon-form');

        $htaccess = $this->storage->form_dir('mon-form') . '/.htaccess';
        $this->assertFileExists($htaccess);
        $this->assertStringContainsString('Require all denied', file_get_contents($htaccess));
    }

    // -------------------------------------------------------------------
    // has_content()
    // -------------------------------------------------------------------

    /**
     * Scénario: Un formulaire inconnu n'a pas de contenu
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on demande s'il a un contenu
     *   Alors la réponse est non
     */
    public function testHasContentFalseForUnknownForm()
    {
        $this->assertFalse($this->storage->has_content('inexistant'));
    }

    /**
     * Scénario: Un formulaire a un contenu dès sa première page
     *   Étant donné un formulaire dont une page est enregistrée
     *   Quand on demande s'il a un contenu
     *   Alors la réponse est oui
     */
    public function testHasContentTrueAfterWritingAPage()
    {
        $this->storage->write_page('mon-form', 1, '<p>x</p>');

        $this->assertTrue($this->storage->has_content('mon-form'));
    }

    // -------------------------------------------------------------------
    // images
    // -------------------------------------------------------------------

    /**
     * Scénario: Le nom d'une image ne peut pas désigner un autre emplacement
     *   Étant donné une image dont le nom contient un chemin ou des espaces
     *   Quand on prépare son nom de rangement
     *   Alors le chemin est retiré et les espaces sont remplacés
     */
    public function testSafeImageNameSanitizesAndStripsPath()
    {
        $this->assertSame('logo.png', $this->storage->safe_image_name('../../etc/logo.png'));
        $this->assertSame('mon-logo.png', $this->storage->safe_image_name('mon logo.png'));
    }

    /**
     * Scénario: Ajouter une image à un formulaire
     *   Étant donné un formulaire sans image
     *   Quand on lui ajoute une image
     *   Alors l'image figure dans la liste de ses images
     *   Et son contenu est conservé
     */
    public function testWriteImageThenListAndReadRoundTrips()
    {
        $stored_name = $this->storage->write_image('mon-form', 'Logo Club.png', 'PNGDATA');

        $this->assertSame('Logo-Club.png', $stored_name);
        $this->assertSame(array('Logo-Club.png'), $this->storage->list_images('mon-form'));
        $this->assertSame('PNGDATA', $this->storage->read_image('mon-form', 'Logo-Club.png'));
    }

    /**
     * @feature Formulaires
     * Scénario: Seule une image peut être ajoutée aux images d'un formulaire
     *   Étant donné un formulaire
     *   Quand un fichier qui ne porte pas un nom d'image lui est ajouté
     *   Alors il est refusé
     *   Et le formulaire n'a pas d'image de plus
     */
    public function testWriteImageRefusesOtherFiles()
    {
        foreach (array('page.php', 'page.html', 'logo.png.php', '.htaccess',
                '.png', 'logo') as $nom) {
            $this->assertFalse(
                $this->storage->write_image('mon-form', $nom, 'X'), $nom);
            $this->assertFalse(
                $this->storage->write_shared_image($nom, 'X'), $nom);
        }
        $this->assertSame(array(), $this->storage->list_images('mon-form'));
    }

    /**
     * Scénario: Un formulaire sans image n'en présente aucune
     *   Étant donné un formulaire sans image
     *   Quand on demande la liste de ses images
     *   Alors la liste est vide
     */
    public function testListImagesEmptyWhenNoImagesDir()
    {
        $this->assertSame(array(), $this->storage->list_images('mon-form'));
    }

    /**
     * Scénario: Supprimer une image d'un formulaire
     *   Étant donné un formulaire qui contient une image
     *   Quand on la supprime
     *   Alors elle ne figure plus parmi ses images
     */
    public function testDeleteImageRemovesFile()
    {
        $this->storage->write_image('mon-form', 'logo.png', 'X');
        $this->storage->delete_image('mon-form', 'logo.png');

        $this->assertSame(array(), $this->storage->list_images('mon-form'));
        $this->assertNull($this->storage->read_image('mon-form', 'logo.png'));
    }

    // -------------------------------------------------------------------
    // pdf template (Lot 16 / EF18)
    // -------------------------------------------------------------------

    /**
     * Scénario: Un formulaire n'a pas de version PDF par défaut
     *   Étant donné un formulaire sans version PDF
     *   Quand on demande sa version PDF
     *   Alors aucun document n'est obtenu
     */
    public function testHasPdfTemplateFalseWhenAbsent()
    {
        $this->assertFalse($this->storage->has_pdf_template('mon-form'));
        $this->assertNull($this->storage->read_pdf_template('mon-form'));
    }

    /**
     * Scénario: Conserver la version PDF d'un formulaire
     *   Étant donné un formulaire sans version PDF
     *   Quand on lui en ajoute une
     *   Alors elle est conservée à l'identique
     */
    public function testWritePdfTemplateThenReadRoundTrips()
    {
        $this->storage->write_pdf_template('mon-form', '%PDF-1.4 fake content');

        $this->assertTrue($this->storage->has_pdf_template('mon-form'));
        $this->assertSame('%PDF-1.4 fake content', $this->storage->read_pdf_template('mon-form'));
    }

    /**
     * Scénario: Une nouvelle version PDF remplace la précédente
     *   Étant donné un formulaire qui a une version PDF
     *   Quand on lui en ajoute une autre
     *   Alors seule la nouvelle est conservée
     */
    public function testWritePdfTemplateOverwritesPreviousFileRatherThanAccumulating()
    {
        $this->storage->write_pdf_template('mon-form', 'ancien contenu');
        $this->storage->write_pdf_template('mon-form', 'nouveau contenu');

        $this->assertSame('nouveau contenu', $this->storage->read_pdf_template('mon-form'));
        // Single fixed filename: nothing else on disk to leave behind.
        $this->assertCount(1, glob($this->storage->form_dir('mon-form') . '/*.pdf'));
    }

    /**
     * Scénario: Supprimer la version PDF d'un formulaire
     *   Étant donné un formulaire qui a une version PDF
     *   Quand on la supprime
     *   Alors le formulaire n'a plus de version PDF
     */
    public function testDeletePdfTemplateRemovesFile()
    {
        $this->storage->write_pdf_template('mon-form', 'contenu');
        $this->storage->delete_pdf_template('mon-form');

        $this->assertFalse($this->storage->has_pdf_template('mon-form'));
        $this->assertNull($this->storage->read_pdf_template('mon-form'));
    }

    /**
     * Scénario: Supprimer une version PDF absente ne provoque pas d'erreur
     *   Étant donné un formulaire sans version PDF
     *   Quand on demande la suppression de sa version PDF
     *   Alors l'opération se termine sans erreur
     */
    public function testDeletePdfTemplateIsNoOpWhenAbsent()
    {
        // Must not throw/warn.
        $this->storage->delete_pdf_template('inexistant');
        $this->assertFalse($this->storage->has_pdf_template('inexistant'));
    }

    // -------------------------------------------------------------------
    // rename_form_dir()
    // -------------------------------------------------------------------

    /**
     * Scénario: Changer le code d'un formulaire conserve tout son contenu
     *   Étant donné un formulaire avec une page, une image et une version PDF
     *   Quand on change son code
     *   Alors la page, l'image et la version PDF se retrouvent sous le nouveau code
     *   Et il ne reste rien sous l'ancien
     */
    public function testRenameFormDirMovesDirectoryIncludingImages()
    {
        $this->storage->write_page('ancien-code', 1, '<p>x</p>');
        $this->storage->write_image('ancien-code', 'logo.png', 'X');
        $this->storage->write_pdf_template('ancien-code', 'PDF');

        $this->storage->rename_form_dir('ancien-code', 'nouveau-code');

        $this->assertFalse(is_dir($this->storage->form_dir('ancien-code')));
        $this->assertSame('<p>x</p>', $this->storage->read_page('nouveau-code', 1));
        $this->assertSame(array('logo.png'), $this->storage->list_images('nouveau-code'));
        // rename_form_dir() moves the whole directory: the PDF template
        // follows without any dedicated code (Lot 16 design decision).
        $this->assertSame('PDF', $this->storage->read_pdf_template('nouveau-code'));
    }

    /**
     * Scénario: Changer le code d'un formulaire inconnu ne crée rien
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on change son code
     *   Alors aucun formulaire n'est créé
     */
    public function testRenameFormDirIsNoOpWhenSourceMissing()
    {
        $this->storage->rename_form_dir('inexistant', 'cible');

        $this->assertFalse(is_dir($this->storage->form_dir('cible')));
    }

    /**
     * Scénario: Changer le code d'un formulaire n'écrase pas un autre formulaire
     *   Étant donné deux formulaires
     *   Quand on veut donner au premier le code du second
     *   Alors les deux formulaires gardent leur contenu
     */
    public function testRenameFormDirIsNoOpWhenTargetAlreadyExists()
    {
        $this->storage->write_page('source', 1, '<p>source</p>');
        $this->storage->write_page('cible', 1, '<p>cible</p>');

        $this->storage->rename_form_dir('source', 'cible');

        // Source untouched, target untouched — no clobbering.
        $this->assertSame('<p>source</p>', $this->storage->read_page('source', 1));
        $this->assertSame('<p>cible</p>', $this->storage->read_page('cible', 1));
    }

    // -------------------------------------------------------------------
    // copy_form_dir()
    // -------------------------------------------------------------------

    /**
     * Scénario: Dupliquer un formulaire
     *   Étant donné un formulaire avec une page, une présentation, une image et une version PDF
     *   Quand on le duplique
     *   Alors la copie contient les mêmes éléments
     *   Et l'original est inchangé
     */
    public function testCopyFormDirCopiesPagesCssAndImages()
    {
        $this->storage->write_page('original', 1, '<p>contenu</p>');
        $this->storage->write_css('original', 'body { color: blue; }');
        $this->storage->write_image('original', 'logo.png', 'X');
        $this->storage->write_pdf_template('original', 'PDF');

        $this->storage->copy_form_dir('original', 'copie');

        $this->assertSame('<p>contenu</p>', $this->storage->read_page('copie', 1));
        $this->assertSame('body { color: blue; }', $this->storage->read_css('copie'));
        $this->assertSame(array('logo.png'), $this->storage->list_images('copie'));
        // copy_form_dir() copies every top-level file: the PDF template
        // follows without any dedicated code (Lot 16 design decision).
        $this->assertSame('PDF', $this->storage->read_pdf_template('copie'));
        // Source untouched.
        $this->assertSame('<p>contenu</p>', $this->storage->read_page('original', 1));
        $this->assertSame('PDF', $this->storage->read_pdf_template('original'));
    }

    /**
     * Scénario: Dupliquer un formulaire inconnu ne crée rien
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on le duplique
     *   Alors aucun formulaire n'est créé
     */
    public function testCopyFormDirIsNoOpWhenSourceMissing()
    {
        $this->storage->copy_form_dir('inexistant', 'copie');

        $this->assertFalse(is_dir($this->storage->form_dir('copie')));
    }

    // -------------------------------------------------------------------
    // delete_form_dir() — regression test: glob('/*') does not match
    // dotfiles, .htaccess used to survive and leave an orphaned directory.
    // -------------------------------------------------------------------

    /**
     * Scénario: Supprimer un formulaire ne laisse aucun fichier
     *   Étant donné un formulaire avec une page, une présentation, une image et une version PDF
     *   Quand on le supprime
     *   Alors il ne reste aucun de ses fichiers
     */
    public function testDeleteFormDirRemovesEverythingIncludingHtaccessAndImages()
    {
        $this->storage->write_page('a-supprimer', 1, '<p>x</p>');
        $this->storage->write_css('a-supprimer', 'body{}');
        $this->storage->write_image('a-supprimer', 'logo.png', 'X');
        $this->storage->write_pdf_template('a-supprimer', 'PDF');

        $this->storage->delete_form_dir('a-supprimer');

        $this->assertFalse(is_dir($this->storage->form_dir('a-supprimer')), 'form directory must not survive delete_form_dir() (regression: .htaccess left behind, rmdir() silently failing)');
    }

    /**
     * Scénario: Supprimer un formulaire inconnu ne provoque pas d'erreur
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on le supprime
     *   Alors l'opération se termine sans erreur
     */
    public function testDeleteFormDirIsNoOpWhenDirectoryMissing()
    {
        // Must not throw/warn.
        $this->storage->delete_form_dir('inexistant');
        $this->assertFalse(is_dir($this->storage->form_dir('inexistant')));
    }

    // -------------------------------------------------------------------
    // page_numbers() (Lot 2-ter)
    // -------------------------------------------------------------------

    /**
     * Scénario: Les pages d'un formulaire sont présentées dans l'ordre
     *   Étant donné un formulaire dont les pages 2, 1 et 10 ont été enregistrées dans le désordre
     *   Quand on demande la liste de ses pages
     *   Alors elles sont présentées dans l'ordre 1, 2, 10
     */
    public function testPageNumbersReturnsSortedNumbersFromFilesOnDisk()
    {
        $this->storage->write_page('multi', 2, '<p>deux</p>');
        $this->storage->write_page('multi', 1, '<p>un</p>');
        $this->storage->write_page('multi', 10, '<p>dix</p>');

        $this->assertSame(array(1, 2, 10), $this->storage->page_numbers('multi'));
    }

    /**
     * Scénario: Un formulaire inconnu n'a aucune page
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on demande la liste de ses pages
     *   Alors la liste est vide
     */
    public function testPageNumbersEmptyWhenFormDoesNotExist()
    {
        $this->assertSame(array(), $this->storage->page_numbers('inexistant'));
    }

    // -------------------------------------------------------------------
    // meta.json (Lot 2-ter)
    // -------------------------------------------------------------------

    /**
     * Scénario: Les informations générales d'un formulaire sont conservées
     *   Étant donné un formulaire avec un titre, une description et un titre de page
     *   Quand on enregistre ces informations puis on les relit
     *   Alors elles sont identiques
     */
    public function testWriteThenReadMetaRoundTrips()
    {
        $meta = array(
            'title'           => 'Inscription au concours',
            'description'     => 'Formulaire du club',
            'css_scope'       => '',
            'required_params' => 'none',
            'pages'           => array(
                array('page_number' => 1, 'title' => 'Pilote'),
            ),
        );

        $this->storage->write_meta('mon-form', $meta);

        $this->assertSame($meta, $this->storage->read_meta('mon-form'));
    }

    /**
     * Scénario: Un formulaire inconnu n'a pas d'informations générales
     *   Étant donné un formulaire qui n'existe pas
     *   Quand on lit ses informations générales
     *   Alors aucune information n'est obtenue
     */
    public function testReadMetaReturnsNullWhenAbsent()
    {
        $this->assertNull($this->storage->read_meta('inexistant'));
    }

    /**
     * Scénario: Des informations générales illisibles sont ignorées
     *   Étant donné un formulaire dont les informations générales sont abîmées
     *   Quand on les lit
     *   Alors aucune information n'est obtenue, sans erreur
     */
    public function testReadMetaReturnsNullWhenFileIsNotValidJson()
    {
        $this->storage->ensure_dir('broken-meta');
        file_put_contents($this->storage->form_dir('broken-meta') . '/meta.json', 'not json');

        $this->assertNull($this->storage->read_meta('broken-meta'));
    }

    /**
     * Scénario: Les informations générales d'un formulaire restent lisibles par une personne
     *   Étant donné un formulaire dont le titre contient des accents
     *   Quand on enregistre ses informations générales
     *   Alors le titre y apparaît avec ses accents, sur plusieurs lignes
     */
    public function testWriteMetaProducesHumanReadableUnescapedJson()
    {
        $this->storage->write_meta('accents', array('title' => 'Épreuve à Nîmes'));

        $raw = file_get_contents($this->storage->form_dir('accents') . '/meta.json');

        $this->assertStringContainsString('Épreuve à Nîmes', $raw);
        $this->assertStringContainsString("\n", $raw, 'expected pretty-printed JSON');
    }

    // -------------------------------------------------------------------
    // replace_all_from_dir() (Lot 2-ter) — archive/directory symmetry
    // -------------------------------------------------------------------

    /**
     * Scénario: Installer un formulaire à partir d'une archive
     *   Étant donné une archive contenant deux pages, une présentation et des informations générales
     *   Quand on installe le formulaire à partir de l'archive
     *   Alors les pages, la présentation et les informations sont en place
     */
    public function testReplaceAllFromDirInstallsPagesCssAndMeta()
    {
        $src = self::$tmp_root . '/archive_src_' . uniqid();
        mkdir($src, 0770, true);
        file_put_contents($src . '/page01.html', '<!DOCTYPE html><html><body class="forms-public-root"><p>Un</p></body></html>');
        file_put_contents($src . '/page02.html', '<!DOCTYPE html><html><body class="forms-public-root"><p>Deux</p></body></html>');
        file_put_contents($src . '/style.css', '.forms-public-root { color: red; }');
        file_put_contents($src . '/meta.json', json_encode(array('title' => 'Depuis archive')));

        $this->storage->replace_all_from_dir('cible', $src);

        $this->assertSame('<p>Un</p>', $this->storage->read_page('cible', 1));
        $this->assertSame('<p>Deux</p>', $this->storage->read_page('cible', 2));
        $this->assertSame('.forms-public-root { color: red; }', $this->storage->read_css('cible'));
        $this->assertSame(array('title' => 'Depuis archive'), $this->storage->read_meta('cible'));

        self::_rrmdir_static($src);
    }

    /**
     * Scénario: Remplacer un formulaire supprime les pages absentes de l'archive
     *   Étant donné un formulaire de deux pages et une archive d'une seule page
     *   Quand on remplace le formulaire par le contenu de l'archive
     *   Alors la première page est remplacée
     *   Et l'ancienne deuxième page n'existe plus
     */
    public function testReplaceAllFromDirRemovesPagesNoLongerPresentInArchive()
    {
        // Existing form has 2 pages; the deposited archive only has 1 — the
        // old page 2 must not linger on disk after the replacement.
        $this->storage->write_page('existant', 1, '<p>ancien un</p>');
        $this->storage->write_page('existant', 2, '<p>ancien deux</p>');

        $src = self::$tmp_root . '/archive_src_' . uniqid();
        mkdir($src, 0770, true);
        file_put_contents($src . '/page01.html', '<!DOCTYPE html><html><body class="forms-public-root"><p>nouveau un</p></body></html>');

        $this->storage->replace_all_from_dir('existant', $src);

        $this->assertSame('<p>nouveau un</p>', $this->storage->read_page('existant', 1));
        $this->assertNull($this->storage->read_page('existant', 2));

        self::_rrmdir_static($src);
    }

    // -------------------------------------------------------------------
    // shared CSS (.commun/style.css) (Lot 2-ter)
    // -------------------------------------------------------------------

    /**
     * Scénario: La présentation commune aux formulaires est conservée
     *   Étant donné une présentation commune à tous les formulaires du club
     *   Quand on l'enregistre puis on la relit
     *   Alors elle est identique
     */
    public function testWriteThenReadSharedCssRoundTrips()
    {
        $this->storage->write_shared_css('.club-header { color: navy; }');

        $this->assertSame('.club-header { color: navy; }', $this->storage->read_shared_css());
    }

    /**
     * Scénario: Aucune présentation commune par défaut
     *   Étant donné un club sans présentation commune
     *   Quand on lit la présentation commune
     *   Alors aucune présentation n'est obtenue
     */
    public function testReadSharedCssReturnsNullWhenAbsent()
    {
        $this->assertNull($this->storage->read_shared_css());
    }

    /**
     * Scénario: Un formulaire ne peut pas remplacer la présentation commune
     *   Étant donné une présentation commune à tous les formulaires
     *   Quand on enregistre un formulaire dont le code ressemble à l'espace commun
     *   Alors la présentation commune est inchangée
     *   Et le formulaire garde sa propre présentation
     */
    public function testSharedCssDirectoryDoesNotCollideWithAFormCodeSanitizedFromDotCommun()
    {
        // safe_code() must never be used to build the shared-CSS path — a
        // form whose sanitized code happens to be "commun" must not be able
        // to shadow the reserved shared CSS.
        $this->storage->write_shared_css('shared');
        $this->storage->write_css('commun', 'form-specific');

        $this->assertSame('shared', $this->storage->read_shared_css());
        $this->assertSame('form-specific', $this->storage->read_css('commun'));
    }

    /**
     * Scénario: L'espace commun des formulaires n'est pas accessible directement depuis Internet
     *   Étant donné un club sans présentation commune
     *   Quand on enregistre une présentation commune
     *   Alors l'accès direct à l'espace commun est interdit
     */
    public function testWriteSharedCssCreatesDenyAllHtaccess()
    {
        $this->storage->write_shared_css('body {}');

        $htaccess = $this->storage->shared_dir() . '/.htaccess';
        $this->assertFileExists($htaccess);
        $this->assertStringContainsString('Require all denied', file_get_contents($htaccess));
    }

    // -------------------------------------------------------------------
    // shared images (.commun/images/) (Lot 2-quater)
    // -------------------------------------------------------------------

    /**
     * Scénario: Ajouter une image commune aux formulaires
     *   Étant donné un club sans image commune
     *   Quand on ajoute une image commune
     *   Alors elle figure dans la liste des images communes
     *   Et son contenu est conservé
     */
    public function testWriteThenReadSharedImageRoundTrips()
    {
        $stored_name = $this->storage->write_shared_image('Logo Club.png', 'PNGDATA');

        $this->assertSame('Logo-Club.png', $stored_name);
        $this->assertSame(array('Logo-Club.png'), $this->storage->list_shared_images());
        $this->assertSame('PNGDATA', $this->storage->read_shared_image('Logo-Club.png'));
    }

    /**
     * Scénario: Une image commune inconnue n'est pas fournie
     *   Étant donné une image commune qui n'existe pas
     *   Quand on la demande
     *   Alors aucune image n'est obtenue
     */
    public function testReadSharedImageReturnsNullWhenAbsent()
    {
        $this->assertNull($this->storage->read_shared_image('inexistant.png'));
    }

    /**
     * Scénario: Aucune image commune par défaut
     *   Étant donné un club sans image commune
     *   Quand on demande la liste des images communes
     *   Alors la liste est vide
     */
    public function testListSharedImagesEmptyWhenNoSharedImagesDir()
    {
        $this->assertSame(array(), $this->storage->list_shared_images());
    }

    /**
     * Scénario: Les images communes ne sont pas accessibles directement depuis Internet
     *   Étant donné un club sans image commune
     *   Quand on ajoute une image commune
     *   Alors l'accès direct à l'espace commun est interdit
     */
    public function testWriteSharedImageCreatesDenyAllHtaccessAtSharedRootNotOnlyImagesDir()
    {
        $this->storage->write_shared_image('logo.png', 'X');

        $htaccess = $this->storage->shared_dir() . '/.htaccess';
        $this->assertFileExists($htaccess);
    }

    // -------------------------------------------------------------------
    // Association stamp (Lot 17 / EF19)
    // -------------------------------------------------------------------

    private function _png($with_alpha)
    {
        $img = imagecreatetruecolor(4, 4);
        if ($with_alpha) {
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        }
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);
        return $png;
    }

    /**
     * Scénario: Le club et chaque section ont leur propre tampon
     *   Étant donné un club qui a plusieurs sections
     *   Quand on cherche où sont rangés les tampons
     *   Alors le tampon du club et celui d'une section sont distincts
     *   Et ils sont rangés à part des images communes
     */
    public function testStampPathsAreFixedPerScopeUnderReservedDir()
    {
        $this->assertSame($this->storage->stamp_dir() . '/global.png', $this->storage->stamp_path(null));
        $this->assertSame($this->storage->stamp_dir() . '/section_3.png', $this->storage->stamp_path(3));
        $this->assertStringEndsWith('/uploads/formulaires/.tampons', $this->storage->stamp_dir());
        $this->assertStringNotContainsString('.commun', $this->storage->stamp_dir());
    }

    /**
     * Scénario: Un nouveau tampon remplace le précédent
     *   Étant donné un tampon du club enregistré
     *   Quand on en enregistre un nouveau
     *   Alors seul le nouveau est conservé
     *   Et l'accès direct aux tampons depuis Internet est interdit
     */
    public function testWriteStampOverwritesAndCreatesDenyAllHtaccess()
    {
        $this->storage->write_stamp(null, 'v1');
        $this->storage->write_stamp(null, 'v2');

        $this->assertSame('v2', file_get_contents($this->storage->stamp_path(null)));
        $this->assertCount(1, glob($this->storage->stamp_dir() . '/*.png'));
        $this->assertFileExists($this->storage->stamp_dir() . '/.htaccess');
    }

    /**
     * Scénario: Supprimer le tampon d'une section conserve celui du club
     *   Étant donné un tampon du club et un tampon de section
     *   Quand on supprime celui de la section
     *   Alors le tampon du club est conservé
     *   Et le supprimer une seconde fois ne provoque pas d'erreur
     */
    public function testDeleteStampOnlyAffectsItsScope()
    {
        $this->storage->write_stamp(null, 'global');
        $this->storage->write_stamp(2, 'section');

        $this->storage->delete_stamp(2);
        $this->assertFalse($this->storage->has_stamp(2));
        $this->assertTrue($this->storage->has_stamp(null));

        // No error when there is nothing to delete.
        $this->storage->delete_stamp(2);
        $this->assertFalse($this->storage->has_stamp(2));
    }

    /**
     * Scénario: Une section sans tampon utilise celui du club
     *   Étant donné un club qui enregistre son tampon, puis celui d'une section
     *   Quand on cherche le tampon à utiliser pour chaque section
     *   Alors la section qui a son tampon utilise le sien
     *   Et les autres sections utilisent celui du club
     *   Et aucun tampon n'est utilisé tant que le club n'en a pas
     */
    public function testResolveStampFallsBackFromSectionToGlobalToNone()
    {
        $this->assertNull($this->storage->resolve_stamp_path(2));
        $this->assertNull($this->storage->stamp_data_uri(2));

        $this->storage->write_stamp(null, 'global');
        $this->assertSame($this->storage->stamp_path(null), $this->storage->resolve_stamp_path(2));
        $this->assertSame($this->storage->stamp_path(null), $this->storage->resolve_stamp_path(null));

        $this->storage->write_stamp(2, 'section');
        $this->assertSame($this->storage->stamp_path(2), $this->storage->resolve_stamp_path(2));
        $this->assertSame($this->storage->stamp_path(null), $this->storage->resolve_stamp_path(5));
        $this->assertSame('data:image/png;base64,' . base64_encode('section'), $this->storage->stamp_data_uri(2));
    }

    /**
     * Scénario: Les tampons ne sont pas pris pour un formulaire
     *   Étant donné un tampon du club enregistré
     *   Quand on cherche les formulaires existants
     *   Alors l'espace des tampons n'en fait pas partie
     */
    public function testStampDirIsNotSeenAsAFormDirectory()
    {
        $this->storage->write_stamp(null, 'global');
        $this->assertFalse($this->storage->has_content('.tampons'));
        $this->assertNotSame($this->storage->stamp_dir(), $this->storage->form_dir('.tampons'));
    }

    /**
     * Scénario: La transparence d'un tampon est reconnue
     *   Étant donné une image à fond transparent, une image opaque et un fichier qui n'est pas une image
     *   Quand on contrôle leur transparence
     *   Alors seule la première est reconnue comme transparente
     */
    public function testPngTransparencyDetection()
    {
        $this->assertTrue($this->storage->png_has_transparency($this->_png(true)));
        $this->assertFalse($this->storage->png_has_transparency($this->_png(false)));
        $this->assertFalse($this->storage->png_has_transparency('not a png'));
    }
}
