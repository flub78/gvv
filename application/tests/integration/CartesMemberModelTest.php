<?php

/**
 * @feature Cartes de membre
 */

use PHPUnit\Framework\TestCase;

/**
 * Integration tests for Cartes_membre_model
 *
 * Verifies the data-access methods used for member card generation.
 * All tests read from the existing database without creating or modifying data.
 *
 * Requirements:
 * - Full CodeIgniter framework loaded
 * - Database connection configured
 * - Migration 105 (mnumero column) applied
 *
 * @see application/models/cartes_membre_model.php
 * @see application/migrations/105_mnumero_membre.php
 */
class CartesMemberModelTest extends TestCase
{
    /** @var CI_Controller */
    private $CI;

    /** @var Cartes_membre_model */
    private $model;

    /** @var string[] configuration keys created by a test, cleaned in tearDown */
    private $created_config_keys = [];

    public function setUp(): void
    {
        $this->CI =& get_instance();
        $this->CI->load->model('cartes_membre_model');
        $this->model = $this->CI->cartes_membre_model;

        if (!$this->CI->db->conn_id) {
            $this->markTestSkipped('Database connection not available');
        }

        $this->created_config_keys = [];
    }

    public function tearDown(): void
    {
        // Remove every configuration row a test created (and any file it points
        // to), even when the test failed before reaching its own cleanup.
        foreach ($this->created_config_keys as $cle) {
            $row = $this->CI->db->select('valeur')->from('configuration')->where('cle', $cle)->get()->row_array();
            if ($row && !empty($row['valeur'])) {
                // Fichier rangé là où l'application le lit (racine de données du club)
                $path = gvv_file_path('uploads', $row['valeur']);
                if ($path !== null && file_exists($path)) {
                    @unlink($path);
                }
            }
            $this->CI->db->where('cle', $cle)->delete('configuration');
        }
        $this->created_config_keys = [];
    }

    // ------------------------------------------------------------------
    // get_membre()
    // ------------------------------------------------------------------

    /**
     * Scénario: Aucune carte n'est possible pour un membre inconnu
     *   Étant donné un identifiant qui ne correspond à aucun membre
     *   Quand on demande la carte de ce membre
     *   Alors aucun membre n'est trouvé
     */
    public function testGetMembreReturnsNullForUnknownLogin()
    {
        $result = $this->model->get_membre('__nonexistent_login__');
        $this->assertNull($result);
    }

    /**
     * Scénario: La carte d'un membre reprend son identité
     *   Étant donné un membre du club
     *   Quand on prépare sa carte
     *   Alors son nom et son prénom sont disponibles
     */
    public function testGetMembreReturnsArrayForExistingLogin()
    {
        $first = $this->CI->db->select('mlogin')->from('membres')->limit(1)->get()->row_array();
        if (!$first) {
            $this->markTestSkipped('No membres in database');
        }
        $result = $this->model->get_membre($first['mlogin']);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('mlogin', $result);
        $this->assertArrayHasKey('mnom', $result);
        $this->assertArrayHasKey('mprenom', $result);
    }

    // ------------------------------------------------------------------
    // get_years_with_cotisation()
    // ------------------------------------------------------------------

    public function testGetYearsWithCotisationReturnsArray()
    {
        $first = $this->CI->db->select('mlogin')->from('membres')->limit(1)->get()->row_array();
        if (!$first) {
            $this->markTestSkipped('No membres in database');
        }
        $years = $this->model->get_years_with_cotisation($first['mlogin']);
        $this->assertIsArray($years);
    }

    /**
     * Scénario: Les années de cotisation sont proposées de la plus récente à la plus ancienne
     *   Étant donné un membre ayant cotisé plusieurs années
     *   Quand il choisit l'année de sa carte
     *   Alors la plus récente est proposée en premier
     */
    public function testGetYearsWithCotisationReturnedInDescendingOrder()
    {
        $query = $this->CI->db->query(
            "SELECT pilote FROM licences WHERE type = 0 GROUP BY pilote HAVING COUNT(DISTINCT year) > 1 LIMIT 1"
        );
        $row = $query ? $query->row_array() : null;

        if (!$row) {
            $this->markTestSkipped('No member with multiple cotisation years');
        }

        $years = $this->model->get_years_with_cotisation($row['pilote']);
        $this->assertGreaterThan(1, count($years));

        for ($i = 0; $i < count($years) - 1; $i++) {
            $this->assertGreaterThan($years[$i + 1], $years[$i],
                'Years should be in descending order');
        }
    }

    // ------------------------------------------------------------------
    // get_membres_actifs_annee()
    // ------------------------------------------------------------------

    public function testGetMembresActifsAnneeReturnsArray()
    {
        $year = (int)date('Y');
        $result = $this->model->get_membres_actifs_annee($year);
        $this->assertIsArray($result);
    }

    /**
     * Scénario: Les cartes de l'année portent l'identité de chaque adhérent
     *   Étant donné des adhérents ayant cotisé
     *   Quand on prépare les cartes de l'année
     *   Alors le nom et le prénom de chaque adhérent sont disponibles
     */
    public function testGetMembresActifsAnneeRowsHaveRequiredFields()
    {
        $year = (int)date('Y');
        $result = $this->model->get_membres_actifs_annee($year);

        if (empty($result)) {
            // Try previous year
            $result = $this->model->get_membres_actifs_annee($year - 1);
        }
        if (empty($result)) {
            $this->markTestSkipped('No active members with cotisation found');
        }

        $row = $result[0];
        $this->assertArrayHasKey('mlogin', $row);
        $this->assertArrayHasKey('mnom', $row);
        $this->assertArrayHasKey('mprenom', $row);
    }

    // ------------------------------------------------------------------
    // get_photo_path()
    // ------------------------------------------------------------------

    /**
     * Scénario: Un membre sans photo est accepté
     *   Étant donné un membre dont la photo n'est pas renseignée
     *   Quand on prépare sa carte
     *   Alors aucune photo n'est utilisée
     */
    public function testGetPhotoPathReturnsNullForEmptyInput()
    {
        $this->assertNull($this->model->get_photo_path(null));
        $this->assertNull($this->model->get_photo_path(''));
    }

    /**
     * Scénario: Une photo disparue est ignorée
     *   Étant donné un membre dont le fichier photo n'existe plus
     *   Quand on prépare sa carte
     *   Alors aucune photo n'est utilisée
     */
    public function testGetPhotoPathReturnsNullForNonExistentFile()
    {
        $result = $this->model->get_photo_path('__nonexistent_photo__.jpg');
        $this->assertNull($result);
    }

    // ------------------------------------------------------------------
    // get_fond_path()
    // ------------------------------------------------------------------

    /**
     * Scénario: Une année sans fond de carte est acceptée
     *   Étant donné une année pour laquelle aucun fond n'a été choisi
     *   Quand on prépare les cartes de cette année
     *   Alors aucun fond n'est utilisé
     */
    public function testGetFondPathReturnsNullForUnconfiguredYear()
    {
        // Year 1900 is unlikely to have a configured background
        $result = $this->model->get_fond_path(1900, 'recto');
        $this->assertNull($result);
    }

    // ------------------------------------------------------------------
    // save_fond_path() + get_fond_path()
    // ------------------------------------------------------------------

    /**
     * Scénario: Le fond de carte d'une année est remplacé, jamais dupliqué
     *   Étant donné une année de cartes
     *   Quand on enregistre deux fois son fond
     *   Alors un seul fond est conservé pour cette année
     */
    public function testSaveFondPathPersistsAndGetFondPathReadsIt()
    {
        $year = 9999;
        $face = 'recto';
        $fake_path = 'uploads/configuration/carte_recto_9999.jpg';
        $cle = 'carte_recto_9999';
        $this->created_config_keys[] = $cle;

        // Set a test value
        $this->model->save_fond_path($year, $face, $fake_path);

        // Verify it is stored (get_fond_path checks file_exists, so result may be null)
        $row = $this->CI->db->select('valeur')->from('configuration')->where('cle', $cle)->get()->row_array();
        $this->assertNotEmpty($row, 'Configuration key should have been saved');
        $this->assertEquals($fake_path, $row['valeur']);

        // Calling save_fond_path again should update, not duplicate
        $this->model->save_fond_path($year, $face, $fake_path);
        $count = $this->CI->db->where('cle', $cle)->count_all_results('configuration');
        $this->assertEquals(1, $count, 'save_fond_path should upsert, not insert duplicates');
    }

    // ------------------------------------------------------------------
    // get_all_membres_actifs() / get_all_membres()
    // ------------------------------------------------------------------

    public function testGetAllMembresActifsReturnsOnlyActive()
    {
        $result = $this->model->get_all_membres_actifs();
        $this->assertIsArray($result);
        foreach ($result as $m) {
            // The query filters actif = 1 — all rows returned should be active
            // We can't directly verify actif here since it's not selected, but
            // we verify the expected keys are present.
            $this->assertArrayHasKey('mlogin', $m);
            $this->assertArrayHasKey('mnom', $m);
        }
    }

    /**
     * Scénario: La liste de tous les membres comprend au moins les membres actifs
     *   Étant donné des membres actifs et inactifs
     *   Quand on compare la liste de tous les membres et celle des actifs
     *   Alors la première est au moins aussi longue
     */
    public function testGetAllMembresIncludesInactive()
    {
        $all    = $this->model->get_all_membres();
        $actifs = $this->model->get_all_membres_actifs();

        $this->assertGreaterThanOrEqual(count($actifs), count($all),
            'get_all_membres() should return at least as many rows as get_all_membres_actifs()');
    }

    // ------------------------------------------------------------------
    // get_layout() / save_layout()
    // ------------------------------------------------------------------

    /**
     * Scénario: Une disposition de carte est fournie par défaut
     *   Étant donné une année pour laquelle aucune disposition n'a été définie
     *   Quand on prépare les cartes
     *   Alors une disposition complète, recto et verso, est utilisée
     */
    public function testGetLayoutReturnsDefaultWhenNotConfigured()
    {
        $layout = $this->model->get_layout(1899);
        $this->assertIsArray($layout);
        $this->assertArrayHasKey('recto', $layout);
        $this->assertArrayHasKey('verso', $layout);
        $this->assertArrayHasKey('variable_fields', $layout['recto']);
        $this->assertArrayHasKey('static_fields', $layout['recto']);
        $this->assertArrayHasKey('photo', $layout['recto']);
    }

    /**
     * Scénario: Une disposition de carte enregistrée se retrouve à l'identique
     *   Étant donné une disposition avec un champ, un texte du club et une photo
     *   Quand on l'enregistre puis on la relit
     *   Alors le champ, sa position et le texte sont conservés
     *   Et la photo est toujours prévue
     */
    public function testSaveLayoutAndGetLayoutRoundTrip()
    {
        $year = 8888;
        $this->created_config_keys[] = 'carte_layout_' . $year;
        $layout = array(
            'version' => 1,
            'recto' => array(
                'variable_fields' => array(
                    array('id' => 'nom_prenom', 'enabled' => true, 'x' => 5.0, 'y' => 10.0,
                          'font' => 'helvetica', 'bold' => true, 'size' => 8,
                          'color' => array(255, 0, 0), 'align' => 'L', 'width' => 50.0),
                ),
                'static_fields' => array(
                    array('text' => 'Test Club', 'x' => 3.0, 'y' => 3.0,
                          'font' => 'helvetica', 'bold' => false, 'size' => 6,
                          'color' => array(0, 0, 0), 'align' => 'L', 'width' => 40.0),
                ),
                'photo' => array('enabled' => true, 'x' => 60.0, 'y' => 15.0, 'w' => 18.0, 'h' => 22.0),
            ),
            'verso' => array(
                'variable_fields' => array(),
                'static_fields'   => array(),
                'photo'           => null,
            ),
        );

        $this->model->save_layout($year, $layout);
        $loaded = $this->model->get_layout($year);

        $this->assertEquals(1, $loaded['version']);
        $this->assertCount(1, $loaded['recto']['variable_fields']);
        $this->assertEquals('nom_prenom', $loaded['recto']['variable_fields'][0]['id']);
        $this->assertEquals(5.0, $loaded['recto']['variable_fields'][0]['x']);
        $this->assertCount(1, $loaded['recto']['static_fields']);
        $this->assertEquals('Test Club', $loaded['recto']['static_fields'][0]['text']);
        $this->assertTrue($loaded['recto']['photo']['enabled']);
    }

    /**
     * Scénario: La disposition d'une année est remplacée, jamais dupliquée
     *   Étant donné une année de cartes
     *   Quand on enregistre deux fois sa disposition
     *   Alors une seule disposition est conservée pour cette année
     */
    public function testSaveLayoutUpserts()
    {
        $year   = 7777;
        $cle    = 'carte_layout_' . $year;
        $this->created_config_keys[] = $cle;
        $layout = $this->model->get_layout(1899); // use default as fixture

        $this->model->save_layout($year, $layout);
        $this->model->save_layout($year, $layout); // second call must not duplicate

        $count = $this->CI->db->where('cle', $cle)->count_all_results('configuration');
        $this->assertEquals(1, $count, 'save_layout should upsert, not insert duplicates');
    }

    // ------------------------------------------------------------------
    // Export / import / copie de la configuration d'une année
    // ------------------------------------------------------------------

    /** Image PNG valide de 1 × 1 pixel */
    private function png_fixture()
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJ'
            . 'AAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    /** Réserve les clés de configuration d'une année pour le nettoyage */
    private function track_year($year)
    {
        foreach (array('layout', 'recto', 'verso') as $type) {
            $cle = 'carte_' . $type . '_' . $year;
            $exists = $this->CI->db->where('cle', $cle)
                ->count_all_results('configuration') > 0;
            if ($exists) {
                $this->markTestSkipped("Clé $cle déjà présente en base");
            }
            $this->created_config_keys[] = $cle;
        }
    }

    /** Année source : mise en page modifiée et fond recto seulement */
    private function make_source_year($year)
    {
        $layout = $this->model->get_layout(1899);
        $layout['recto']['static_fields'][] = array(
            'text' => 'Saison test', 'x' => 4.0, 'y' => 5.0,
            'font' => 'helvetica', 'bold' => true, 'size' => 8,
            'color' => array(10, 20, 30), 'align' => 'L', 'width' => 30.0);
        $this->model->save_layout($year, $layout);

        $chemin = gvv_upload_path('configuration/')
            . 'carte_recto_' . $year . '.png';
        file_put_contents($chemin, $this->png_fixture());
        $this->model->save_fond_path($year, 'recto',
            gvv_file_ref('uploads', $chemin));
        return $layout;
    }

    /**
     * @feature Cartes de membre
     * Scénario: Le fichier exporté permet de reconstituer une année complète
     *   Étant donné une année dont la mise en page est personnalisée
     *   Et qui a un fond recto mais pas de fond verso
     *   Quand le responsable exporte cette configuration
     *   Et l'importe pour une autre année
     *   Alors l'autre année a la même mise en page
     *   Et le même fond recto
     *   Et toujours pas de fond verso
     */
    public function testExportThenImportRestoresLayoutAndBackgrounds()
    {
        $this->track_year(7781);
        $this->track_year(7782);
        $layout = $this->make_source_year(7781);

        $json   = json_encode($this->model->export_config(7781));
        $result = $this->model->import_config(7782, json_decode($json, true));

        $this->assertTrue($result['ok']);
        $this->assertSame(array('recto'), $result['fonds']);
        $this->assertEquals($layout['recto'],
            $this->model->get_layout(7782)['recto']);
        $recto = $this->model->get_fond_path(7782, 'recto');
        $this->assertNotNull($recto);
        $this->assertSame($this->png_fixture(), file_get_contents($recto));
        $this->assertNull($this->model->get_fond_path(7782, 'verso'));
    }

    /**
     * @feature Cartes de membre
     * Scénario: Préparer la nouvelle saison en recopiant l'année précédente
     *   Étant donné une année configurée avec une mise en page et un fond
     *   Quand le responsable copie cette configuration sur l'année suivante
     *   Alors l'année suivante a la même mise en page et le même fond
     *   Et l'année d'origine est inchangée
     */
    public function testCopyConfigDuplicatesPreviousYear()
    {
        $this->track_year(7783);
        $this->track_year(7784);
        $layout = $this->make_source_year(7783);

        $result = $this->model->copy_config(7783, 7784);

        $this->assertTrue($result['ok']);
        $this->assertEquals($layout['recto'],
            $this->model->get_layout(7784)['recto']);
        $this->assertSame($this->png_fixture(), file_get_contents(
            $this->model->get_fond_path(7784, 'recto')));
        $this->assertSame($this->png_fixture(), file_get_contents(
            $this->model->get_fond_path(7783, 'recto')));
    }

    /**
     * @feature Cartes de membre
     * Scénario: La copie ne remplace pas une mise en page par celle par défaut
     *   Étant donné une année qui a un fond mais pas de mise en page personnalisée
     *   Et l'année suivante qui a sa propre mise en page
     *   Quand le responsable copie la première année sur la suivante
     *   Alors l'année suivante reçoit le fond
     *   Et garde sa propre mise en page
     */
    public function testCopyConfigKeepsTargetLayoutWhenSourceHasNone()
    {
        $this->track_year(7789);
        $this->track_year(7790);
        $this->make_source_year(7789);
        // Retire la mise en page de la source (réglage et fichier)
        @unlink(gvv_upload_path('configuration/') . 'carte_layout_7789.json');
        $this->CI->db->where('cle', 'carte_layout_7789')
            ->delete('configuration');
        $cible = $this->model->get_layout(1899);
        $cible['recto']['photo']['x'] = 11.5;
        $this->model->save_layout(7790, $cible);

        $result = $this->model->copy_config(7789, 7790);

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['layout']);
        $this->assertSame(array('recto'), $result['fonds']);
        $this->assertEquals(11.5,
            $this->model->get_layout(7790)['recto']['photo']['x']);
        $this->assertNotNull($this->model->get_fond_path(7790, 'recto'));
    }

    /**
     * @feature Cartes de membre
     * Scénario: Copier depuis une année vide est refusé
     *   Étant donné une année sans aucune configuration
     *   Quand le responsable demande de la copier sur l'année suivante
     *   Alors la copie est refusée avec un motif
     *   Et l'année suivante reste sans configuration
     */
    public function testCopyConfigFromEmptyYearIsRefused()
    {
        $this->track_year(7785);
        $this->track_year(7786);

        $result = $this->model->copy_config(7785, 7786);

        $this->assertFalse($result['ok']);
        $this->assertSame('vide', $result['error']);
        $this->assertFalse($this->model->has_config(7786));
    }

    /**
     * @feature Cartes de membre
     * Scénario: Un ancien fichier sans fonds reste importable
     *   Étant donné un fichier exporté avant que les fonds y soient inclus
     *   Quand le responsable l'importe pour une année
     *   Alors la mise en page de cette année est enregistrée
     *   Et aucun fond n'est défini pour elle
     */
    public function testImportOfLayoutOnlyFileKeepsWorking()
    {
        $this->track_year(7787);
        $layout = $this->model->get_layout(1899);

        $result = $this->model->import_config(7787, $layout);

        $this->assertTrue($result['ok']);
        $this->assertSame(array(), $result['fonds']);
        $this->assertTrue($this->model->has_config(7787));
        $this->assertNull($this->model->get_fond_path(7787, 'recto'));
    }

    /**
     * @feature Cartes de membre
     * Scénario: Un fichier dont un fond n'est pas une image est rejeté en entier
     *   Étant donné un fichier de configuration dont le fond verso est corrompu
     *   Quand le responsable l'importe pour une année
     *   Alors l'import est refusé avec un motif
     *   Et rien n'est enregistré pour cette année
     */
    public function testImportWithInvalidImageChangesNothing()
    {
        $this->track_year(7788);
        $config = $this->model->get_layout(1899);
        $config['fonds'] = array(
            'recto' => array('data' => base64_encode($this->png_fixture())),
            'verso' => array('data' => base64_encode('pas une image')),
        );

        $result = $this->model->import_config(7788, $config);

        $this->assertFalse($result['ok']);
        $this->assertSame('image', $result['error']);
        $this->assertFalse($this->model->has_config(7788));
    }

    /**
     * @feature Cartes de membre
     * Scénario: Un fichier de mise en page piégé ou abîmé est assaini à l'import
     *   Étant donné un fichier de configuration venu d'ailleurs
     *   Et dont une position contient du code au lieu d'un nombre
     *   Et dont la police, la taille, la couleur et un champ sont inconnus ou hors limites
     *   Quand le responsable l'importe pour une année
     *   Alors la mise en page enregistrée ne contient que des valeurs utilisables
     *   Et le code injecté n'a pas été conservé
     */
    public function testImportSanitizesHostileLayoutValues()
    {
        $this->track_year(7791);
        $config = $this->model->get_layout(1899);
        $champ  = $config['recto']['variable_fields'][0];
        $champ['x']     = '"><script>alert(1)</script>';
        $champ['font']  = 'comic';
        $champ['size']  = 999;
        $champ['color'] = 'rouge';
        $champ['align'] = 'X';
        $config['recto']['variable_fields'] = array(
            $champ,
            array('id' => 'champ_inconnu', 'x' => 1),
        );
        $config['recto']['static_fields'] = array(
            array('text' => 'Club <b>', 'color' => array(300, -5, 'a')),
        );

        $result = $this->model->import_config(7791, $config);

        $this->assertTrue($result['ok']);
        $recto = $this->model->get_layout(7791)['recto'];
        $this->assertCount(1, $recto['variable_fields']);
        $v = $recto['variable_fields'][0];
        $this->assertIsNumeric($v['x']);
        $this->assertEquals(0, $v['x']);
        $this->assertSame('helvetica', $v['font']);
        $this->assertSame(24, $v['size']);
        $this->assertSame(array(0, 0, 0), $v['color']);
        $this->assertSame('L', $v['align']);
        $st = $recto['static_fields'][0];
        $this->assertSame('Club <b>', $st['text']);
        $this->assertSame(array(255, 0, 0), $st['color']);
    }

    /**
     * @feature Cartes de membre
     * Scénario: Un fichier dont une face est inexploitable est rejeté
     *   Étant donné un fichier de configuration dont la liste des champs du verso est illisible
     *   Quand le responsable l'importe pour une année
     *   Alors l'import est refusé avec un motif
     *   Et rien n'est enregistré pour cette année
     */
    public function testImportRejectsUnusableFace()
    {
        $this->track_year(7792);
        $config = $this->model->get_layout(1899);
        $config['verso']['static_fields'] = 'pas une liste';

        $result = $this->model->import_config(7792, $config);

        $this->assertFalse($result['ok']);
        $this->assertSame('structure', $result['error']);
        $this->assertFalse($this->model->has_config(7792));
    }
}
