<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Droits sur les contrôles de cohérence, les associations de comptes et les
 * rapports : requêtes HTTP réelles, avec un compte utilisateur par rôle. Le
 * test crée ses données et les supprime.
 *
 * @feature Comptabilité
 */
class DbchecksAuthorizationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $autre_section;
    private $ecriture;
    private $association;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $sections = $this->db->query(
            'SELECT id FROM sections WHERE id > 0 ORDER BY id LIMIT 2')
            ->result_array();
        $this->assertCount(2, $sections, 'il faut deux sections');
        $this->section = (int) $sections[0]['id'];
        $this->autre_section = (int) $sections[1]['id'];

        $this->ecriture = $this->creer_ecriture();
        $this->db->insert('associations_ecriture', array(
            'string_releve' => $this->prefixe . ' operation',
            'id_ecriture_gvv' => $this->ecriture));
        $this->association = (int) $this->db->insert_id();
        $this->db->query('INSERT INTO reports'
            . ' (nom, titre, fields_list, align, width, landscape, `sql`)'
            . " VALUES ('{$this->prefixe}', '{$this->prefixe}', 'un',"
            . " 'left', '10', 0, 'select 1 as un')");
    }

    protected function tearDown(): void
    {
        foreach (array('associations_ecriture' => 'string_releve',
                'associations_of' => 'nom_of', 'reports' => 'nom',
                'ecritures' => 'description') as $table => $champ) {
            $this->db->query("DELETE FROM $table"
                . " WHERE $champ LIKE '{$this->prefixe}%'");
        }
        $this->supprimer_comptes();
    }

    private function creer_ecriture($gel = 0)
    {
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'),
            'compte1' => $this->creer_compte(null, '512'),
            'compte2' => $this->creer_compte(null, '512'),
            'montant' => 12.34,
            'description' => $this->prefixe . ' ecriture', 'gel' => $gel,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        return (int) $this->db->insert_id();
    }

    private function nombre($table, $champ)
    {
        return (int) $this->db->query("SELECT COUNT(*) AS n FROM $table"
            . " WHERE $champ LIKE '{$this->prefixe}%'")->row()->n;
    }

    private function supprimer_ecriture($id, $cookie)
    {
        return GvvTestHttp::post(
            $this->url('dbchecks/delete_ecritures/sections'),
            array('selection' => array('cbdel_' . $id)), $cookie);
    }

    private function supprimer_association($cookie)
    {
        return GvvTestHttp::post($this->url('dbchecks/delete_associations'),
            array('selection' => array('cbdel_' . $this->association)),
            $cookie);
    }

    private function associer($cookie)
    {
        return GvvTestHttp::post($this->url('associations_of/associate'),
            array('id_of' => 987654, 'nom_of' => $this->prefixe,
                'cptGVV' => $this->creer_compte(null, '411')), $cookie);
    }

    private function dupliquer($cookie)
    {
        return GvvTestHttp::post(
            $this->url('reports/clone_elt/' . $this->prefixe), array(),
            $cookie);
    }

    /**
     * Scénario: Les contrôles de cohérence de la comptabilité sont réservés au trésorier
     *   Étant donné un trésorier, un membre du conseil et un simple membre
     *   Quand chacun ouvre les pages de contrôle de cohérence
     *   Alors elles sont présentées au trésorier
     *   Mais elles sont refusées aux autres
     */
    public function testPagesAreForTreasurer()
    {
        $pages = array('dbchecks', 'dbchecks/volsp', 'dbchecks/volsa',
            'dbchecks/achats', 'dbchecks/soldes', 'dbchecks/sections',
            'dbchecks/associations_orphelines');
        foreach (array(null, 'ca') as $role) {
            $cookie = $this->connecter_role($role);
            foreach ($pages as $page) {
                $this->assertRefuse($this->ouvrir($page, $cookie),
                    "$page $role");
            }
        }
        $cookie = $this->connecter_role('tresorier');
        foreach ($pages as $page) {
            $this->assertSame(200,
                $this->ouvrir($page, $cookie)['status'], $page);
        }
    }

    /**
     * Scénario: Un membre ne peut pas supprimer d'écriture ni de rapprochement
     *   Étant donné une écriture rapprochée d'une opération bancaire
     *   Quand un simple membre ou un membre du conseil demande sa suppression ou celle du rapprochement
     *   Alors la demande est refusée
     *   Et l'écriture et le rapprochement sont conservés
     */
    public function testOthersCannotDelete()
    {
        foreach (array(null, 'ca') as $role) {
            $cookie = $this->connecter_role($role);
            $this->assertRefuse(
                $this->supprimer_ecriture($this->ecriture, $cookie), "$role");
            $this->assertRefuse(
                $this->supprimer_association($cookie), "$role");
        }
        $this->assertSame(1, $this->nombre('ecritures', 'description'));
        $this->assertSame(1,
            $this->nombre('associations_ecriture', 'string_releve'));
    }

    /**
     * Scénario: Un trésorier ne supprime pas l'écriture d'une autre section
     *   Étant donné une écriture d'une section
     *   Quand le trésorier d'une autre section demande sa suppression
     *   Alors le motif du refus lui est indiqué
     *   Et l'écriture est conservée
     */
    public function testTreasurerOfAnotherSectionCannotDelete()
    {
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        $this->supprimer_ecriture($this->ecriture, $cookie);
        $this->assertStringContainsString('autre section',
            $this->ouvrir('dbchecks/sections', $cookie)['body']);
        $this->assertSame(1, $this->nombre('ecritures', 'description'));
    }

    /**
     * Scénario: Le trésorier supprime les écritures et les rapprochements de sa section
     *   Étant donné une écriture gelée et une écriture qui ne l'est pas
     *   Quand le trésorier de la section demande la suppression de chacune
     *   Alors celle qui n'est pas gelée est supprimée
     *   Mais l'autre est conservée et le motif lui est indiqué
     *   Et il peut supprimer un rapprochement
     */
    public function testTreasurerDeletes()
    {
        $cookie = $this->connecter_role('tresorier');
        $this->supprimer_association($cookie);
        $this->assertSame(0,
            $this->nombre('associations_ecriture', 'string_releve'));

        $gelee = $this->creer_ecriture(1);
        $this->supprimer_ecriture($gelee, $cookie);
        $this->assertStringContainsString('écriture gelée',
            $this->ouvrir('dbchecks/sections', $cookie)['body']);
        $this->assertSame(2, $this->nombre('ecritures', 'description'));

        $this->supprimer_ecriture($this->ecriture, $cookie);
        $this->assertStringContainsString('supprimée',
            $this->ouvrir('dbchecks/sections', $cookie)['body']);
        $this->assertSame(1, $this->nombre('ecritures', 'description'));
    }

    /**
     * Scénario: Un simple membre n'associe pas de comptes et ne duplique pas de rapport
     *   Étant donné un simple membre connecté
     *   Quand il demande l'association d'un compte ou la copie d'un rapport
     *   Alors les demandes sont refusées
     *   Et rien n'est créé
     */
    public function testMemberCannotAssociateNorDuplicate()
    {
        $cookie = $this->connecter_role();
        $this->assertRefuse($this->associer($cookie), 'association');
        $this->assertRefuse($this->dupliquer($cookie), 'rapport');
        $this->assertSame(0, $this->nombre('associations_of', 'nom_of'));
        $this->assertSame(1, $this->nombre('reports', 'nom'));
    }

    /**
     * Scénario: Les responsables associent les comptes et dupliquent les rapports
     *   Étant donné un trésorier et un membre du conseil
     *   Quand le trésorier associe un compte et que le membre du conseil copie un rapport
     *   Alors l'association et la copie sont enregistrées
     */
    public function testOfficersAssociateAndDuplicate()
    {
        $r = $this->associer($this->connecter_role('tresorier'));
        $this->assertSame('success',
            json_decode($r['body'], true)['status'] ?? null);
        $this->assertSame('Association enregistrée.',
            json_decode($r['body'], true)['message'] ?? null);
        $this->assertSame(1, $this->nombre('associations_of', 'nom_of'));

        $this->dupliquer($this->connecter_role('ca'));
        $this->assertSame(2, $this->nombre('reports', 'nom'));
    }

    /**
     * Scénario: Un lien piégé ne modifie rien
     *   Étant donné un administrateur connecté
     *   Quand il suit un lien qui demande une suppression, une association ou une copie
     *   Alors la demande est refusée parce qu'elle ne vient pas d'un bouton de l'application
     */
    public function testLinksAreRefused()
    {
        $cookie = $this->connecter_role('club-admin');
        foreach (array('dbchecks/delete_ecritures/index',
                'dbchecks/delete_associations',
                'associations_of/associate?id_of=1&nom_of=' . $this->prefixe,
                'reports/clone_elt/' . $this->prefixe) as $lien) {
            $this->assertSame(405,
                $this->ouvrir($lien, $cookie)['status'], $lien);
        }
        $this->assertSame(0, $this->nombre('associations_of', 'nom_of'));
        $this->assertSame(1, $this->nombre('reports', 'nom'));
    }
}
