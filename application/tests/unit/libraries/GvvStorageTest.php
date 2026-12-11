<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Gvv_storage.php';
if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
require_once APPPATH . 'helpers/gvv_paths_helper.php';

/*
 * @feature Stockage des fichiers
 */
class GvvStorageTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $data_root;

    protected function setUp(): void
    {
        $this->data_root = sys_get_temp_dir() . '/gvv_storage_test_' . uniqid();
        mkdir($this->data_root, 0700);
    }

    protected function tearDown(): void
    {
        Gvv_storage::configurer(false);
        $this->supprimer($this->data_root);
    }

    private function supprimer($chemin)
    {
        if (is_link($chemin) || is_file($chemin)) {
            unlink($chemin);
        } elseif (is_dir($chemin)) {
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer($chemin . '/' . $entree);
                }
            }
            rmdir($chemin);
        }
    }

    private function avec_racine()
    {
        Gvv_storage::configurer(array('data_root' => $this->data_root, 'club' => 'club-test'));
        return $this->data_root . '/clubs/club-test';
    }

    /**
     * Scénario: Sans configuration, une instance garde ses emplacements de fichiers
     *   Étant donné une instance sans emplacement de fichiers configuré
     *   Quand GVV cherche où se trouvent les fichiers déposés, les sauvegardes,
     *     les journaux et les autres fichiers de travail
     *   Alors chaque catégorie de fichiers est à l'endroit où elle était
     *     avant l'introduction du stockage centralisé
     *   Et les fichiers temporaires restent dans le répertoire temporaire du système,
     *     hors de l'arborescence servie par le web
     */
    public function testModeHistorique_ChaqueTypeResoutVersSonEmplacementActuel()
    {
        Gvv_storage::configurer(null);
        $code = realpath(APPPATH . '..');
        $attendus = array(
            'uploads' => $code . '/uploads',
            'backups' => $code . '/backups',
            'storage' => $code . '/application/storage',
            'public'  => $code . '/assets/images',
            'tmp'     => rtrim(realpath(sys_get_temp_dir()), '/'),
            'logs'    => $code . '/application/logs',
            'config'  => $code . '/application/config',
        );
        $this->assertSame(array_keys($attendus), Gvv_storage::types());
        foreach ($attendus as $type => $chemin) {
            $this->assertSame($chemin, Gvv_storage::racine($type), $type);
        }
        $this->assertSame($code . '/uploads/documents/', gvv_upload_path('documents/'));
        $this->assertSame($code . '/backups/', gvv_backup_path());
        $this->assertSame($code . '/application/logs/', gvv_log_path());
        $this->assertFalse(Gvv_storage::mode_racine_de_donnees());
    }

    /**
     * Scénario: Avec un emplacement configuré, les fichiers du club sont rangés hors du code
     *   Étant donné une instance configurée avec un emplacement de données et un club
     *   Quand GVV cherche où ranger un fichier
     *   Alors le fichier est rangé dans le répertoire de ce club, par catégorie
     *   Et le répertoire demandé est créé s'il n'existe pas
     */
    public function testRacineDeDonnees_CheminsSousLeRepertoireDuClub()
    {
        $club = $this->avec_racine();
        $this->assertTrue(Gvv_storage::mode_racine_de_donnees());
        foreach (Gvv_storage::types() as $type) {
            $this->assertSame($club . '/' . $type, Gvv_storage::racine($type));
        }
        $chemin = gvv_upload_path('documents/pilots/');
        $this->assertSame($club . '/uploads/documents/pilots/', $chemin);
        $this->assertDirectoryExists($chemin);
        $this->assertSame(02770, fileperms($chemin) & 07777);
        $this->assertSame($club . '/tmp/x.pdf', gvv_tmp_path('x.pdf'));
        $this->assertFalse(file_exists($club . "/tmp/x.pdf"));
    }

    /**
     * Scénario: Une configuration d'emplacement incorrecte est refusée
     *   Étant donné un identifiant de club mal formé, ou un emplacement de données relatif
     *   Quand l'instance est configurée avec
     *   Alors la configuration est refusée
     */
    public function testConfiguration_RefuseClubInvalideOuRacineRelative()
    {
        $invalides = array(
            array('data_root' => $this->data_root, 'club' => '../autre'),
            array('data_root' => $this->data_root, 'club' => 'Club'),
            array('data_root' => $this->data_root, 'club' => '-club'),
            array('data_root' => $this->data_root, 'club' => str_repeat('a', 33)),
            array('data_root' => $this->data_root, 'club' => null),
            array('data_root' => 'relatif/gvv', 'club' => 'club'),
        );
        foreach ($invalides as $i => $pointeur) {
            try {
                Gvv_storage::configurer($pointeur);
                $this->fail("configuration $i acceptée");
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Scénario: Un chemin qui sortirait de sa catégorie de fichiers est refusé
     *   Étant donné un nom de fichier qui remonte dans l'arborescence, est absolu
     *     ou contient un caractère nul
     *   Ou une catégorie de fichiers inconnue
     *   Quand GVV construit le chemin correspondant
     *   Alors la demande est refusée
     */
    public function testChemin_RefuseRemonteeAbsoluOctetNulEtTypeInconnu()
    {
        $this->avec_racine();
        $refus = array(
            array('uploads', '../backups/base.zip'),
            array('uploads', 'documents/../../backups/'),
            array('uploads', '..'),
            array('uploads', '/etc/passwd'),
            array('uploads', "documents/x\0.pdf"),
            array('inconnu', 'x'),
        );
        foreach ($refus as $i => list($type, $relatif)) {
            try {
                Gvv_storage::chemin($type, $relatif);
                $this->fail("chemin $i accepté");
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        // Un nom qui contient seulement « .. » n'est pas une remontée
        $this->assertStringEndsWith('/uploads/a..b.pdf', Gvv_storage::chemin('uploads', 'a..b.pdf'));
    }

    /**
     * Scénario: Les références de fichiers enregistrées par d'anciennes versions restent valables
     *   Étant donné un fichier déposé dans un club
     *   Et des références à ce fichier écrites sous les différentes formes
     *     utilisées par les versions précédentes de GVV, y compris dans une
     *     sauvegarde venant d'un autre serveur
     *   Quand GVV retrouve le fichier à partir de chacune de ces références
     *   Alors toutes désignent le même fichier
     */
    public function testResoudre_FormesHistoriquesEtCanoniqueDesignentLeMemeFichier()
    {
        $club = $this->avec_racine();
        $fichier = gvv_upload_path('documents/pilots/x/') . 'y.pdf';
        file_put_contents($fichier, 'pdf');
        $reel = realpath($fichier);

        foreach (array(
            'documents/pilots/x/y.pdf',
            './uploads/documents/pilots/x/y.pdf',
            'uploads/documents/pilots/x/y.pdf',
            $club . '/uploads/documents/pilots/x/y.pdf',
            '/var/www/html/autre-serveur/uploads/documents/pilots/x/y.pdf',
        ) as $reference) {
            $this->assertSame('documents/pilots/x/y.pdf', Gvv_storage::canonique('uploads', $reference), $reference);
            $this->assertSame($reel, Gvv_storage::resoudre('uploads', $reference), $reference);
        }

        $brouillon = gvv_storage_path('newsletter/editions/117/v12/') . 'brouillon.md';
        file_put_contents($brouillon, '# veille');
        $this->assertSame(realpath($brouillon), Gvv_storage::resoudre('storage',
            '/var/www/html/gvv.net/application/storage/newsletter/editions/117/v12/brouillon.md'));
    }

    /**
     * Scénario: Le fichier d'une sauvegarde venue d'un serveur installé sous un répertoire « uploads » est retrouvé
     *   Étant donné un fichier déposé dans un club
     *   Et une référence à ce fichier venant d'un autre serveur, dont le
     *     répertoire d'installation se trouve lui-même sous un répertoire
     *     nommé comme celui des fichiers déposés
     *   Quand GVV retrouve le fichier à partir de cette référence
     *   Alors il désigne bien ce fichier déposé
     */
    public function testResoudre_InstallationEtrangereSousUnRepertoireUploads()
    {
        $this->avec_racine();
        $fichier = gvv_upload_path('documents/pilots/x/') . 'y.pdf';
        file_put_contents($fichier, 'pdf');

        $reference = '/srv/uploads/gvv/uploads/documents/pilots/x/y.pdf';
        $this->assertSame('documents/pilots/x/y.pdf', Gvv_storage::canonique('uploads', $reference));
        $this->assertSame(realpath($fichier), Gvv_storage::resoudre('uploads', $reference));
    }

    /**
     * Scénario: Un fichier absent ou situé hors de sa catégorie n'est pas retrouvé
     *   Étant donné une référence vers un fichier qui n'existe pas
     *   Ou une référence qui, par un lien, mène à un fichier hors de sa catégorie
     *   Ou une référence qui remonte dans l'arborescence
     *   Quand GVV cherche le fichier
     *   Alors aucun fichier n'est désigné, ou la demande est refusée
     */
    public function testResoudre_AbsentLienSortantEtRemonteeNonResolus()
    {
        $club = $this->avec_racine();
        $this->assertNull(Gvv_storage::resoudre('uploads', 'documents/absent.pdf'));

        $secret = gvv_backup_path() . 'base.zip';
        file_put_contents($secret, 'sauvegarde');
        symlink($secret, gvv_upload_path() . 'lien.zip');
        $this->assertNull(Gvv_storage::resoudre('uploads', 'lien.zip'));

        $this->expectException(InvalidArgumentException::class);
        Gvv_storage::resoudre('uploads', './uploads/../backups/base.zip');
    }

    /**
     * Scénario: Une référence de fichier vide ou invalide ne désigne aucun fichier
     *   Étant donné une fiche dont la référence de fichier est vide, vaut zéro,
     *     ou remonte dans l'arborescence
     *   Quand GVV cherche le fichier correspondant
     *   Alors aucun fichier n'est désigné, sans erreur
     *   Et un fichier enregistré est désigné par sa référence sous toutes ses formes
     */
    public function testGvvFilePath_ReferencesVidesOuInvalidesSansErreur()
    {
        $this->avec_racine();
        foreach (array(null, '', '0', '../backups/base.zip', "x\0.pdf", '/etc/passwd') as $reference) {
            $this->assertNull(gvv_file_path('uploads', $reference), var_export($reference, true));
        }
        $fichier = gvv_upload_path('attachments/2025/') . 'f.pdf';
        file_put_contents($fichier, 'pdf');
        $this->assertSame(realpath($fichier), gvv_file_path('uploads', './uploads/attachments/2025/f.pdf'));
        $this->assertSame('attachments/2025/f.pdf', gvv_file_ref('uploads', $fichier));
    }
}
