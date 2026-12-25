<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Droits sur les rapprochements bancaires : requêtes HTTP réelles, avec un
 * compte utilisateur par rôle. Le test crée ses données et les supprime. Il
 * n'importe pas de relevé : un import efface le précédent sur le serveur.
 *
 * @feature Comptabilité
 */
class RapprochementsAuthorizationTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $autre_section;

    /** Écriture rapprochée d'une opération, et écriture non rapprochée */
    private $rapprochee;
    private $libre;
    private $rapprochement;
    private $compte;
    private $operation;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $sections = $this->db->query(
            'SELECT id FROM sections WHERE id > 0 ORDER BY id LIMIT 2')
            ->result_array();
        $this->assertCount(2, $sections, 'il faut deux sections');
        $this->section = (int) $sections[0]['id'];
        $this->autre_section = (int) $sections[1]['id'];

        $comptes = array($this->creer_compte(), $this->creer_compte());
        $this->compte = $comptes[0];
        $this->rapprochee = $this->creer_ecriture($comptes);
        $this->libre = $this->creer_ecriture($comptes);
        $this->operation = $this->prefixe . ' operation';
        $this->db->insert('associations_ecriture', array(
            'string_releve' => $this->operation,
            'id_ecriture_gvv' => $this->rapprochee));
        $this->rapprochement = (int) $this->db->insert_id();
    }

    protected function tearDown(): void
    {
        $this->db->query('DELETE FROM associations_ecriture'
            . " WHERE string_releve LIKE '{$this->prefixe}%'");
        $this->db->query('DELETE FROM associations_releve'
            . " WHERE string_releve LIKE '{$this->prefixe}%'");
        $this->db->where('description', $this->prefixe . ' ecriture')
            ->delete('ecritures');
        $this->db->where('nom', $this->prefixe)->delete('comptes');
        $this->supprimer_comptes();
    }

    private function creer_compte()
    {
        $this->db->insert('comptes', array('nom' => $this->prefixe,
            'codec' => '512', 'saisie_par' => 'phpunit',
            'club' => $this->section));
        return (int) $this->db->insert_id();
    }

    private function creer_ecriture($comptes)
    {
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'), 'compte1' => $comptes[0],
            'compte2' => $comptes[1], 'montant' => 12.34,
            'description' => $this->prefixe . ' ecriture', 'gel' => 0,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        return (int) $this->db->insert_id();
    }

    /** Écritures et rapprochements du test, tels qu'enregistrés */
    private function etat()
    {
        return array(
            $this->db->where('description', $this->prefixe . ' ecriture')
                ->order_by('id')->get('ecritures')->result_array(),
            $this->db->query('SELECT * FROM associations_ecriture'
                . " WHERE string_releve LIKE '{$this->prefixe}%'"
                . ' ORDER BY id')->result_array());
    }

    private function rapprochements($ecriture)
    {
        return $this->db->where('id_ecriture_gvv', $ecriture)
            ->count_all_results('associations_ecriture');
    }

    private function gel($ecriture)
    {
        return (int) $this->db->where('id', $ecriture)
            ->get('ecritures')->row()->gel;
    }

    private function poster($action, array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url("rapprochements/$action"),
            $champs, $cookie);
    }

    /** Demande envoyée par un bouton de la page, sans la recharger */
    private function appeler($action, array $champs, $cookie)
    {
        return GvvTestHttp::post($this->url("rapprochements/$action"),
            $champs, $cookie,
            array('headers' => "X-Requested-With: XMLHttpRequest\r\n"));
    }

    private function reussi($reponse)
    {
        return json_decode($reponse['body'], true)['success'] ?? null;
    }

    /** Demandes faites sans recharger la page : action => données */
    private function demandes_boutons()
    {
        $nouvelle = $this->prefixe . ' nouvelle';
        return array(
            'rapprocher_unique' => array('string_releve' => $nouvelle,
                'ecriture_id' => $this->libre),
            'rapprocher_multiple' => array('string_releve' => $nouvelle,
                'ecriture_ids' => json_encode(array($this->libre))),
            'supprimer_rapprochement_unique' => array(
                'string_releve' => $this->operation),
            'supprimer_rapprochement_ecriture' => array(
                'ecriture_id' => $this->rapprochee),
            'set_gel_ecriture' => array(
                'ecriture_id' => $this->rapprochee, 'gel' => 1));
    }

    /** Envois de formulaires : nom => (action, données) */
    private function envois()
    {
        $case = array('cbdel_' . $this->rapprochee => 1);
        $rapprocher = array('cb_1' => 1,
            'string_releve_1' => $this->prefixe . ' nouvelle');
        $retirer = array('cbdel_1' => 1,
            'string_releve_1' => $this->operation);
        return array(
            'rapprocher' => array('rapprochez',
                $rapprocher + array('op_1' => $this->libre)),
            'rapprocher plusieurs' => array('rapprochez',
                $rapprocher + array('cbmulti_1_' . $this->libre => 1)),
            'retirer' => array('rapprochez', $retirer
                + array('button' => 'Supprimer les rapprochements')),
            'retirer directement' => array('delete_rapprochement', $retirer),
            'retirer de la liste' => array('delete_selected_rapprochements',
                array('rapprochement_ids' => array($this->rapprochement))),
            'retirer par écriture' => array('delete_all', $case),
            'supprimer l\'écriture' => array('delete_all', $case
                + array('button' => 'Supprimez les écritures sélectionnées')));
    }

    /**
     * Scénario: Les rapprochements bancaires sont réservés au trésorier
     *   Étant donné un responsable de chaque rôle et un simple membre
     *   Quand chacun ouvre la page des rapprochements
     *   Alors elle est présentée au trésorier
     *   Mais elle est refusée aux autres
     *   Et l'export des écritures n'est ouvert qu'au trésorier et au conseil
     */
    public function testPageIsForTreasurerOnly()
    {
        $page = 'rapprochements/select_releve';
        $export = 'rapprochements/export_ecritures/csv';
        $cookie = $this->connecter_role('tresorier');
        $this->assertSame(200, $this->ouvrir($page, $cookie)['status']);
        // Sans relevé importé, l'export ne peut aboutir : seul l'accès compte
        $this->assertStringNotContainsString('auth/deny',
            (string) $this->ouvrir($export, $cookie)['location']);

        foreach (array(null, 'planchiste', 'bureau', 'ca') as $role) {
            $cookie = $this->connecter_role($role);
            $this->assertRefuse($this->ouvrir($page, $cookie), "page $role");
            $r = $this->ouvrir($export, $cookie);
            if ($role === 'ca') {
                $this->assertStringNotContainsString('auth/deny',
                    (string) $r['location']);
            } else {
                $this->assertRefuse($r, "export $role");
            }
        }
    }

    /**
     * Scénario: Un membre ne peut agir ni sur les rapprochements ni sur les écritures
     *   Étant donné une écriture rapprochée d'une opération bancaire
     *   Quand un simple membre ou un membre du conseil envoie une demande de rapprochement, de suppression ou de gel
     *   Alors elle est refusée
     *   Et les écritures et les rapprochements sont inchangés
     */
    public function testOthersCannotChangeAnything()
    {
        $avant = $this->etat();
        foreach (array(null, 'ca') as $role) {
            $cookie = $this->connecter_role($role);
            foreach ($this->demandes_boutons() as $action => $champs) {
                $this->assertRefuse(
                    $this->appeler($action, $champs, $cookie), $action);
            }
            foreach ($this->envois() as $nom => $envoi) {
                $this->assertRefuse(
                    $this->poster($envoi[0], $envoi[1], $cookie), $nom);
            }
            $this->assertSame($avant, $this->etat());
        }
    }

    /**
     * Scénario: Un trésorier n'agit pas sur les écritures d'une autre section
     *   Étant donné une écriture d'une section, rapprochée d'une opération bancaire
     *   Quand le trésorier d'une autre section demande à la rapprocher, à la geler, à la supprimer ou à retirer son rapprochement
     *   Alors le motif du refus lui est indiqué
     *   Et les écritures et les rapprochements sont inchangés
     */
    public function testTreasurerOfAnotherSectionCannotChangeAnything()
    {
        $motif = "trésorier d'une autre section";
        $avant = $this->etat();
        $cookie = $this->connecter_role('tresorier', $this->autre_section);
        foreach ($this->demandes_boutons() as $action => $champs) {
            $reponse = json_decode(
                $this->appeler($action, $champs, $cookie)['body'], true);
            $this->assertFalse($reponse['success'], $action);
            $this->assertStringContainsString($motif, $reponse['message']);
            $this->assertSame($avant, $this->etat(), $action);
        }
        foreach ($this->envois() as $nom => $envoi) {
            $r = $this->poster($envoi[0], $envoi[1], $cookie);
            $this->assertSame(302, $r['status'], $nom);
            $this->assertSame($avant, $this->etat(), $nom);
            $this->assertStringContainsString($motif, $this->ouvrir(
                'rapprochements/select_releve', $cookie)['body'], $nom);
        }
    }

    /**
     * Scénario: Le trésorier de la section gère ses rapprochements depuis les boutons
     *   Étant donné une écriture rapprochée et une écriture qui ne l'est pas
     *   Quand le trésorier de la section rapproche la seconde, gèle la première puis la dégèle
     *   Alors chaque demande est appliquée
     *   Et il peut retirer les rapprochements
     */
    public function testTreasurerUsesButtons()
    {
        $cookie = $this->connecter_role('tresorier');
        $demandes = $this->demandes_boutons();
        $faire = function ($action, $autres = array())
                use ($demandes, $cookie) {
            $this->assertTrue($this->reussi($this->appeler($action,
                array_merge($demandes[$action], $autres), $cookie)), $action);
        };

        $faire('rapprocher_unique');
        $this->assertSame(1, $this->rapprochements($this->libre));
        $faire('supprimer_rapprochement_ecriture',
            array('ecriture_id' => $this->libre));
        $this->assertSame(0, $this->rapprochements($this->libre));
        $faire('rapprocher_multiple');
        $this->assertSame(1, $this->rapprochements($this->libre));

        $faire('set_gel_ecriture');
        $this->assertSame(1, $this->gel($this->rapprochee));
        $faire('set_gel_ecriture', array('gel' => 0));
        $this->assertSame(0, $this->gel($this->rapprochee));

        $faire('supprimer_rapprochement_unique');
        $this->assertSame(0, $this->rapprochements($this->rapprochee));
    }

    /**
     * Scénario: Le trésorier de la section gère ses rapprochements par sélection
     *   Étant donné une écriture rapprochée et une écriture qui ne l'est pas
     *   Quand le trésorier de la section sélectionne des opérations ou des écritures et valide
     *   Alors il peut les rapprocher et retirer leurs rapprochements
     *   Et il peut supprimer une écriture
     */
    public function testTreasurerUsesSelections()
    {
        $cookie = $this->connecter_role('tresorier');
        $envois = $this->envois();
        $envoyer = function ($nom) use ($envois, $cookie) {
            $this->poster($envois[$nom][0], $envois[$nom][1], $cookie);
        };

        foreach (array('rapprocher', 'rapprocher plusieurs') as $nom) {
            $envoyer($nom);
            $this->assertSame(1, $this->rapprochements($this->libre), $nom);
            $this->db->where('id_ecriture_gvv', $this->libre)
                ->delete('associations_ecriture');
        }
        foreach (array('retirer', 'retirer directement',
                'retirer de la liste', 'retirer par écriture') as $nom) {
            $this->assertSame(1, $this->rapprochements($this->rapprochee));
            $envoyer($nom);
            $this->assertSame(0, $this->rapprochements($this->rapprochee), $nom);
            $this->db->insert('associations_ecriture', array(
                'id' => $this->rapprochement,
                'string_releve' => $this->operation,
                'id_ecriture_gvv' => $this->rapprochee));
        }
        $envoyer('supprimer l\'écriture');
        $this->assertSame(0, $this->db->where('id', $this->rapprochee)
            ->count_all_results('ecritures'));
        $this->assertSame(0, $this->rapprochements($this->rapprochee));
    }

    /**
     * Scénario: Un simple lien ne modifie rien
     *   Étant donné une écriture rapprochée d'une opération bancaire
     *   Quand le trésorier de la section suit un lien piégé vers une action de rapprochement, de suppression ou de gel
     *   Alors la demande est refusée et rien n'est modifié
     */
    public function testLinksCannotChangeAnything()
    {
        $avant = $this->etat();
        $cookie = $this->connecter_role('tresorier');
        $actions = array_merge(array_keys($this->demandes_boutons()),
            array_column($this->envois(), 0));
        foreach (array_unique($actions) as $action) {
            $r = $this->ouvrir("rapprochements/$action", $cookie);
            $this->assertSame(405, $r['status'], $action);
        }
        $this->assertSame($avant, $this->etat());
    }

    /** Associe un relevé au compte ; renvoie la réponse et le nombre obtenu */
    private function associer($cookie, $compte = null)
    {
        $releve = $this->prefixe . ' IBAN';
        $r = GvvTestHttp::post($this->url('associations_releve/associate'),
            array('string_releve' => $releve,
                'cptGVV' => $compte ?: $this->compte), $cookie);
        return array(json_decode($r['body'], true), $this->associations());
    }

    private function associations()
    {
        return $this->db->where('string_releve', $this->prefixe . ' IBAN')
            ->count_all_results('associations_releve');
    }

    /**
     * Scénario: Seul le trésorier de la section associe un relevé à un compte
     *   Étant donné un compte bancaire d'une section
     *   Quand le trésorier de la section lui associe un relevé
     *   Alors l'association est enregistrée
     *   Mais un membre, le conseil et le trésorier d'une autre section reçoivent un refus motivé
     *   Et un compte inexistant ou un simple lien est refusé
     */
    public function testOnlyTreasurerLinksAStatementToAnAccount()
    {
        $refuses = array($this->connecter_role(), $this->connecter_role('ca'),
            $this->connecter_role('tresorier', $this->autre_section));
        foreach ($refuses as $n => $cookie) {
            list($reponse, $nombre) = $this->associer($cookie);
            $this->assertFalse($reponse['success'], "compte $n");
            $this->assertStringContainsString('Seul le trésorier',
                $reponse['message']);
            $this->assertSame(0, $nombre, "compte $n");
        }

        $cookie = $this->connecter_role('tresorier');
        $reponse = $this->associer($cookie, 999999999)[0];
        $this->assertFalse($reponse['success']);
        $this->assertStringContainsString('compte existant',
            $reponse['message']);
        $r = $this->ouvrir('associations_releve/associate?string_releve='
            . $this->prefixe . '%20IBAN&cptGVV=' . $this->compte, $cookie);
        $this->assertSame(405, $r['status']);
        $this->assertSame(0, $this->associations());

        list($reponse, $nombre) = $this->associer($cookie);
        $this->assertTrue($reponse['success']);
        $this->assertSame(1, $nombre);
    }
}
