<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Solde exigé pour réserver un aéronef : réservations demandées à GVV par
 * HTTP, comme depuis le planning. Le test crée son pilote, ses aéronefs, leurs
 * tarifs et son compte, et les supprime.
 *
 * Aéronef principal : 60 € l'heure, 90 € dans un an, 12 € de plus en double
 * commande, 30 € pour son propriétaire. Second aéronef : 30 € l'heure.
 *
 * @feature Réservations
 */
class ReservationsBalanceCheckTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $jour;
    private $avion;
    private $avion_eco;
    private $pilote;
    private $cookie;
    private $compte;
    private $produits = array();

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $config = get_instance()->config;
        $config->load('program');
        if (!$config->item('reservation_balance_check')) {
            $this->supprimer_comptes();
            $this->markTestSkipped('Le club ne contrôle pas le solde');
        }
        $this->section = (int) $this->db->query(
            'SELECT MIN(id) AS id FROM sections WHERE id > 0')->row()->id;
        $this->jour = date('Y-m-d', strtotime('+30 days'));

        $this->tarif('h', 60);
        $this->prix('h', 90, date('Y-m-d', strtotime('+1 year')));
        $this->tarif('dc', 12);
        $this->tarif('prop', 30);
        $this->tarif('eco', 30);
        $this->avion = 'Z' . substr($this->prefixe, -8);
        $this->avion_eco = 'Y' . substr($this->prefixe, -8);
        $this->creer_avion($this->avion, 'h');
        $this->creer_avion($this->avion_eco, 'eco');

        $this->pilote = $this->prefixe . 'u' . count($this->ids);
        $this->cookie = $this->connecter_pilote('auto_planchiste');
    }

    protected function tearDown(): void
    {
        $avions = array($this->avion, $this->avion_eco);
        foreach ($this->db->where_in('aircraft_id', $avions)
            ->get('reservations')->result_array() as $r) {
            $this->oublier($r['id']);
        }
        $this->db->where_in('macimmat', $avions)->delete('machinesa');
        foreach ($this->produits as $id) {
            $this->db->where('produit_id', $id)->delete('tarifs');
            $this->db->where('id', $id)->delete('produits');
        }
        $this->db->where('description', $this->prefixe)->delete('ecritures');
        $this->db->where('nom', $this->prefixe)->delete('comptes');
        $this->db->where('comment', $this->prefixe)->delete('licences');
        $this->db->query('DELETE FROM acceptance_records WHERE'
            . " user_login LIKE '{$this->prefixe}%'");
        $this->db->where('mnom', $this->prefixe)->delete('membres');
        $this->supprimer_comptes();
    }

    private function tarif($nom, $prix)
    {
        $this->db->insert('produits', array(
            'reference' => $this->prefixe . $nom, 'club' => $this->section,
            'description' => $this->prefixe, 'compte' => 0,
            'nb_personnes_max' => 1, 'is_cotisation' => 0, 'public' => 0));
        $this->produits[$nom] = (int) $this->db->insert_id();
        $this->prix($nom, $prix, '2020-01-01');
    }

    private function prix($nom, $prix, $date)
    {
        $this->db->insert('tarifs', array('date' => $date, 'prix' => $prix,
            'produit_id' => $this->produits[$nom], 'nb_tickets' => 0));
    }

    private function creer_avion($immat, $tarif)
    {
        $this->db->insert('machinesa', array('macimmat' => $immat,
            'macconstruc' => 'Test', 'macmodele' => 'Test', 'macnbhdv' => 0,
            'maprix' => $this->prefixe . $tarif,
            'maprixdc' => $this->prefixe . 'dc',
            'maprixproprio' => $this->prefixe . 'prop',
            'maprive' => 0, 'club' => $this->section, 'actif' => 1));
    }

    private function modifier_avion($immat, array $champs)
    {
        $this->db->where('macimmat', $immat)->update('machinesa', $champs);
    }

    /**
     * Pilote à jour de cotisation, dispensé de vol récent, qui a accepté les
     * documents obligatoires du club ; son compte est à zéro.
     */
    private function connecter_pilote($role)
    {
        $login = $this->prefixe . 'u' . count($this->ids);
        $cookie = $this->connecter_role($role);
        $this->db->insert('membres', array('mlogin' => $login,
            'mnom' => $this->prefixe, 'mprenom' => 'Pilote',
            'exemption_vol_recent' => 1));
        foreach (array(0, 1, 2) as $n) {
            $this->db->insert('licences', array('pilote' => $login,
                'type' => 0, 'year' => date('Y') + $n,
                'date' => date('Y-m-d'), 'comment' => $this->prefixe));
        }
        $this->db->query('INSERT INTO acceptance_records'
            . ' (item_id, user_login, status, acted_at, created_at)'
            . " SELECT id, '$login', 'accepted', NOW(), NOW() FROM acceptance_items"
            . " WHERE active = 1 AND mandatory_level = 'mandatory_hard'");
        $this->compte = $this->creer_compte($login, '411');
        return $cookie;
    }

    private function creer_compte($pilote, $codec)
    {
        $this->db->insert('comptes', array('nom' => $this->prefixe,
            'pilote' => $pilote, 'codec' => $codec, 'actif' => 1,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        return (int) $this->db->insert_id();
    }

    /** Porte le solde du pilote à ce montant */
    private function solde($montant)
    {
        $this->db->where('description', $this->prefixe)->delete('ecritures');
        $this->db->insert('ecritures', array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'), 'montant' => $montant,
            'compte1' => $this->creer_compte(null, '706'),
            'compte2' => $this->compte, 'description' => $this->prefixe,
            'saisie_par' => 'phpunit', 'club' => $this->section));
    }

    /** Date et heure, $jours après le jour des réservations du test */
    private function le($heure, $jours = 0)
    {
        return date('Y-m-d', strtotime($this->jour . " +$jours days"))
            . " $heure:00";
    }

    private function envoyer($page, array $champs, $cookie)
    {
        $r = GvvTestHttp::post($this->url("reservations/$page"), $champs,
            $cookie ?: $this->cookie);
        $reponse = json_decode($r['body'], true);
        $this->assertIsArray($reponse,
            $r['status'] . ' ' . $r['location'] . $r['body']);
        return $reponse;
    }

    /** Demande une réservation, ou la modification d'une réservation */
    private function reserver($debut, $fin, array $autres = array(), $cookie = null)
    {
        return $this->envoyer('update_reservation', array_merge(array(
            'aircraft_id' => $this->avion, 'pilot_member_id' => $this->pilote,
            'start_datetime' => $debut, 'end_datetime' => $fin,
            'status' => 'vol_local'), $autres), $cookie);
    }

    /** Supprime une réservation du test et les traces de sa création */
    private function oublier($id)
    {
        foreach (array('reservation_reminder_log' => 'reservation_id',
            'agenda_google_file' => 'reservation_id',
            'reservations' => 'id') as $table => $champ) {
            $this->db->where($champ, $id)->delete($table);
        }
    }

    private function nombre_reservations()
    {
        return $this->db->where('pilot_member_id', $this->pilote)
            ->count_all_results('reservations');
    }

    private function assertAcceptee(array $reponse, $message = '')
    {
        $this->assertTrue($reponse['success'],
            $message . ' ' . ($reponse['error'] ?? ''));
    }

    /** Refus pour solde insuffisant, qui annonce le montant exigé */
    private function assertExige($montant, array $reponse, $message = '')
    {
        $this->assertFalse($reponse['success'], $message);
        $this->assertStringContainsString('Solde insuffisant',
            $reponse['error'], $message);
        $this->assertStringEndsWith(
            ': ' . number_format($montant, 2, ',', ' ') . ' €',
            $reponse['error'], $message);
    }

    /**
     * Le montant est exigé au centime près : la demande est refusée un centime
     * en dessous, acceptée au montant exact. Renvoie la réservation.
     */
    private function assertSoldeExige($montant, $debut, $fin, array $autres = array())
    {
        $avant = $this->nombre_reservations();
        $this->solde($montant - 0.01);
        $this->assertExige($montant, $this->reserver($debut, $fin, $autres));
        $this->assertSame($avant, $this->nombre_reservations());

        $this->solde($montant);
        $reponse = $this->reserver($debut, $fin, $autres);
        $this->assertAcceptee($reponse);
        return $reponse['reservation_id'] ?? null;
    }

    /**
     * Scénario: Le solde doit couvrir les deux tiers du temps réservé
     *   Étant donné un aéronef à 60 € l'heure
     *   Quand un pilote le réserve pour 3 heures
     *   Alors la réservation est refusée si son solde est inférieur à 120 €, et ce montant lui est indiqué
     *   Mais elle est acceptée si son solde est de 120 €
     */
    public function testBalanceMustCoverTwoThirdsOfTheReservedTime()
    {
        $this->solde(0);
        $r = $this->reserver($this->le('10:00'), $this->le('13:00'));
        $this->assertExige(120, $r);
        $this->assertStringContainsString('(0,00 €)', $r['error']);
        $this->assertSoldeExige(120, $this->le('10:00'), $this->le('13:00'));
    }

    /**
     * Scénario: Le solde exigé est plafonné à deux heures de vol par jour réservé
     *   Étant donné un aéronef à 60 € l'heure
     *   Quand un pilote le réserve du matin du premier jour au soir du troisième
     *   Alors son solde doit couvrir 6 heures de vol, soit 360 €
     *   Et une réservation de midi à minuit ne compte que pour un jour, soit 120 €
     */
    public function testRequirementIsCappedAtTwoHoursPerReservedDay()
    {
        $id = $this->assertSoldeExige(360, $this->le('08:00'),
            $this->le('20:00', 2));
        $this->oublier($id);
        $this->assertSoldeExige(120, $this->le('12:00'), $this->le('00:00', 1));
    }

    /**
     * Scénario: Les réservations à venir du pilote s'ajoutent à la nouvelle
     *   Étant donné un pilote qui a déjà réservé 3 heures de vol local et 3 heures de navigation sur un aéronef à 30 € l'heure
     *   Quand il réserve 3 heures sur un autre aéronef à 60 € l'heure
     *   Alors son solde doit couvrir l'ensemble, soit 240 €
     *   Mais les réservations des autres pilotes et ses réservations passées ne comptent pas
     */
    public function testUpcomingReservationsAreAdded()
    {
        $this->solde(1000);
        foreach (array('vol_local', 'navigation') as $n => $type) {
            $this->assertAcceptee($this->reserver($this->le('10:00', $n + 1),
                $this->le('13:00', $n + 1), array('status' => $type,
                    'aircraft_id' => $this->avion_eco)));
        }
        foreach (array('autre' => $this->jour,
            $this->pilote => date('Y-m-d', strtotime('-2 days'))) as $qui => $jour) {
            $this->db->insert('reservations', array('status' => 'vol_local',
                'aircraft_id' => $this->avion_eco, 'pilot_member_id' => $qui,
                'start_datetime' => "$jour 10:00:00",
                'end_datetime' => "$jour 13:00:00",
                'section_id' => $this->section, 'created_by' => 'phpunit'));
        }
        $this->assertSoldeExige(240, $this->le('10:00'), $this->le('13:00'));
    }

    /**
     * Scénario: Le vol avec un instructeur est compté au tarif de double commande
     *   Étant donné un aéronef à 60 € l'heure, et 12 € de plus avec un instructeur
     *   Quand un pilote le réserve pour 3 heures avec un instructeur
     *   Alors son solde doit être d'au moins 144 €
     */
    public function testInstructionSurchargeIsAdded()
    {
        $this->assertSoldeExige(144, $this->le('10:00'), $this->le('13:00'),
            array('instructor_member_id' => $this->prefixe . 'fi'));
    }

    /**
     * Scénario: Le propriétaire d'un aéronef réserve à son propre tarif
     *   Étant donné un aéronef à 60 € l'heure, mais 30 € pour son propriétaire
     *   Quand son propriétaire le réserve pour 3 heures
     *   Alors son solde doit être d'au moins 60 €
     *   Et sa réservation compte au même tarif quand il réserve un autre aéronef
     */
    public function testOwnerRateIsUsedForTheOwner()
    {
        $this->modifier_avion($this->avion, array('proprio' => $this->pilote));
        $this->assertSoldeExige(60, $this->le('10:00'), $this->le('13:00'));
        $this->assertSoldeExige(120, $this->le('10:00', 1),
            $this->le('13:00', 1), array('aircraft_id' => $this->avion_eco));
    }

    /**
     * Scénario: Le tarif est celui du jour de la réservation
     *   Étant donné un aéronef à 60 € l'heure, qui passera à 90 € dans un an
     *   Quand un pilote le réserve pour 3 heures dans plus d'un an
     *   Alors son solde doit être d'au moins 180 €
     */
    public function testRateIsTheOneOfTheReservationDay()
    {
        $this->assertSoldeExige(180, $this->le('10:00', 365),
            $this->le('13:00', 365));
    }

    /**
     * Scénario: Prolonger une réservation exige le solde correspondant
     *   Étant donné un pilote dont le solde couvre exactement sa réservation de deux jours
     *   Quand il en change les notes
     *   Alors la modification est acceptée, sans que la réservation soit comptée deux fois
     *   Mais la prolonger d'un jour est refusé, depuis le formulaire ou en l'étirant sur le planning
     *   Et la réservation garde ses dates
     */
    public function testExtendingAReservationIsChecked()
    {
        $debut = $this->le('08:00');
        $id = $this->assertSoldeExige(240, $debut, $this->le('20:00', 1));
        $this->assertAcceptee($this->reserver($debut, $this->le('20:00', 1),
            array('reservation_id' => $id, 'notes' => 'plein fait')));

        $this->assertExige(360, $this->reserver($debut, $this->le('20:00', 2),
            array('reservation_id' => $id)), 'formulaire');
        $etirer = array('event_id' => $id, 'start_datetime' => $debut,
            'end_datetime' => $this->le('20:00', 2), 'action' => 'resize');
        $this->assertExige(360,
            $this->envoyer('on_event_drop', $etirer, null), 'planning');
        $ligne = $this->db->where('id', $id)->get('reservations')->row_array();
        $this->assertSame($this->le('20:00', 1), $ligne['end_datetime']);
        $this->assertSame('plein fait', $ligne['notes']);

        $this->solde(360);
        $this->assertAcceptee($this->envoyer('on_event_drop', $etirer, null));
    }

    /**
     * Scénario: Changer d'aéronef sur le planning exige le solde du nouveau
     *   Étant donné un pilote dont le solde couvre exactement sa réservation de 3 heures sur un aéronef à 30 € l'heure
     *   Quand il la fait glisser, sur le planning, vers un aéronef à 60 € l'heure
     *   Alors le déplacement est refusé, le solde exigé de 120 € lui est indiqué et la réservation garde son aéronef
     *   Mais il est accepté si son solde est de 120 €
     *   Et le retour vers l'aéronef le moins cher n'exige que 60 €
     */
    public function testMovingToAnotherAircraftIsCheckedAtItsRate()
    {
        $dates = array('start_datetime' => $this->le('10:00'),
            'end_datetime' => $this->le('13:00'));
        $id = $this->assertSoldeExige(60, $dates['start_datetime'],
            $dates['end_datetime'], array('aircraft_id' => $this->avion_eco));
        $glisser = function ($avion) use ($id, $dates) {
            return $this->envoyer('on_event_drop', $dates + array(
                'event_id' => $id, 'resource_id' => $avion), null);
        };
        $aeronef = function () use ($id) {
            return $this->db->where('id', $id)->get('reservations')
                ->row()->aircraft_id;
        };

        $this->assertExige(120, $glisser($this->avion));
        $this->assertSame($this->avion_eco, $aeronef());

        $this->solde(120);
        $this->assertAcceptee($glisser($this->avion));
        $this->assertSame($this->avion, $aeronef());

        $this->solde(60);
        $this->assertAcceptee($glisser($this->avion_eco));
        $this->assertSame($this->avion_eco, $aeronef());
    }

    /**
     * Scénario: Un aéronef sans tarif se réserve sans condition de solde
     *   Étant donné un aéronef sans tarif et un pilote dont le solde est nul
     *   Quand ce pilote le réserve
     *   Alors la réservation est acceptée
     */
    public function testAircraftWithoutRateNeedsNoBalance()
    {
        $this->modifier_avion($this->avion,
            array('maprix' => $this->prefixe . 'absent'));
        $this->assertAcceptee($this->reserver($this->le('08:00'),
            $this->le('20:00', 2)));
    }

    /**
     * Scénario: Un membre dispensé réserve quel que soit son solde
     *   Étant donné un pilote dont le solde est nul
     *   Quand il réserve un aéronef
     *   Alors la réservation est refusée
     *   Mais elle est acceptée une fois ce pilote dispensé de la condition de solde
     */
    public function testExemptedMemberNeedsNoBalance()
    {
        $demande = array($this->le('10:00'), $this->le('13:00'));
        $this->assertExige(120, $this->reserver(...$demande));
        $this->db->where('mlogin', $this->pilote)
            ->update('membres', array('exemption_solde' => 1));
        $this->assertAcceptee($this->reserver(...$demande));
    }

    /**
     * Scénario: Les responsables réservent quel que soit leur solde
     *   Étant donné un instructeur, un mécanicien, un pilote ou un gestionnaire des vols de découverte et un administrateur du club, dont le solde est nul
     *   Quand chacun réserve un aéronef pour lui-même
     *   Alors sa réservation est acceptée
     */
    public function testStaffNeedsNoBalance()
    {
        foreach (array('instructeur', 'mecano', 'pilote_vd', 'gestion_vd',
            'club-admin') as $n => $role) {
            $login = $this->prefixe . 'u' . count($this->ids);
            $cookie = $this->connecter_pilote($role);
            $this->assertAcceptee($this->reserver($this->le('10:00', $n),
                $this->le('13:00', $n),
                array('pilot_member_id' => $login), $cookie), $role);
        }
    }

    /**
     * Scénario: Un membre ne modifie que ses propres réservations
     *   Étant donné la réservation d'un pilote
     *   Quand un autre membre qui peut réserver demande à la modifier ou à la déplacer
     *   Alors ses demandes sont refusées et la réservation est inchangée
     */
    public function testMemberCannotModifyTheReservationOfAnother()
    {
        $debut = $this->le('10:00');
        $id = $this->assertSoldeExige(120, $debut, $this->le('13:00'));
        $avant = $this->db->where('id', $id)->get('reservations')->row_array();
        $autre = $this->connecter_pilote('auto_planchiste');
        $this->solde(1000);
        foreach (array(
            $this->reserver($debut, $this->le('12:00'),
                array('reservation_id' => $id), $autre),
            $this->envoyer('on_event_drop', array('event_id' => $id,
                'start_datetime' => $debut,
                'end_datetime' => $this->le('12:00')), $autre),
        ) as $n => $reponse) {
            $this->assertFalse($reponse['success'], "demande $n");
            $this->assertStringContainsString("pas autorisé",
                $reponse['error'], "demande $n");
        }
        $this->assertSame($avant,
            $this->db->where('id', $id)->get('reservations')->row_array());
    }

    /**
     * Scénario: La cotisation doit être celle de l'année de la réservation
     *   Étant donné un pilote dont le solde est suffisant
     *   Mais qui n'a payé que la cotisation d'une autre année
     *   Quand il réserve un aéronef
     *   Alors la réservation est refusée et la raison lui est donnée
     *   Mais elle est acceptée une fois la cotisation de l'année payée
     */
    public function testCotisationMustBeForTheYearOfTheReservation()
    {
        $this->solde(1000);
        $annee = (int) substr($this->jour, 0, 4);
        $demande = array($this->le('10:00'), $this->le('13:00'));
        $cotisation = array('pilote' => $this->pilote, 'year' => $annee);
        $this->db->where($cotisation)
            ->update('licences', array('year' => $annee - 5));
        $reponse = $this->reserver(...$demande);
        $this->assertFalse($reponse['success']);
        $this->assertStringContainsString('cotisation', $reponse['error']);

        $this->db->where(array('pilote' => $this->pilote,
            'year' => $annee - 5))->update('licences', array('year' => $annee));
        $this->assertAcceptee($this->reserver(...$demande));
    }
}
