<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Exports CSV et PDF des comptes et des vols, demandés par HTTP. Le test crée
 * une section, avec ses écritures et ses vols, et supprime le tout : les
 * montants attendus ne dépendent pas des autres données du club.
 *
 * @feature Exports
 */
class ExportsDonneesTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $nom;
    private $machine;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        // Lettres seules : retrouvées telles quelles dans chaque format
        $this->nom = 'ZEXP' . strtr(substr($this->prefixe, -6),
            '0123456789abcdef', 'ABCDEFGHIJKLMNOP');
        $this->machine = substr($this->nom, 0, 10);
        $this->db->insert('sections', array('nom' => $this->nom,
            'gestion_avions' => 1));
        $this->section = (int) $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->db->where('club', $this->section)->delete('ecritures');
        $this->db->where('club', $this->section)->delete('volsa');
        $this->db->where('club', $this->section)->delete('vols_decouverte');
        $this->db->where('vpmacid', $this->machine)->delete('volsp');
        $this->db->where('macimmat', $this->machine)->delete('machinesa');
        $this->db->where('mpimmat', $this->machine)->delete('machinesp');
        $this->db->where('mnom', $this->nom)->delete('membres');
        $this->supprimer_comptes();
        $this->db->where('id', $this->section)->delete('sections');
    }

    /** Recettes de 1 234,56 € et dépenses de 234,11 €, payées en banque */
    private function creer_ecritures()
    {
        $club = array('club' => $this->section);
        $banque = $this->creer_compte(null, '512', $club);
        foreach (array(
            array($banque, $this->creer_compte(null, '706', $club), 1234.56),
            array($this->creer_compte(null, '606', $club), $banque, 234.11),
        ) as list($debit, $credit, $montant)) {
            $this->db->insert('ecritures', array(
                'annee_exercise' => date('Y'), 'date_op' => date('Y-m-d'),
                'date_creation' => date('Y-m-d'), 'compte1' => $debit,
                'compte2' => $credit, 'montant' => $montant,
                'description' => $this->prefixe, 'gel' => 0,
                'saisie_par' => 'phpunit', 'club' => $this->section));
        }
    }

    private function creer_vols()
    {
        $this->db->insert('membres', array('mlogin' => $this->prefixe,
            'mnom' => $this->nom, 'mprenom' => 'Pilote'));
        $this->db->insert('machinesa', array('macimmat' => $this->machine,
            'macconstruc' => 'Test', 'macmodele' => 'Test',
            'maprix' => 'Test', 'maprixdc' => 'Test',
            'maprixproprio' => 'Test', 'club' => $this->section));
        $this->db->insert('machinesp', array('mpimmat' => $this->machine,
            'mpconstruc' => 'Test', 'mpmodele' => 'Test', 'mprix' => 'Test',
            'mprix_forfait' => 'Test', 'mprix_moteur' => 'Test',
            'club' => $this->section));
        $this->db->insert('volsa', array('vadate' => date('Y-m-d'),
            'vapilid' => $this->prefixe, 'vamacid' => $this->machine,
            'vacdeb' => 100, 'vacfin' => 101.25, 'vaduree' => 1.25,
            'vaobs' => 'OBSAVION', 'vadc' => 0, 'vacategorie' => 0,
            'vahdeb' => 0, 'vahfin' => 0, 'club' => $this->section,
            'saisie_par' => 'phpunit'));
        $this->db->insert('volsp', array('vpdate' => date('Y-m-d'),
            'vppilid' => $this->prefixe, 'vpmacid' => $this->machine,
            'vpcdeb' => 10, 'vpcfin' => 11.35, 'vpduree' => 95,
            'vpautonome' => 1, 'vpobs' => 'OBSPLANEUR', 'vpdc' => 0,
            'vpcategorie' => 0, 'vpticcolle' => 0,
            'saisie_par' => 'phpunit'));
        $this->db->insert('vols_decouverte', array(
            'date_vente' => date('Y-m-d'), 'club' => $this->section,
            'date_validite' => date('Y-m-d', strtotime('+1 year')),
            'product' => 'VDTEST', 'saisie_par' => 'phpunit',
            'beneficiaire' => $this->nom));
    }

    private function exporter($page, $cookie)
    {
        $r = $this->ouvrir($page, $cookie);
        $this->assertSame(200, $r['status'], $page);
        $this->assertStringNotContainsString('A PHP Error', $r['body'], $page);
        return $r['body'];
    }

    /** Textes d'un PDF, dont les pages sont compressées */
    private function textes($pdf, $page)
    {
        $this->assertStringStartsWith('%PDF', $pdf, $page);
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flux);
        $textes = '';
        foreach ($flux[1] as $f) {
            $textes .= (string) @gzuncompress($f);
        }
        // Les textes y sont en UTF-16
        return str_replace("\0", '', $textes);
    }

    /** Le montant figure dans le texte, quel que soit son format */
    private function assertMontant($montant, $texte, $page)
    {
        $motif = strtr(number_format($montant, 2, ',', ' '),
            array(' ' => '\D{0,3}', ',' => '[.,]'));
        $this->assertMatchesPattern("/(?<!\d)$motif(?!\d)/",
            $texte, "$montant dans $page");
    }

    private function assertMatchesPattern($motif, $texte, $message)
    {
        $this->assertSame(1, preg_match($motif, $texte), $message);
    }

    public static function exports_des_comptes()
    {
        return array(
            'compte de résultat' => array('comptes/export_resultat/%s',
                array(1234.56, 234.11, 1000.45)),
            'tableau de bord' => array('comptes/dashboard/%s',
                array(1234.56, 234.11, 1000.45)),
            'bilan' => array('comptes/export_bilan/%s', array(1000.45)),
            'balance' => array('comptes/balance_%s', array(1234.56, 234.11)),
        );
    }

    /**
     * Scénario: Le trésorier exporte les comptes de sa section
     *   Étant donné une section qui a reçu 1 234,56 € et dépensé 234,11 €
     *   Quand son trésorier exporte le compte de résultat, le tableau de bord, le bilan ou la balance
     *   Alors le tableau et le document PDF contiennent les montants de la section
     *   Et le résultat est de 1 000,45 €
     *
     * @dataProvider exports_des_comptes
     */
    public function testAccountsExportsContainTheAmounts($page, $montants)
    {
        $this->creer_ecritures();
        $cookie = $this->connecter_role('tresorier', $this->section);
        foreach (array('csv', 'pdf') as $format) {
            $adresse = sprintf($page, $format);
            $contenu = $this->exporter($adresse, $cookie);
            $texte = $format === 'pdf' ? $this->textes($contenu, $adresse)
                : $contenu;
            foreach ($montants as $montant) {
                $this->assertMontant($montant, $texte, $adresse);
            }
        }
    }

    /**
     * Scénario: Un simple membre n'exporte pas les comptes
     *   Étant donné un membre sans responsabilité
     *   Quand il demande l'export des comptes de sa section
     *   Alors aucun montant ne lui est donné
     */
    public function testPlainMemberCannotExportTheAccounts()
    {
        $this->creer_ecritures();
        $cookie = $this->connecter_role(null, $this->section);
        foreach (self::exports_des_comptes() as list($page)) {
            foreach (array('csv', 'pdf') as $format) {
                $this->assertRefuse($this->ouvrir(sprintf($page, $format),
                    $cookie), sprintf($page, $format));
            }
        }
    }

    public static function exports_des_vols()
    {
        return array(
            'vols avion' => array('planchiste', array('vols_avion/csv',
                'vols_avion/pdf'), 'OBSAVION'),
            'vols planeur' => array('planchiste', array('vols_planeur/csv',
                'vols_planeur/pdf'), 'OBSPLANEUR'),
            'vols de découverte' => array('gestion_vd', array(
                'vols_decouverte/export/csv', 'vols_decouverte/export/pdf'),
                'VDTEST'),
        );
    }

    /**
     * Scénario: Un responsable exporte les vols
     *   Étant donné un vol avion, un vol planeur et un vol de découverte
     *   Quand le responsable de ces vols en exporte la liste
     *   Alors le tableau et le document PDF contiennent le vol et son pilote ou son bénéficiaire
     *
     * @dataProvider exports_des_vols
     */
    public function testFlightExportsContainTheFlight($role, $pages, $detail)
    {
        $this->creer_vols();
        $cookie = $this->connecter_role($role, $this->section);
        foreach ($pages as $page) {
            $contenu = $this->exporter($page, $cookie);
            if (strpos($page, 'pdf')) {
                $contenu = $this->textes($contenu, $page);
            }
            $this->assertStringContainsString($this->nom, $contenu, $page);
            $this->assertStringContainsString($detail, $contenu, $page);
        }
    }

    /**
     * Scénario: Le planchiste exporte l'activité des planeurs
     *   Étant donné un planeur qui a volé 1 h 35 dans l'année
     *   Quand le planchiste demande les documents d'activité par planeur et par mois
     *   Alors ils sont produits
     *   Et l'activité par planeur présente ce planeur et ses heures
     *   Mais un simple membre ne les obtient pas
     */
    public function testGliderActivityDocuments()
    {
        $this->creer_vols();
        $annee = date('Y');
        $cookie = $this->connecter_role('planchiste', $this->section);
        $machines = $this->textes($this->exporter(
            "vols_planeur/pdf_machine/$annee", $cookie), 'par planeur');
        // Les heures suivent l'immatriculation, sous la forme 1.35
        $this->assertMatchesPattern(
            "/\\({$this->machine}\\).{1,400}?\\(1\\.35\\)/s", $machines,
            'planeur et heures');
        $this->textes($this->exporter("vols_planeur/pdf_month/$annee",
            $cookie), 'par mois');

        $membre = $this->connecter_role(null, $this->section);
        foreach (array('pdf_machine', 'pdf_month') as $page) {
            $this->assertRefuse($this->ouvrir("vols_planeur/$page/$annee",
                $membre), $page);
        }
    }
}
