<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Accès aux listes de l'application selon le rôle : requêtes HTTP réelles.
 * La liste des contrôleurs est lue dans les sources, pour qu'une nouvelle page
 * soit vérifiée d'office.
 *
 * @feature Authentification et autorisations
 */
class PagesDeGestionAccesTest extends TestCase
{
    use ComptesDeTest;

    /** Listes qu'un simple membre peut consulter, par choix */
    private static $OUVERTES = array('acceptance', 'alarmes',
        'archived_documents', 'avion', 'event', 'membre', 'meteo', 'motd',
        'planeur', 'produits', 'sections', 'tarifs', 'tickets',
        'vols_avion', 'vols_decouverte', 'vols_planeur');

    private static $GESTION = array('associations_ecriture',
        'associations_of', 'associations_releve', 'categorie',
        'events_types', 'historique', 'pompes', 'reports', 'types_ticket');

    /** Contrôleurs qui présentent une liste */
    private function listes()
    {
        $noms = array();
        foreach (glob(APPPATH . 'controllers/*.php') as $fichier) {
            $source = file_get_contents($fichier);
            if (preg_match('/extends Gvv_Controller\b/', $source)
                    || preg_match('/function page\s*\(/', $source)) {
                $noms[] = basename($fichier, '.php');
            }
        }
        return $noms;
    }

    /**
     * Scénario: Un simple membre n'ouvre que les listes prévues pour les membres
     *   Étant donné un membre connecté sans responsabilité au club
     *   Quand il ouvre chacune des listes de l'application
     *   Alors seules celles qui sont destinées aux membres lui sont présentées
     */
    public function testMemberOpensOnlyMemberLists()
    {
        $cookie = $this->connecter_role();
        $ouvertes = array();
        foreach ($this->listes() as $nom) {
            if ($this->ouvrir("$nom/page", $cookie)['status'] === 200) {
                $ouvertes[] = $nom;
            }
        }
        $this->assertContains('membre', $ouvertes);
        $this->assertSame(array(),
            array_values(array_diff($ouvertes, self::$OUVERTES)),
            'listes ouvertes à tout membre sans avoir été prévues');
    }

    /**
     * Scénario: Les responsables gardent l'accès aux listes de gestion
     *   Étant donné un trésorier et un membre du conseil
     *   Quand chacun ouvre les listes de gestion
     *   Alors elles leur sont présentées
     */
    public function testOfficersOpenManagementLists()
    {
        foreach (array('tresorier', 'ca') as $role) {
            $cookie = $this->connecter_role($role);
            foreach (self::$GESTION as $nom) {
                $this->assertSame(200,
                    $this->ouvrir("$nom/page", $cookie)['status'],
                    "$nom $role");
            }
        }
    }

    /**
     * Scénario: Les briefings des passagers ne sont pas consultables par tout membre
     *   Étant donné un simple membre et un gestionnaire des vols de découverte
     *   Quand chacun ouvre la page des briefings
     *   Alors elle est présentée au gestionnaire
     *   Mais elle est refusée au simple membre
     *   Et sa recherche de passagers ne renvoie rien
     */
    public function testBriefingsAreForDiscoveryFlightStaff()
    {
        $cookie = $this->connecter_role();
        $this->assertRefuse($this->ouvrir('briefing_passager', $cookie),
            'liste');
        $this->assertRefuse($this->ouvrir('briefing_passager/view/1', $cookie),
            'document');
        $this->assertSame('[]', trim($this->ouvrir(
            'briefing_passager/search_vld?q=20', $cookie)['body']));

        $cookie = $this->connecter_role('gestion_vd');
        $this->assertSame(200,
            $this->ouvrir('briefing_passager', $cookie)['status']);
    }
}
