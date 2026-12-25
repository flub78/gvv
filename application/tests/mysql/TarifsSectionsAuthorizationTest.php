<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Droits d'écriture sur les produits, les tarifs et les sections : requêtes
 * HTTP réelles, avec un compte par rôle. Le test crée ses données, dont une
 * section, et les supprime.
 */
class TarifsSectionsAuthorizationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $produit;
    private $tarif;
    private $section;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $compte = $this->db->query("SELECT id, club FROM comptes"
            . " WHERE codec >= '7' AND codec < '8' AND club ="
            . " (SELECT MIN(id) FROM sections WHERE id > 0) LIMIT 1")->row();
        $this->assertNotEmpty($compte, 'compte de produits');
        $this->db->insert('produits', array('reference' => $this->prefixe,
            'description' => $this->prefixe, 'compte' => $compte->id,
            'club' => $compte->club));
        $this->produit = (int) $this->db->insert_id();
        $this->db->insert('tarifs', array('produit_id' => $this->produit,
            'date' => '2020-01-01', 'prix' => 56.78));
        $this->tarif = (int) $this->db->insert_id();
        $this->db->insert('sections', array('nom' => $this->prefixe,
            'description' => 'Avant'));
        $this->section = (int) $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->db->query('DELETE t FROM tarifs t JOIN produits p'
            . ' ON p.id = t.produit_id WHERE p.reference LIKE '
            . $this->db->escape($this->prefixe . '%'));
        $this->db->query('DELETE FROM produits WHERE reference LIKE '
            . $this->db->escape($this->prefixe . '%'));
        $this->db->where('nom', $this->prefixe)->delete('sections');
        $this->supprimer_comptes();
    }

    private function lire($table, $id)
    {
        return $this->db->where('id', $id)->get($table)->row_array() ?: null;
    }

    /** Envoie un formulaire de modification */
    private function envoyer($page, $id, array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url($page . '/formValidation/2'),
            array_merge($champs, array('original_id' => $id,
                'button' => 'Valider')), $cookie);
    }

    private function changer_prix($cookie)
    {
        return $this->envoyer('tarifs', $this->tarif, array_merge(
            $this->lire('tarifs', $this->tarif),
            array('date' => '01/01/2020', 'prix' => '99.99')), $cookie);
    }

    /** Modifie le produit, avec un seul tarif à 99,99 */
    private function changer_produit($cookie)
    {
        return $this->envoyer('produits', $this->produit, array_merge(
            $this->lire('produits', $this->produit), array(
                'description' => 'Apres', 'tarifs_json' => json_encode(array(
                    array('id' => $this->tarif, 'date' => '2020-01-01',
                        'prix' => '99.99', 'nb_tickets' => 0))))), $cookie);
    }

    /** Demande la création d'un produit à 10,00 ; le produit créé, ou NULL */
    private function creer_produit($reference, $cookie)
    {
        GvvTestHttp::post($this->url('produits/formValidation/1'), array(
            'id' => '', 'reference' => $reference, 'description' => 'Nouveau',
            'compte' => $this->lire('produits', $this->produit)['compte'],
            'public' => 1, 'is_cotisation' => 0, 'nb_personnes_max' => 1,
            'button' => 'Créer', 'tarifs_json' => json_encode(array(array(
                'id' => null, 'date' => '2020-01-01', 'prix' => '10',
                'nb_tickets' => 0)))), $cookie);
        return $this->db->where('reference', $reference)
            ->get('produits')->row_array() ?: null;
    }

    private function changer_section($cookie)
    {
        return $this->envoyer('sections', $this->section, array_merge(
            $this->lire('sections', $this->section),
            array('description' => 'Apres')), $cookie);
    }

    private function supprimer($page, $id, $cookie)
    {
        return GvvTestHttp::post($this->url("$page/delete/$id"), array(),
            $cookie);
    }

    private function assertLien($attendu, $lien, $page, $cookie, $message)
    {
        $r = $this->ouvrir($page, $cookie);
        $this->assertSame(200, $r['status'], $message);
        $this->assertStringContainsString($this->prefixe, $r['body'], $message);
        $this->assertSame($attendu, strpos($r['body'], $lien) !== false,
            "$message : $lien");
    }

    /**
     * @feature Facturation et tarifs
     * Scénario: Les tarifs sont consultables par tous mais protégés
     *   Étant donné un produit du club et son tarif
     *   Quand un simple membre ou un membre du bureau affiche les produits et les tarifs
     *   Alors il les voit, sans moyen d'en créer, d'en modifier ni d'en supprimer
     *   Et ses demandes de création, de modification et de suppression sont refusées
     *   Et le produit et le tarif sont inchangés
     */
    public function testOtherMembersOnlyReadPrices()
    {
        $avant = array($this->lire('produits', $this->produit),
            $this->lire('tarifs', $this->tarif));
        foreach (array(null, 'bureau') as $role) {
            $c = $this->connecter_role($role);
            $qui = $role ?: 'membre';
            foreach (array('produits' => 'produits/page',
                    'tarifs' => 'tarifs/page/' . $this->produit) as $p => $liste) {
                foreach (array('create', 'edit', 'delete') as $action) {
                    $this->assertLien(false, "$p/$action", $liste, $c, $qui);
                }
                $this->assertRefuse($this->ouvrir("$p/create", $c), "$qui $p");
            }
            $this->assertRefuse($this->ouvrir(
                'produits/edit/' . $this->produit, $c), $qui);
            $this->assertRefuse($this->ouvrir(
                'tarifs/edit/' . $this->tarif, $c), $qui);
            $this->assertNull(
                $this->creer_produit($this->prefixe . 'n', $c), $qui);
            $this->assertRefuse($this->changer_prix($c), $qui);
            $this->assertRefuse($this->changer_produit($c), $qui);
            $this->assertRefuse($this->envoyer('tarifs', $this->tarif,
                array('id' => $this->tarif, 'button' => 'Supprimer'), $c), $qui);
            $this->assertRefuse($this->supprimer('tarifs', $this->tarif, $c), $qui);
            $this->assertRefuse(
                $this->supprimer('produits', $this->produit, $c), $qui);
            $this->assertSame($avant, array(
                $this->lire('produits', $this->produit),
                $this->lire('tarifs', $this->tarif)), $qui);
        }
    }

    /**
     * @feature Facturation et tarifs
     * Scénario: Le trésorier et le conseil gèrent les produits et les tarifs
     *   Étant donné un produit du club et son tarif
     *   Quand le trésorier ou un membre du conseil affiche les produits et les tarifs
     *   Alors il peut en créer, les modifier et les supprimer
     *   Et ses modifications sont enregistrées
     *   Et le tarif puis le produit qu'il supprime disparaissent
     */
    public function testTreasurerAndBoardManagePrices()
    {
        foreach (array('tresorier', 'ca') as $role) {
            $c = $this->connecter_role($role);
            foreach (array('create', 'edit', 'delete') as $action) {
                $this->assertLien(true, "produits/$action", 'produits/page', $c, $role);
                $this->assertLien(true, "tarifs/$action",
                    'tarifs/page/' . $this->produit, $c, $role);
            }
            $this->db->where('id', $this->tarif)
                ->update('tarifs', array('prix' => 56.78));
            $this->changer_prix($c);
            $this->assertSame('99.99', $this->lire('tarifs', $this->tarif)['prix'], $role);

            $this->db->where('id', $this->produit)
                ->update('produits', array('description' => 'Avant'));
            $this->changer_produit($c);
            $this->assertSame('Apres',
                $this->lire('produits', $this->produit)['description'], $role);

            $nouveau = $this->creer_produit($this->prefixe . $role, $c);
            $this->assertNotNull($nouveau, "$role : produit créé");
            GvvTestHttp::post($this->url('tarifs/formValidation/1'),
                array('produit_id' => $nouveau['id'], 'date' => '01/01/2021',
                    'prix' => '20', 'nb_tickets' => 0, 'button' => 'Créer'), $c);
            $this->assertSame(array('10.00', '20.00'), array_column(
                $this->db->where('produit_id', $nouveau['id'])->order_by('date')
                    ->get('tarifs')->result_array(), 'prix'), $role);
        }
        $this->supprimer('tarifs', $this->tarif, $c);
        $this->assertNull($this->lire('tarifs', $this->tarif));
        $this->supprimer('produits', $this->produit, $c);
        $this->assertNull($this->lire('produits', $this->produit));
    }

    /**
     * @feature Facturation et tarifs
     * Scénario: Un trésorier ne touche pas aux tarifs d'une autre section
     *   Étant donné un produit d'une section et son tarif
     *   Et le trésorier d'une autre section, simple membre de celle-ci
     *   Quand il travaille dans l'une ou l'autre de ces sections
     *   Alors ses demandes de modification et de suppression du produit ou du tarif sont refusées
     *   Et il ne peut pas agir sur eux en passant par un produit de sa propre section
     *   Mais il gère les produits et les tarifs de sa section
     */
    public function testTreasurerOfAnotherSectionCannotChangePrices()
    {
        $produit = $this->lire('produits', $this->produit);
        $autre = $this->db->query('SELECT MIN(id) AS id FROM sections'
            . ' WHERE id > ' . (int) $produit['club']
            . ' AND id <> ' . $this->section)->row()->id;
        $this->assertNotEmpty($autre, 'il faut deux sections');
        $this->db->insert('produits', array('reference' => $this->prefixe . 'b',
            'description' => 'Avant', 'compte' => $produit['compte'],
            'club' => $autre));
        $sien = (int) $this->db->insert_id();
        $this->db->insert('tarifs', array('produit_id' => $sien,
            'date' => '2020-01-01', 'prix' => 10));
        $son_tarif = (int) $this->db->insert_id();

        $chez_lui = $this->connecter_role('tresorier', $autre);
        $ici = $this->connecter($this->prefixe . 'u' . (count($this->ids) - 1),
            null, array('section' => $produit['club']));
        $tarif = $this->lire('tarifs', $this->tarif);
        $lignes = function ($id) {
            return json_encode(array(array('id' => $id, 'date' => '2020-01-01',
                'prix' => '99.99', 'nb_tickets' => 0)));
        };
        foreach (array('chez lui' => $chez_lui, 'ici' => $ici) as $ou => $c) {
            $this->assertRefuse($this->ouvrir(
                'produits/edit/' . $this->produit, $c), $ou);
            $this->assertRefuse($this->ouvrir(
                'tarifs/edit/' . $this->tarif, $c), $ou);
            $this->assertRefuse($this->ouvrir(
                'tarifs/create?produit_id=' . $this->produit, $c), $ou);
            $this->assertRefuse($this->changer_prix($c), $ou);
            $this->assertRefuse($this->changer_produit($c), $ou);
            $this->assertRefuse($this->supprimer('tarifs', $this->tarif, $c), $ou);
            $this->assertRefuse(
                $this->supprimer('produits', $this->produit, $c), $ou);
            // Son produit sert de prétexte pour viser l'autre
            $this->assertRefuse($this->envoyer('produits', $sien, array_merge(
                $produit, array('reference' => $this->prefixe . 'b',
                    'tarifs_json' => $lignes($this->tarif))),
                $c), "$ou, par son produit");
            $this->assertRefuse($this->envoyer('tarifs', $son_tarif,
                array('id' => $son_tarif, 'produit_id' => $this->produit,
                    'date' => '01/01/2021', 'prix' => '1', 'nb_tickets' => 0),
                $c), "$ou, par son tarif");
            $this->assertSame(array($produit, $tarif), array(
                $this->lire('produits', $this->produit),
                $this->lire('tarifs', $this->tarif)), $ou);
        }
        $this->assertLien(false, 'produits/edit', 'produits/page', $ici, 'ici');
        $this->assertLien(false, 'tarifs/create',
            'tarifs/page/' . $this->produit, $ici, 'ici');

        // Chez lui, il modifie son produit, sans prendre le tarif de l'autre
        $this->assertLien(true, "produits/edit/$sien", 'produits/page',
            $chez_lui, 'chez lui');
        $this->envoyer('produits', $sien, array_merge(
            $this->lire('produits', $sien), array('description' => 'Apres',
                'tarifs_json' => $lignes($this->tarif))), $chez_lui);
        $this->assertSame('Apres', $this->lire('produits', $sien)['description']);
        $this->assertSame($tarif, $this->lire('tarifs', $this->tarif));
        $siens = $this->db->where('produit_id', $sien)->get('tarifs')->result_array();
        $this->assertSame(array('99.99'), array_column($siens, 'prix'));
        $this->supprimer('tarifs', $siens[0]['id'], $chez_lui);
        $this->assertNull($this->lire('tarifs', $siens[0]['id']));
    }

    /**
     * @feature Sections
     * Scénario: Seul l'administrateur du club gère les sections
     *   Étant donné une section du club
     *   Quand un simple membre, le trésorier ou un membre du conseil affiche les sections
     *   Alors il les voit, sans moyen d'en créer, d'en modifier ni d'en supprimer
     *   Et ses demandes sont refusées et la section est inchangée
     *   Mais l'administrateur du club peut la modifier puis la supprimer
     */
    public function testOnlyClubAdminManagesSections()
    {
        $avant = $this->lire('sections', $this->section);
        foreach (array(null, 'tresorier', 'ca') as $role) {
            $c = $this->connecter_role($role);
            $qui = $role ?: 'membre';
            foreach (array('create', 'edit', 'delete') as $action) {
                $this->assertLien(false, "sections/$action", 'sections/page', $c, $qui);
            }
            $this->assertRefuse($this->ouvrir('sections/create', $c), $qui);
            $this->assertRefuse(
                $this->ouvrir('sections/edit/' . $this->section, $c), $qui);
            $this->assertRefuse($this->changer_section($c), $qui);
            $this->assertRefuse(
                $this->supprimer('sections', $this->section, $c), $qui);
            $this->assertSame($avant, $this->lire('sections', $this->section), $qui);
        }

        $c = $this->connecter_role('club-admin');
        $this->assertLien(true, 'sections/create', 'sections/page', $c, 'admin');
        $this->changer_section($c);
        $this->assertSame('Apres',
            $this->lire('sections', $this->section)['description']);
        $this->supprimer('sections', $this->section, $c);
        $this->assertNull($this->lire('sections', $this->section));
    }
}
