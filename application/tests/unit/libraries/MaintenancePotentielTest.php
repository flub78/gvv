<?php
/**
 * Tests unitaires — Maintenance_potentiel::calculer_etat()
 *
 * Couvre la logique pure de calcul d'etat (aucun acces base de donnees
 * necessaire au-dela du seuil de configuration, qui retombe sur sa
 * valeur par defaut de 30 jours sous ce bootstrap minimal).
 *
 * Les methodes touchant reellement la base (appliquer_operation,
 * etat_pire_cas, mise_a_jour_manuelle) sont testees avec des donnees
 * reelles dans application/tests/mysql/MaintenancePotentielTest.php.
 *
 * @see doc/plans/maintenance_aeronefs_plan.md (Etape 3.1, 9.1)
 *
 * @feature Maintenance des aéronefs
 */

use PHPUnit\Framework\TestCase;

class MaintenancePotentielTest extends TestCase
{
    private $potentiel;

    protected function setUp(): void
    {
        parent::setUp();

        $CI = &get_instance();
        $CI->load->library('Maintenance_potentiel');
        $this->potentiel = $CI->maintenance_potentiel;
    }

    /**
     * Scénario: Une échéance de maintenance est annoncée trente jours à l'avance
     *   Étant donné un club qui n'a pas réglé le délai d'annonce
     *   Quand on cherche ce délai
     *   Alors il est de trente jours
     */
    public function testSeuilEcheanceProcheParDefautEst30Jours()
    {
        $this->assertSame(30, $this->potentiel->seuil_echeance_proche_jours());
    }

    /**
     * Scénario: Un aéronef sans échéance ni potentiel suivi est à jour
     *   Étant donné un aéronef dont ni l'échéance ni les heures restantes ne sont suivies
     *   Quand on détermine son état de maintenance
     *   Alors il est à jour
     */
    public function testEtatAJourQuandAucuneDonneeSuivie()
    {
        $dossier = array('echeance_courante' => null, 'heures_restantes_courant' => null);
        $this->assertSame('a_jour', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Une échéance passée d'un jour est dépassée
     *   Étant donné un aéronef dont l'échéance de maintenance était hier
     *   Quand on détermine son état de maintenance
     *   Alors l'échéance est dépassée
     */
    public function testEcheanceDepasseeDeUnJourEstDepasse()
    {
        $dossier = array('echeance_courante' => date('Y-m-d', strtotime('-1 day')));
        $this->assertSame('depasse', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Une échéance du jour n'est pas encore dépassée
     *   Étant donné un aéronef dont l'échéance de maintenance est aujourd'hui
     *   Quand on détermine son état de maintenance
     *   Alors l'échéance est proche
     */
    public function testEcheanceAujourdhuiEstEcheanceProche()
    {
        $dossier = array('echeance_courante' => date('Y-m-d'));
        $this->assertSame('echeance_proche', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Une échéance dans trente jours est proche
     *   Étant donné un aéronef dont l'échéance de maintenance est dans trente jours
     *   Quand on détermine son état de maintenance
     *   Alors l'échéance est proche
     */
    public function testEcheanceExactementAuSeuilEstEcheanceProche()
    {
        $dossier = array('echeance_courante' => date('Y-m-d', strtotime('+30 days')));
        $this->assertSame('echeance_proche', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Une échéance dans trente et un jours n'est pas encore annoncée
     *   Étant donné un aéronef dont l'échéance de maintenance est dans trente et un jours
     *   Quand on détermine son état de maintenance
     *   Alors il est à jour
     */
    public function testEcheanceJusteAuDessusDuSeuilEstAJour()
    {
        $dossier = array('echeance_courante' => date('Y-m-d', strtotime('+31 days')));
        $this->assertSame('a_jour', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Une échéance lointaine laisse l'aéronef à jour
     *   Étant donné un aéronef dont l'échéance de maintenance est dans plusieurs mois
     *   Quand on détermine son état de maintenance
     *   Alors il est à jour
     */
    public function testEcheanceLointaineEstAJour()
    {
        $dossier = array('echeance_courante' => date('Y-m-d', strtotime('+200 days')));
        $this->assertSame('a_jour', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Un aéronef qui a dépassé ses heures de potentiel est en dépassement
     *   Étant donné un aéronef qui a volé une demi-heure de plus que son potentiel
     *   Quand on détermine son état de maintenance
     *   Alors il est en dépassement
     */
    public function testPotentielHoraireNegatifEstDepasse()
    {
        $dossier = array('heures_restantes_courant' => -0.5);
        $this->assertSame('depasse', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Un aéronef qui a juste épuisé son potentiel n'est pas en dépassement
     *   Étant donné un aéronef à qui il ne reste aucune heure de potentiel
     *   Quand on détermine son état de maintenance
     *   Alors il est à jour
     */
    public function testPotentielHoraireNulEstAJour()
    {
        $dossier = array('heures_restantes_courant' => 0);
        $this->assertSame('a_jour', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: Un aéronef qui a encore du potentiel est à jour
     *   Étant donné un aéronef à qui il reste plusieurs dizaines d'heures de potentiel
     *   Quand on détermine son état de maintenance
     *   Alors il est à jour
     */
    public function testPotentielHorairePositifEstAJour()
    {
        $dossier = array('heures_restantes_courant' => 42.5);
        $this->assertSame('a_jour', $this->potentiel->calculer_etat($dossier));
    }

    /**
     * Scénario: L'état le plus défavorable l'emporte
     *   Étant donné un aéronef suivi à la fois par une date et par des heures de vol
     *   Quand l'une des deux limites est dépassée ou proche
     *   Alors c'est elle qui détermine l'état de maintenance
     */
    public function testEtatGlobalRetientLePireDesDeuxDimensions()
    {
        // Echeance a jour mais potentiel horaire depasse -> le pire l'emporte
        $dossier = array(
            'echeance_courante' => date('Y-m-d', strtotime('+200 days')),
            'heures_restantes_courant' => -1,
        );
        $this->assertSame('depasse', $this->potentiel->calculer_etat($dossier));

        // Echeance proche mais potentiel horaire correct -> echeance_proche l'emporte
        $dossier2 = array(
            'echeance_courante' => date('Y-m-d', strtotime('+5 days')),
            'heures_restantes_courant' => 10,
        );
        $this->assertSame('echeance_proche', $this->potentiel->calculer_etat($dossier2));
    }
}

/* End of file MaintenancePotentielTest.php */
/* Location: ./application/tests/unit/libraries/MaintenancePotentielTest.php */
