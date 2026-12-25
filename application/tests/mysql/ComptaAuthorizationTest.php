<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Droits sur les comptes, écritures et justificatifs : requêtes HTTP réelles,
 * avec un compte utilisateur par rôle. Le test crée ses données et
 * les supprime ; l'écriture, insérée en base, ne change aucun solde.
 *
 * @feature Comptabilité
 */
class ComptaAuthorizationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    /** Section du compte de test, et une autre */
    private $section;
    private $autre_section;

    private $titulaire;
    private $compte;
    private $ecriture;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $sections = $this->db->query(
            'SELECT id FROM sections WHERE id > 0 ORDER BY id LIMIT 2')
            ->result_array();
        $this->assertCount(2, $sections, 'il faut deux sections');
        $this->section = (int) $sections[0]['id'];
        $this->autre_section = (int) $sections[1]['id'];

        $this->titulaire = $this->prefixe . 'tit';
        $this->creer('tit');
        $this->db->insert('membres', array('mlogin' => $this->titulaire,
            'mnom' => $this->prefixe, 'mprenom' => 'Titulaire'));
        $this->compte = $this->creer_compte($this->titulaire);
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'), 'compte1' => $this->compte,
            'compte2' => $this->creer_compte(null), 'montant' => 12.34,
            'description' => $this->prefixe . ' ecriture', 'gel' => 0,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        $this->ecriture = (int) $this->db->insert_id();
        $this->db->insert('attachments', array(
            'referenced_table' => 'ecritures',
            'referenced_id' => (string) $this->ecriture,
            'description' => $this->prefixe . ' justificatif',
            'file' => 'uploads/attachments/absent.pdf',
            'club' => $this->section));
    }

    protected function tearDown(): void
    {
        $this->db->query('DELETE FROM attachments WHERE'
            . " description LIKE '{$this->prefixe}%'");
        $this->db->where('description', $this->prefixe . ' ecriture')
            ->delete('ecritures');
        $this->db->where('nom', $this->prefixe)->delete('comptes');
        $this->db->where('mlogin', $this->titulaire)->delete('membres');
        $this->supprimer_comptes();
    }

    private function creer_compte($pilote)
    {
        $this->db->insert('comptes', array('nom' => $this->prefixe,
            'pilote' => $pilote, 'codec' => '411',
            'saisie_par' => 'phpunit', 'club' => $this->section));
        return (int) $this->db->insert_id();
    }

    private function connecter_titulaire()
    {
        return $this->connecter($this->titulaire, null,
            array('section' => $this->section));
    }

    private function ecriture()
    {
        return $this->db->where('id', $this->ecriture)
            ->get('ecritures')->row_array();
    }

    private function lignes_journal($cookie)
    {
        $r = $this->ouvrir('compta/datatable_journal_compte/' . $this->compte
            . '/' . $this->section . '?sEcho=1&iDisplayStart=0&iDisplayLength=10',
            $cookie);
        $this->assertSame(200, $r['status']);
        return (array) json_decode($r['body'], true);
    }

    /** Exporte le compte ; $section : section indiquée dans l'adresse */
    private function exporter($bouton, $cookie, $section = null)
    {
        return GvvTestHttp::post($this->url('compta/export/' . $this->compte
            . ($section ? "/$section" : '')), array('button' => $bouton), $cookie);
    }

    /** Second moyen de geler ou dégeler : la case des listes d'écritures */
    private function basculer($etat, $cookie)
    {
        $r = GvvTestHttp::post($this->url('compta/switch_line/'
            . $this->ecriture . "/$etat/0/0"), array(), $cookie);
        return json_decode($r['body'], true)['success'] ?? null;
    }

    /** Envoie l'écriture avec un montant de 99,99 */
    private function changer_montant($cookie)
    {
        return GvvTestHttp::post($this->url('compta/formValidation/2'),
            array_merge($this->ecriture(), array('montant' => '99.99',
                'original_id' => $this->ecriture, 'date_op' => date('d/m/Y'),
                'date_creation' => date('d/m/Y'), 'button' => 'Valider')),
            $cookie);
    }

    private function geler($cookie)
    {
        $r = GvvTestHttp::post($this->url('compta/toggle_gel'),
            array('id' => $this->ecriture, 'gel' => 1), $cookie);
        return json_decode($r['body'], true)['success'] ?? null;
    }

    /**
     * Scénario: Un compte est visible de son titulaire et des responsables
     *   Étant donné le compte d'un membre, avec une écriture
     *   Quand son titulaire, le trésorier, le bureau ou le conseil l'affiche
     *   Alors le compte et ses écritures leur sont montrés
     *   Mais un autre membre ne voit ni le compte ni ses écritures
     */
    public function testAccountIsShownToOwnerAndOfficers()
    {
        $page = 'compta/journal_compte/' . $this->compte;
        $admis = array('titulaire' => $this->connecter_titulaire());
        foreach (array('tresorier', 'bureau', 'ca') as $role) {
            $admis[$role] = $this->connecter_role($role);
        }
        foreach ($admis as $qui => $cookie) {
            $this->assertSame(200, $this->ouvrir($page, $cookie)['status'], $qui);
            $this->assertStringContainsString('12,34',
                json_encode($this->lignes_journal($cookie)), $qui);
        }

        $autre = $this->connecter_role();
        $this->assertRefuse($this->ouvrir($page, $autre), 'autre membre');
        $this->assertArrayNotHasKey('aaData', $this->lignes_journal($autre));
    }

    /**
     * Scénario: Seul le trésorier de la section peut agir depuis le journal
     *   Étant donné le compte d'un membre, avec une écriture
     *   Quand le trésorier de la section affiche le journal
     *   Alors il peut ouvrir l'écriture pour la modifier, et la geler
     *   Mais le titulaire, le bureau et le conseil ne le peuvent pas
     */
    public function testOnlyTreasurerGetsActionsInTheJournal()
    {
        $modifier = 'compta/edit/' . $this->ecriture;
        $lecture = array('titulaire' => $this->connecter_titulaire(),
            'bureau' => $this->connecter_role('bureau'),
            'ca' => $this->connecter_role('ca'));
        foreach ($lecture as $qui => $cookie) {
            $lignes = json_encode($this->lignes_journal($cookie),
                JSON_UNESCAPED_SLASHES);
            $this->assertStringContainsString('gel-checkbox', $lignes, $qui);
            $this->assertStringContainsString('disabled=', $lignes, $qui);
            $this->assertStringNotContainsString($modifier, $lignes, $qui);
        }
        $lignes = json_encode($this->lignes_journal(
            $this->connecter_role('tresorier')), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString($modifier, $lignes);
        $this->assertStringNotContainsString('disabled=', $lignes);
    }

    /**
     * Scénario: Un compte est exporté par son titulaire ou le trésorier
     *   Étant donné le compte d'un membre, avec une écriture
     *   Quand son titulaire ou le trésorier l'exporte, en tableau ou en PDF
     *   Alors le document est fourni
     *   Mais un autre membre se le voit refuser
     */
    public function testExportIsForOwnerAndTreasurer()
    {
        $admis = array('titulaire' => $this->connecter_titulaire(),
            'tresorier' => $this->connecter_role('tresorier'));
        $pdf = 'compta/pdf/' . $this->compte;
        foreach ($admis as $qui => $cookie) {
            $r = $this->exporter('Csv', $cookie);
            $this->assertSame(200, $r['status'], $qui);
            $this->assertStringContainsString($this->prefixe, $r['body'], $qui);
            $this->assertStringStartsWith('%PDF',
                $this->exporter('Pdf', $cookie)['body'], $qui);
            $this->assertStringStartsWith('%PDF',
                $this->ouvrir($pdf, $cookie)['body'], $qui);
        }

        $autre = $this->connecter_role();
        $this->assertRefuse($this->exporter('Csv', $autre), 'tableau');
        $this->assertRefuse($this->exporter('Pdf', $autre), 'PDF par export');
        $this->assertRefuse($this->ouvrir($pdf, $autre), 'PDF');
    }

    /**
     * Scénario: Une écriture n'est modifiée que par le trésorier
     *   Étant donné une écriture enregistrée
     *   Quand le trésorier de la section l'ouvre
     *   Alors le formulaire de modification lui est présenté, et il peut l'enregistrer, la geler et la dégeler
     *   Mais un membre du bureau ne peut ni l'ouvrir, ni envoyer de modification, ni la geler
     *   Et l'écriture est inchangée
     */
    public function testOnlyTreasurerModifiesAnEntry()
    {
        $page = 'compta/edit/' . $this->ecriture;
        $tresorier = $this->connecter_role('tresorier');
        $r = $this->ouvrir($page, $tresorier);
        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString($this->prefixe . ' ecriture', $r['body']);

        $avant = $this->ecriture();
        $bureau = $this->connecter_role('bureau');
        $this->assertRefuse($this->ouvrir($page, $bureau), 'ouverture');
        $this->assertRefuse($this->changer_montant($bureau), 'envoi');
        $this->assertFalse($this->geler($bureau));
        $this->assertFalse($this->basculer(0, $bureau));
        $this->assertSame($avant, $this->ecriture());

        $this->changer_montant($tresorier);
        $this->assertSame('99.99', $this->ecriture()['montant']);
        $this->assertSame($avant['club'], $this->ecriture()['club']);
        $this->assertTrue($this->basculer(0, $tresorier));
        $this->assertSame(1, (int) $this->ecriture()['gel']);
        $this->assertTrue($this->basculer(1, $tresorier));
        $this->assertSame(0, (int) $this->ecriture()['gel']);
        $this->assertTrue($this->geler($tresorier));
        $this->assertSame(1, (int) $this->ecriture()['gel']);
    }

    /**
     * Scénario: Un trésorier n'agit pas sur les comptes d'une autre section
     *   Étant donné une écriture d'une section
     *   Quand le trésorier d'une autre section demande à la geler ou à la modifier
     *   Alors ses demandes sont refusées et l'écriture est inchangée
     */
    public function testTreasurerOfAnotherSectionCannotFreezeOrModify()
    {
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        $avant = $this->ecriture();
        $this->assertFalse($this->geler($cookie));
        $this->assertFalse($this->basculer(0, $cookie));
        $this->assertRefuse($this->changer_montant($cookie), 'envoi');
        $this->assertSame($avant, $this->ecriture());
    }

    /**
     * Scénario: Un simple lien ne gèle pas une écriture
     *   Étant donné une écriture enregistrée
     *   Quand le trésorier de la section suit un lien piégé qui demande à la geler
     *   Alors la demande est refusée et l'écriture est inchangée
     */
    public function testLinkCannotFreezeAnEntry()
    {
        $r = $this->ouvrir('compta/switch_line/' . $this->ecriture . '/0/0/0',
            $this->connecter_role('tresorier'));
        $this->assertSame(405, $r['status']);
        $this->assertSame(0, (int) $this->ecriture()['gel']);
    }

    /**
     * Scénario: Un trésorier n'exporte pas les comptes d'une autre section
     *   Étant donné le compte d'un membre dans une section
     *   Quand le trésorier d'une autre section demande son export, même en se réclamant de sa propre section
     *   Alors la demande est refusée
     */
    public function testTreasurerOfAnotherSectionCannotExport()
    {
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        $this->assertRefuse($this->exporter('Csv', $cookie), 'export');
        $this->assertRefuse($this->exporter('Csv', $cookie,
            $this->autre_section), 'export avec sa section');
        $this->assertRefuse($this->ouvrir('compta/pdf/' . $this->compte . '/'
            . $this->autre_section, $cookie), 'PDF avec sa section');
    }

    /**
     * Scénario: Le titulaire voit ses justificatifs sans pouvoir les changer
     *   Étant donné une écriture du compte d'un membre, avec un justificatif
     *   Quand ce membre ou le bureau affiche les justificatifs
     *   Alors le justificatif est montré sans moyen d'en ajouter, de le modifier ni de le supprimer
     *   Mais le trésorier dispose de ces actions
     */
    public function testOnlyTreasurerGetsAttachmentActions()
    {
        $actions = array('showCreateForm', 'saveNewAttachment',
            'edit-attachment-btn', 'delete-attachment-btn');
        $page = 'compta/get_attachments_section/' . $this->ecriture;
        $qui = array('titulaire' => $this->connecter_titulaire(),
            'bureau' => $this->connecter_role('bureau'),
            'tresorier' => $this->connecter_role('tresorier'));
        foreach ($qui as $nom => $cookie) {
            $r = $this->ouvrir($page, $cookie);
            $this->assertStringContainsString($this->prefixe . ' justificatif',
                $r['body'], $nom);
            foreach ($actions as $action) {
                $this->assertSame($nom === 'tresorier',
                    strpos($r['body'], $action) !== false, "$nom : $action");
            }
        }
    }

    private function justificatif()
    {
        return $this->db->where('description',
            $this->prefixe . ' justificatif')->get('attachments')->row_array();
    }

    private function supprimer_justificatif($cookie)
    {
        $r = GvvTestHttp::post($this->url('compta/delete_attachment'),
            array('attachment_id' => $this->justificatif()['id']), $cookie);
        return json_decode($r['body'], true);
    }

    /**
     * Scénario: Un justificatif n'est supprimé que par le trésorier de la section de son écriture
     *   Étant donné une écriture d'une section, avec un justificatif
     *   Quand le bureau ou le trésorier d'une autre section demande à supprimer le justificatif
     *   Alors la demande est refusée et le justificatif est conservé
     *   Et le motif est indiqué au trésorier de l'autre section, même si le justificatif est rangé dans sa section
     *   Mais le trésorier de la section de l'écriture peut le supprimer, même s'il n'est rangé dans aucune section
     */
    public function testOnlyTreasurerOfTheSectionDeletesAnAttachment()
    {
        $avant = $this->justificatif();
        $this->assertFalse($this->supprimer_justificatif(
            $this->connecter_role('bureau'))['success']);
        $this->assertSame($avant, $this->justificatif());

        $autre = $this->connecter_role('tresorier', $this->autre_section);
        foreach (array($this->section, $this->autre_section) as $rangement) {
            $this->db->where('id', $avant['id'])
                ->update('attachments', array('club' => $rangement));
            $reponse = $this->supprimer_justificatif($autre);
            $this->assertFalse($reponse['success']);
            $this->assertStringContainsString("trésorier d'une autre section",
                $reponse['error']);
            $this->assertNotEmpty($this->justificatif());
        }

        $this->db->where('id', $avant['id'])
            ->update('attachments', array('club' => 0));
        $this->assertTrue($this->supprimer_justificatif(
            $this->connecter_role('tresorier'))['success']);
        $this->assertEmpty($this->justificatif());
    }

    /**
     * Scénario: Un justificatif sans écriture dépend de sa propre section
     *   Étant donné un justificatif d'une section, dont l'écriture n'existe plus
     *   Quand le trésorier d'une autre section demande à le supprimer
     *   Alors la demande est refusée et le justificatif est conservé
     *   Mais le trésorier de la section peut le supprimer
     */
    public function testAttachmentWithoutEntryBelongsToItsOwnSection()
    {
        $this->db->where('id', $this->justificatif()['id'])
            ->update('attachments', array('referenced_id' => '999999999'));
        $this->assertFalse($this->supprimer_justificatif($this->connecter_role(
            'tresorier', $this->autre_section))['success']);
        $this->assertNotEmpty($this->justificatif());
        $this->assertTrue($this->supprimer_justificatif(
            $this->connecter_role('tresorier'))['success']);
        $this->assertEmpty($this->justificatif());
    }

    /** Envoie un petit fichier avec les données d'un formulaire */
    private function televerser($page, array $champs, $champ_fichier, $cookie)
    {
        $fichier = tempnam(sys_get_temp_dir(), 'gvvjust');
        file_put_contents($fichier, 'justificatif');
        try {
            return GvvTestHttp::post_multipart($this->url($page), $champs,
                array($champ_fichier => array('path' => $fichier,
                    'type' => 'text/plain',
                    'filename' => $this->prefixe . '.txt')), $cookie);
        } finally {
            unlink($fichier);
        }
    }

    private function justificatifs()
    {
        return $this->db->query('SELECT * FROM attachments WHERE'
            . " description LIKE '{$this->prefixe}%' ORDER BY id")
            ->result_array();
    }

    /** Formulaire de la page des justificatifs, pour l'écriture du test */
    private function formulaire($action, $cookie, array $autres = array())
    {
        return $this->televerser("attachments/formValidation/$action",
            array_merge(array('referenced_table' => 'ecritures',
                'referenced_id' => $this->ecriture, 'club' => $this->section,
                'description' => $this->prefixe . ' justificatif',
                'original_id' => $this->justificatif()['id'],
                'button' => 'Valider'), $autres), 'userfile', $cookie);
    }

    /**
     * Scénario: Les justificatifs d'une autre section ne sont pas modifiables
     *   Étant donné une écriture d'une section, avec un justificatif
     *   Quand le trésorier d'une autre section demande à en ajouter un, ou à modifier, faire pivoter ou supprimer celui qui existe
     *   Alors chaque demande est refusée et les justificatifs sont inchangés
     *   Et ces actions ne lui sont pas proposées à côté de l'écriture
     */
    public function testTreasurerOfAnotherSectionCannotChangeAttachments()
    {
        $motif = "trésorier d'une autre section";
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        $avant = $this->justificatifs();
        $id = $avant[0]['id'];
        $envoi = array('ecriture_id' => $this->ecriture,
            'attachment_id' => $id, 'description' => $this->prefixe . ' x');

        foreach (array(
            $this->televerser('compta/create_attachment', $envoi, 'file', $cookie),
            $this->televerser('compta/update_attachment', $envoi, 'file', $cookie),
            GvvTestHttp::post($this->url("attachments/rotate_cw/$id"),
                array(), $cookie, array('headers' => "X-Requested-With: XMLHttpRequest\r\n")),
        ) as $n => $r) {
            $reponse = json_decode($r['body'], true);
            $this->assertFalse($reponse['success'], "demande $n");
            $this->assertStringContainsString($motif, $reponse['error']);
            $this->assertSame($avant, $this->justificatifs(), "demande $n");
        }

        $this->assertRefuse(GvvTestHttp::post(
            $this->url("attachments/rotate_ccw/$id"), array(), $cookie),
            'rotation depuis la liste');
        $this->assertRefuse($this->ouvrir("attachments/edit/$id", $cookie),
            'ouverture');
        $this->assertRefuse($this->ouvrir('attachments/create?table=ecritures'
            . '&id=' . $this->ecriture, $cookie), 'nouveau');
        $this->assertRefuse($this->formulaire(1, $cookie), 'ajout');
        $this->assertRefuse($this->formulaire(2, $cookie,
            array('referenced_id' => 999999999)), 'modification');
        $this->assertRefuse(GvvTestHttp::post(
            $this->url("attachments/delete/$id"), array(), $cookie),
            'suppression');
        $this->assertSame($avant, $this->justificatifs());

        $r = $this->ouvrir('compta/get_attachments_section/'
            . $this->ecriture, $cookie);
        $this->assertStringNotContainsString('delete-attachment-btn', $r['body']);
        $this->assertStringNotContainsString('showCreateForm', $r['body']);
    }

    /**
     * Scénario: Un trésorier ne rattache pas son justificatif à une autre section
     *   Étant donné un justificatif de la section d'un trésorier
     *   Quand ce trésorier demande à le rattacher à une écriture d'une autre section
     *   Alors la demande est refusée et le justificatif est inchangé
     */
    public function testAttachmentCannotBeMovedToAnotherSection()
    {
        $this->db->where('id', $this->justificatif()['id'])
            ->update('attachments', array('referenced_id' => '999999999',
                'club' => $this->autre_section));
        $avant = $this->justificatifs();
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        $this->assertRefuse($this->formulaire(2, $cookie), 'rattachement');
        $this->assertSame($avant, $this->justificatifs());
    }

    /**
     * Scénario: Un trésorier ne s'approprie pas le justificatif d'une autre section
     *   Étant donné une écriture d'une section, avec un justificatif
     *   Quand le trésorier d'une autre section demande à rattacher ce justificatif à une écriture de sa propre section
     *   Alors la demande est refusée et le justificatif est inchangé
     */
    public function testAttachmentCannotBeTakenFromAnotherSection()
    {
        $sienne = array_merge($this->ecriture(),
            array('club' => $this->autre_section));
        unset($sienne['id']);
        $this->db->insert('ecritures', $sienne);
        $sienne = (int) $this->db->insert_id();
        $avant = $this->justificatifs();
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        $this->assertRefuse($this->formulaire(2, $cookie, array(
            'referenced_id' => $sienne)), 'rattachement');
        $this->assertSame($avant, $this->justificatifs());
    }

    /**
     * Scénario: Le trésorier de la section gère les justificatifs
     *   Étant donné une écriture d'une section, avec un justificatif
     *   Quand le trésorier de la section en ajoute, les modifie puis les supprime
     *   Alors chaque demande est appliquée
     */
    public function testTreasurerManagesAttachments()
    {
        $cookie = $this->connecter_role('tresorier');
        $id = $this->justificatif()['id'];
        try {
            $r = $this->ouvrir("attachments/edit/$id", $cookie);
            $this->assertSame(200, $r['status']);
            $r = json_decode(GvvTestHttp::post(
                $this->url("attachments/rotate_cw/$id"), array(), $cookie,
                array('headers' => "X-Requested-With: XMLHttpRequest\r\n"))
                ['body'], true);
            // Le fichier du test n'existe pas : seul l'accès compte
            $this->assertStringContainsString('invalide', $r['error']);

            $r = $this->televerser('compta/create_attachment', array(
                'ecriture_id' => $this->ecriture,
                'description' => $this->prefixe . ' ajout'), 'file', $cookie);
            $this->assertTrue(json_decode($r['body'], true)['success']);
            $this->formulaire(1, $cookie, array(
                'description' => $this->prefixe . ' formulaire',
                'original_id' => ''));
            $this->assertCount(3, $this->justificatifs());

            $this->formulaire(2, $cookie, array(
                'description' => $this->prefixe . ' change'));
            $r = GvvTestHttp::post($this->url('compta/update_attachment'),
                array('attachment_id' => $this->justificatifs()[1]['id'],
                    'description' => $this->prefixe . ' ajout change'), $cookie);
            $this->assertTrue(json_decode($r['body'], true)['success']);
            $this->assertSame(array($this->prefixe . ' change',
                $this->prefixe . ' ajout change',
                $this->prefixe . ' formulaire'),
                array_column($this->justificatifs(), 'description'));
        } finally {
            // Supprime aussi les fichiers déposés
            foreach ($this->justificatifs() as $justificatif) {
                GvvTestHttp::post($this->url('attachments/delete/'
                    . $justificatif['id']), array(), $cookie);
            }
        }
        $this->assertSame(array(), $this->justificatifs());
    }

    /**
     * Scénario: Un simple lien ne modifie pas un justificatif
     *   Étant donné une écriture avec un justificatif
     *   Quand le trésorier de la section suit un lien piégé qui demande à ajouter, modifier, faire pivoter ou supprimer un justificatif
     *   Alors la demande est refusée et les justificatifs sont inchangés
     */
    public function testLinkCannotChangeAnAttachment()
    {
        $avant = $this->justificatifs();
        $id = $avant[0]['id'];
        $cookie = $this->connecter_role('tresorier');
        foreach (array('compta/create_attachment', 'compta/update_attachment',
            'compta/delete_attachment', "attachments/rotate_cw/$id",
            "attachments/rotate_ccw/$id", "attachments/delete/$id") as $page) {
            $r = $this->ouvrir("$page?attachment_id=$id&ecriture_id="
                . $this->ecriture . '&description=' . $this->prefixe, $cookie);
            $this->assertSame(405, $r['status'], $page);
        }
        $this->assertSame($avant, $this->justificatifs());
    }

    /**
     * Scénario: Remplacer le fichier d'un justificatif supprime l'ancien
     *   Étant donné un justificatif et son fichier
     *   Quand le trésorier de la section envoie un autre fichier à la place
     *   Alors le nouveau fichier est conservé et l'ancien est supprimé
     *   Mais un envoi sans fichier ne supprime rien
     */
    public function testReplacingAFileRemovesThePreviousOne()
    {
        $cookie = $this->connecter_role('tresorier');
        $fichiers = array();
        try {
            foreach (array(0, 1) as $n) {
                $this->formulaire(2, $cookie);
                clearstatcache();
                $fichiers[$n] = gvv_file_path('uploads',
                    $this->justificatif()['file']);
                $this->assertFileExists($fichiers[$n]);
            }
            $this->assertNotSame($fichiers[0], $fichiers[1]);
            $this->assertFileNotExists($fichiers[0]);

            GvvTestHttp::post_multipart(
                $this->url('attachments/formValidation/2'), array(
                    'original_id' => $this->justificatif()['id'],
                    'button' => 'Valider'), array(), $cookie);
            clearstatcache();
            $this->assertFileExists($fichiers[1]);
        } finally {
            GvvTestHttp::post($this->url('attachments/delete/'
                . $this->justificatif()['id']), array(), $cookie);
        }
        clearstatcache();
        $this->assertFileNotExists($fichiers[1]);
    }

    /**
     * Scénario: Seul le trésorier peut modifier un compte depuis la liste
     *   Étant donné un compte d'une section
     *   Quand le trésorier de la section affiche la liste des comptes
     *   Alors il peut ouvrir ce compte pour le modifier
     *   Mais un membre du bureau le voit sans pouvoir le modifier
     */
    public function testOnlyTreasurerGetsEditLinksInAccountList()
    {
        $lien = 'comptes/edit/' . $this->compte;
        foreach (array('tresorier' => true, 'bureau' => false) as $role => $permis) {
            $r = $this->ouvrir('comptes/page/411', $this->connecter_role($role));
            $this->assertSame(200, $r['status'], $role);
            $this->assertStringContainsString($this->prefixe, $r['body'], $role);
            $this->assertSame($permis, strpos($r['body'], $lien) !== false, $role);
        }
    }
}
