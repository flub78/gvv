<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Droits sur la fiche d'un membre : requêtes HTTP réelles, avec un compte par
 * rôle. Le test crée ses comptes et sa fiche, et les supprime.
 *
 * @feature Membres
 */
class MembreAdminAuthorizationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $mlogin;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->mlogin = $this->prefixe . 'm';
        $this->db->insert('membres', array('mlogin' => $this->mlogin,
            'mnom' => 'Avant', 'mprenom' => 'Prenomavant',
            'mdaten' => '1970-05-15', 'ville' => 'Villeavant'));
    }

    protected function tearDown(): void
    {
        $this->db->where('mlogin', $this->mlogin)->delete('membres');
        $this->supprimer_comptes();
    }

    private function fiche()
    {
        return $this->db->where('mlogin', $this->mlogin)
            ->get('membres')->row_array() ?: null;
    }

    /** Envoie la fiche avec un nom, une naissance et une ville modifiés */
    private function modifier($cookie)
    {
        return GvvTestHttp::post($this->url('membre/formValidation/2'),
            array_merge($this->fiche(), array('mnom' => 'Apres',
                'mprenom' => 'Prenomapres', 'mdaten' => '20/06/1980',
                'ville' => 'Villeapres', 'button' => 'Valider')), $cookie);
    }

    /**
     * Scénario: Seul l'administrateur du club supprime un membre
     *   Étant donné un membre que rien n'empêche de supprimer
     *   Quand un membre du conseil, du bureau ou le trésorier demande sa suppression
     *   Alors la demande est refusée et la fiche est conservée
     *   Mais quand l'administrateur du club la demande, la fiche est supprimée
     */
    public function testOnlyClubAdminDeletesAMember()
    {
        $page = 'membre/delete/' . $this->mlogin;
        foreach (array('ca', 'bureau', 'tresorier') as $role) {
            $this->assertRefuse(GvvTestHttp::post($this->url($page), array(),
                $this->connecter_role($role)), $role);
            $this->assertNotNull($this->fiche(), $role);
        }

        GvvTestHttp::post($this->url($page), array(),
            $this->connecter_role('club-admin'));
        $this->assertNull($this->fiche());
    }

    /**
     * Scénario: Le bouton de suppression de la fiche suit la même règle
     *   Étant donné un membre que rien n'empêche de supprimer
     *   Quand un membre du conseil, du bureau ou le trésorier envoie la fiche en demandant la suppression
     *   Alors la demande est refusée et la fiche est conservée
     *   Mais quand l'administrateur du club fait de même, la fiche est supprimée
     */
    public function testDeleteButtonOfTheFormFollowsTheSameRule()
    {
        $supprimer = function ($role) {
            return GvvTestHttp::post($this->url('membre/formValidation/2'),
                array('mlogin' => $this->mlogin, 'button' => 'Supprimer'),
                $this->connecter_role($role));
        };
        foreach (array('ca', 'bureau', 'tresorier') as $role) {
            $this->assertRefuse($supprimer($role), $role);
            $this->assertNotNull($this->fiche(), $role);
        }

        $supprimer('club-admin');
        $this->assertNull($this->fiche());
    }

    /**
     * Scénario: Un simple membre ne crée ni ne modifie de fiche
     *   Étant donné un membre sans responsabilité dans le club
     *   Quand il demande à créer une fiche, ou envoie des modifications de celle d'un autre
     *   Alors ses demandes sont refusées
     *   Et la fiche est inchangée
     */
    public function testPlainMemberCannotCreateOrModify()
    {
        $cookie = $this->connecter_role();
        $avant = $this->fiche();

        $this->assertRefuse($this->ouvrir('membre/create', $cookie), 'création');
        $this->assertRefuse($this->modifier($cookie), 'modification');
        $this->assertSame($avant, $this->fiche());
    }

    /**
     * Scénario: Les responsables du club peuvent créer une fiche
     *   Étant donné un membre du conseil, du bureau ou le trésorier
     *   Quand il demande à créer une fiche
     *   Alors le formulaire lui est présenté, avec le nom à saisir
     */
    public function testOfficersCanOpenTheCreationForm()
    {
        foreach (array('ca', 'bureau', 'tresorier') as $role) {
            $r = $this->ouvrir('membre/create', $this->connecter_role($role));
            $this->assertSame(200, $r['status'], $role);
            $this->assertSame('text', $this->type_champ($r['body'], 'mnom'), $role);
        }
    }

    /**
     * Scénario: Chaque responsable ne modifie que ce que son rôle permet
     *   Étant donné la fiche d'un membre
     *   Quand le bureau envoie un nom, une date de naissance et une ville modifiés
     *   Alors seule la ville est enregistrée
     *   Quand le conseil envoie les mêmes modifications
     *   Alors la date de naissance est aussi enregistrée, mais pas le nom
     *   Quand l'administrateur du club les envoie
     *   Alors le nom et le prénom sont aussi enregistrés
     */
    public function testEachRoleOnlyChangesAllowedFields()
    {
        $attendu = array('mnom' => 'Avant', 'mprenom' => 'Prenomavant',
            'ville' => 'Villeapres', 'mdaten' => '1970-05-15');
        $par_role = array(
            'bureau' => array(),
            'ca' => array('mdaten' => '1980-06-20'),
            'club-admin' => array('mnom' => 'Apres', 'mprenom' => 'Prenomapres'),
        );
        foreach ($par_role as $role => $permis) {
            $this->db->where('mlogin', $this->mlogin)
                ->update('membres', array('ville' => 'Villeavant'));
            $attendu = array_merge($attendu, $permis);
            $this->modifier($this->connecter_role($role));
            $fiche = $this->fiche();
            foreach ($attendu as $champ => $valeur) {
                $this->assertSame($valeur, $fiche[$champ], "$role : $champ");
            }
        }
    }

    /**
     * Scénario: Le nom n'est modifiable à l'écran que par l'administrateur du club
     *   Étant donné la fiche d'un membre
     *   Quand un membre du conseil l'ouvre
     *   Alors le nom et le prénom sont affichés sans pouvoir être modifiés
     *   Mais l'administrateur du club peut les modifier
     */
    public function testNameIsEditableOnlyByClubAdmin()
    {
        foreach (array('ca' => 'hidden', 'club-admin' => 'text') as $role => $type) {
            $r = $this->ouvrir('membre/edit/' . $this->mlogin,
                $this->connecter_role($role));
            $this->assertSame(200, $r['status'], $role);
            $this->assertStringContainsString('Prenomavant', $r['body'], $role);
            foreach (array('mnom', 'mprenom') as $champ) {
                $this->assertSame($type, $this->type_champ($r['body'], $champ),
                    "$role : $champ");
            }
        }
    }

    /**
     * Scénario: Seuls les responsables exportent la liste des membres
     *   Étant donné la liste des membres, avec leurs coordonnées
     *   Quand un simple membre demande un de ses exports par son adresse
     *   Alors l'export lui est refusé
     *   Mais un membre du conseil et l'administrateur du club l'obtiennent
     */
    public function testExportReserveAuxResponsables()
    {
        $membre = $this->connecter_role();
        foreach (array('csv', 'xlsx', 'pdf', 'csv/licences') as $format) {
            $this->assertRefuse($this->ouvrir("membre/export/$format",
                $membre), $format);
        }
        foreach (array('ca', 'club-admin') as $role) {
            $r = $this->ouvrir('membre/export/csv',
                $this->connecter_role($role));
            $this->assertSame(200, $r['status'], $role);
            $this->assertStringContainsString('Prenomavant', $r['body'], $role);
        }
    }

    /** Type du champ de saisie de ce nom dans une page, NULL s'il est absent */
    private function type_champ($html, $nom)
    {
        $page = new DOMDocument();
        @$page->loadHTML($html);
        $champ = (new DOMXPath($page))->query("//input[@name='$nom']")->item(0);
        return $champ ? $champ->getAttribute('type') : null;
    }
}
