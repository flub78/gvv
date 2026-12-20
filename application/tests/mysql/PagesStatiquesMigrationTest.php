<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Pages statiques
 *
 * Migration 194 : tables des pages statiques et reprise des procédures.
 *
 * Chaque test crée sa propre procédure et ses fichiers, et les supprime ;
 * le test de descente sauvegarde les pages existantes et les restitue à
 * l'identique.
 */
class PagesStatiquesMigrationTest extends TestCase
{
    /** PNG 1×1 */
    const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private $db;
    private $CI;
    private $procedure_ids = array();
    private $procedure_noms = array();
    /** Table des procédures recréée pour le test (supprimée par la 196) */
    private $table_recreee = FALSE;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->db = $this->CI->db;
        $this->CI->load->helper('gvv_paths');
        $this->CI->load->model('pages_model');
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/194_pages_statiques.php';
        // La reprise lit la table des procédures, supprimée depuis par la
        // migration 196 : elle est recréée vide le temps du test
        if (!$this->db->table_exists('procedures')) {
            require_once APPPATH . 'migrations/196_suppression_procedures.php';
            (new Migration_Suppression_procedures())->down();
            $this->table_recreee = TRUE;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->procedure_ids as $id) {
            $page = $this->db->where('procedure_id', $id)->get('pages')->row_array();
            if ($page) {
                $this->supprimer_repertoire(gvv_upload_path('pages/' . $page['id']));
                $this->db->where('id', $page['id'])->delete('pages');
            }
            $this->db->where('id', $id)->delete('procedures');
        }
        foreach ($this->procedure_noms as $nom) {
            $this->supprimer_repertoire(gvv_upload_path('procedures/' . $nom));
        }
        if ($this->table_recreee) {
            $this->db->query('DROP TABLE IF EXISTS `procedures`');
        }
    }

    private function supprimer_repertoire($dir)
    {
        $dir = rtrim($dir, '/');
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $f) {
            if ($f !== '.' && $f !== '..') {
                unlink($dir . '/' . $f);
            }
        }
        rmdir($dir);
    }

    /**
     * Procédure de test avec son markdown et des fichiers joints.
     *
     * @param array $fichiers nom => contenu
     */
    private function creer_procedure($markdown, array $fichiers = array())
    {
        $nom = 'test_mig194_' . uniqid();
        $this->db->insert('procedures', array(
            'name'       => $nom,
            'title'      => 'Procédure de test 194',
            'status'     => 'published',
            'created_by' => 'testadmin',
        ));
        $id = $this->db->insert_id();
        $this->procedure_ids[] = $id;
        $this->procedure_noms[] = $nom;

        $dir = rtrim(gvv_upload_path('procedures/' . $nom), '/');
        mkdir($dir, 0770, true);
        file_put_contents($dir . '/procedure_' . $nom . '.md', $markdown);
        foreach ($fichiers as $f => $contenu) {
            file_put_contents($dir . '/' . $f, $contenu);
        }
        return array($id, $nom);
    }

    private function monter()
    {
        $migration = new Migration_Pages_statiques();
        $this->assertTrue($migration->up());
    }

    /**
     * Scénario: Une procédure devient une page statique avec son contenu et ses images
     *   Étant donné une procédure dont le texte contient un emoji
     *   Et à laquelle sont jointes une image et un document qui n'est pas une image
     *   Quand le module des pages statiques est installé
     *   Alors une page reprend le titre et le texte de la procédure, à l'identique
     *   Et elle est en brouillon, réservée aux administrateurs du club
     *   Et l'image est jointe à la page, mais pas le document
     */
    public function testUp_ReprendUneProcedureAvecSonContenuEtSesImages()
    {
        $markdown = "# Inscription 🔍\n\n![Plan](plan.png)\n";
        list($id, $nom) = $this->creer_procedure($markdown, array(
            'plan.png'   => base64_decode(self::PNG),
            'notice.pdf' => '%PDF-1.4 pas une image',
        ));

        $this->monter();

        $page = $this->CI->pages_model->get_by_procedure($id);
        $this->assertNotNull($page);
        $this->assertSame('Procédure de test 194', $page['titre']);
        $this->assertSame($markdown, $page['markdown']);
        $this->assertSame(str_replace('_', '-', $nom), $page['slug']);
        $this->assertSame('brouillon', $page['etat']);
        $this->assertSame('roles', $page['acces']);
        $this->assertSame(array('club-admin'),
            $this->CI->pages_model->roles($page['id']));

        $dir = rtrim(gvv_upload_path('pages/' . $page['id']), '/');
        $this->assertFileExists($dir . '/plan.png');
        $this->assertFileNotExists($dir . '/notice.pdf');
    }

    /**
     * Scénario: Rejouer la reprise ne duplique pas les pages
     *   Étant donné une procédure déjà reprise en page statique
     *   Quand la reprise est rejouée
     *   Alors la procédure n'a toujours qu'une seule page
     */
    public function testUp_RejoueeNeDupliquePas()
    {
        list($id) = $this->creer_procedure("Texte\n");

        $this->monter();
        $this->monter();

        $this->assertSame(1, $this->db->where('procedure_id', $id)
            ->count_all_results('pages'));
    }

    /**
     * Scénario: Retirer le module des pages laisse les procédures intactes
     *   Étant donné les pages statiques installées
     *   Quand le module des pages statiques est retiré
     *   Alors les pages n'existent plus
     *   Mais les procédures et leurs fichiers sont toujours là
     */
    public function testDown_SupprimeLesPagesEtGardeLesProcedures()
    {
        list($id, $nom) = $this->creer_procedure("Texte\n");
        $this->monter();
        $nb_procedures = $this->db->count_all_results('procedures');

        $sauvegarde = $this->sauvegarder_pages();
        $migration = new Migration_Pages_statiques();
        try {
            $this->assertTrue($migration->down());

            $this->assertFalse($this->db->table_exists('pages'));
            $this->assertFalse($this->db->table_exists('pages_roles'));
            $this->assertFalse($this->db->table_exists('pages_emplacements'));
            $this->assertSame($nb_procedures, $this->db->count_all_results('procedures'));
            $this->assertFileExists(gvv_upload_path(
                'procedures/' . $nom . '/procedure_' . $nom . '.md'));
        } finally {
            $this->restaurer_pages($migration, $sauvegarde);
        }
    }

    /** Lignes des trois tables, lues en utf8mb4 */
    private function sauvegarder_pages()
    {
        return $this->CI->pages_model->en_utf8mb4(function () {
            $res = array();
            foreach (array('pages', 'pages_roles', 'pages_emplacements') as $t) {
                $res[$t] = $this->db->get($t)->result_array();
            }
            return $res;
        });
    }

    /**
     * Recrée les tables et y remet exactement les lignes sauvegardées ; les
     * pages que la remontée a reprises à nouveau, et leurs images, sont
     * retirées.
     */
    private function restaurer_pages($migration, array $sauvegarde)
    {
        $migration->up();
        $ids = array_column($sauvegarde['pages'], 'id');
        foreach ($this->db->get('pages')->result_array() as $page) {
            if (!in_array($page['id'], $ids)) {
                $this->supprimer_repertoire(gvv_upload_path('pages/' . $page['id']));
            }
        }
        $this->CI->pages_model->en_utf8mb4(function () use ($sauvegarde) {
            $this->db->query('DELETE FROM pages');
            foreach (array('pages', 'pages_roles', 'pages_emplacements') as $t) {
                foreach ($sauvegarde[$t] as $ligne) {
                    $this->db->insert($t, $ligne);
                }
            }
        });
    }
}
