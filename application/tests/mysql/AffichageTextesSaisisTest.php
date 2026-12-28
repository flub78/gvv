<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Un texte saisi (nom, adresse, description...) s'affiche tel quel et ne
 * devient jamais du code de la page. Les données portent une marque qui
 * fermerait un attribut et ouvrirait une balise si elle n'était pas échappée.
 *
 * @feature Socle technique
 */
class AffichageTextesSaisisTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private retirer_comptes;
    }

    const MARQUE = 'Zq"\'><gvvx>';

    private $membre;
    private $compte = 0;
    private $terrain = '';

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->membre = $this->prefixe;
        $this->db->insert('membres', array('mlogin' => $this->membre,
            'mnom' => self::MARQUE, 'mprenom' => self::MARQUE,
            'madresse' => self::MARQUE, 'ville' => self::MARQUE,
            'memail' => self::MARQUE, 'msexe' => 'M', 'actif' => 1,
            'categorie' => '0'));
        // Nommé d'après le préfixe : supprimé avec les comptes du test
        $this->compte = $this->creer_compte($this->membre, '411');
        $this->db->query('UPDATE comptes SET `desc` = '
            . $this->db->escape(self::MARQUE) . ', nom = '
            . $this->db->escape($this->prefixe . self::MARQUE)
            . ' WHERE id = ' . $this->compte);
        $this->terrain = 'Z' . substr($this->prefixe, -8);
        $this->db->insert('terrains', array('oaci' => $this->terrain,
            'nom' => self::MARQUE, 'comment' => self::MARQUE));
    }

    protected function tearDown(): void
    {
        $this->db->where('oaci', $this->terrain)->delete('terrains');
        $this->db->where('id', $this->compte)->delete('comptes');
        $this->db->where('mlogin', $this->membre)->delete('membres');
        $this->retirer_comptes();
    }

    /** Page ouverte par l'administrateur */
    private function page($page, $cookie)
    {
        $r = $this->ouvrir($page, $cookie);
        $this->assertSame(200, $r['status'], $page);
        return $r['body'];
    }

    /**
     * Scénario: Un texte saisi avec des guillemets et des chevrons s'affiche tel quel
     *   Étant donné un membre, un compte et un terrain dont les textes contiennent des guillemets et des chevrons
     *   Quand un administrateur ouvre les listes, les fiches et les états où ils figurent
     *   Alors ces textes sont affichés
     *   Et ils ne modifient aucune de ces pages
     */
    public function testEnteredTextNeverBecomesMarkup()
    {
        $cookie = $this->cookies[] = GvvTestHttp::login();
        foreach (array(
            'membre/page', 'membre/trombinoscope',
            'membre/edit/' . $this->membre,
            'event/create/' . $this->membre,
            'event/formation', 'event/fai',
            'archived_documents/pilot_documents/' . $this->membre,
            'compta/journal_compte/' . $this->compte, 'compta/create',
            'comptes/edit/' . $this->compte,
            'terrains/page', 'terrains/edit/' . $this->terrain,
            'tickets/create', 'vols_planeur/create',
        ) as $page) {
            $corps = $this->page($page, $cookie);
            $this->assertTrue(strpos($corps, 'gvvx') !== false,
                "$page : le texte est affiché");
            $this->assertFalse(strpos($corps, '<gvvx'),
                "$page : le texte modifie la page");
        }
    }

    /**
     * Scénario: Les listes gardent leurs photos, badges et liens
     *   Étant donné des listes qui présentent des badges de section ou des liens
     *   Quand un administrateur les ouvre
     *   Alors aucun code de page n'y est affiché à la place des badges et des liens
     */
    public function testListsKeepTheirLinksAndBadges()
    {
        $cookie = $this->cookies[] = GvvTestHttp::login();
        foreach (array('membre/page', 'membre/trombinoscope', 'avion/page',
            'planeur/page', 'attachments/page', 'pages_admin/page',
            'event/stats', 'comptes/general') as $page) {
            $corps = $this->page($page, $cookie);
            $this->assertNotRegExp(
                '/&lt;(a href|div|span|img|\/a&gt;)/', $corps, $page);
        }
        $this->assertStringContainsString('<div class="gendre_M">M</div>',
            $this->page('membre/page', $cookie));
    }
}
