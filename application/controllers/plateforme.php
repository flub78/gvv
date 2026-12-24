<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Console de l'opérateur et commandes de la plateforme (conception
 * multi-clubs §7). Ne s'exécute que dans le contexte plateforme (MY_Router) :
 * à l'adresse de la console, ou par « php index.php plateforme … » sur une
 * installation commune, sans GVV_TENANT. N'hérite d'aucun contrôleur de club.
 *
 * Sur le web, toute page sauf la connexion demande l'opérateur connecté, et
 * toute action passe par un formulaire POST portant le jeton de la session.
 * En ligne de commande, l'accès au serveur tient lieu d'identification.
 */
require_once APPPATH . 'libraries/Console_acces.php';
require_once APPPATH . 'libraries/Registre_clubs.php';
require_once APPPATH . 'libraries/Ajout_club.php';
require_once APPPATH . 'libraries/Etat_plateforme.php';
require_once APPPATH . 'libraries/Retrait_club.php';
require_once APPPATH . 'libraries/Reinitialisation_club.php';

class Plateforme extends CI_Controller {

    /** @var Console_acces */
    private $acces;

    /** @var array réglages de la plateforme */
    private $reglages;

    public function __construct() {
        parent::__construct();
        // Comme les contrôleurs des clubs (Gvv_Controller) : le journal est
        // daté à l'heure locale
        date_default_timezone_set('Europe/Paris');
        $this->lang->load('plateforme');
        $contexte = Contexte_club::actuel();
        $this->reglages = $contexte->plateforme();
        $this->acces = new Console_acces($contexte->data_root());
        if (!$this->input->is_cli_request()) {
            $this->acces->demarrer_session(MY_Security::is_https());
            $this->output->set_header('Cache-Control: no-store');
            $this->output->set_header('X-Frame-Options: DENY');
            $this->output->set_header("Content-Security-Policy: frame-ancestors 'none'");
            $this->output->set_header('Referrer-Policy: same-origin');
        }
    }

    /**
     * Accueil de la console : clubs déclarés et leur statut ; en ligne de
     * commande, liste des commandes.
     */
    public function index() {
        if ($this->input->is_cli_request()) {
            echo $this->lang->line('plateforme_cli_titre') . "\n\n"
                . $this->lang->line('plateforme_cli_commandes') . "\n";
            return;
        }
        $this->exiger_operateur();
        $this->afficher_accueil(null);
    }

    /**
     * Connexion de l'opérateur.
     *
     * @param string $etat « deconnecte » après une déconnexion
     */
    public function connexion($etat = '') {
        if ($this->input->is_cli_request()) {
            show_404();
        }
        $message = null;
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $message = $this->verifier_connexion();
            if ($message === null) {
                redirect('plateforme');
                return;
            }
        } elseif ($this->acces->operateur_connecte()) {
            redirect('plateforme');
            return;
        } elseif ($this->reglages['mot_de_passe'] === '') {
            $message = array('warning', $this->lang->line('plateforme_mdp_non_defini'));
        } elseif ($etat === 'deconnecte') {
            $message = array('info', $this->lang->line('plateforme_deconnecte'));
        }
        $this->afficher($this->lang->line('plateforme_connexion_titre'), 'plateforme/bs_connexion',
            array('message' => $message), false);
    }

    /**
     * Vérifie le formulaire de connexion ; ouvre la session si le mot de
     * passe est correct.
     *
     * @return array|null message (niveau, texte) si la connexion est refusée
     */
    private function verifier_connexion() {
        $ip = $this->ip();
        if (!$this->acces->jeton_valide($this->input->post('jeton'))) {
            $this->acces->journaliser($ip, 'connexion', 'jeton_invalide');
            return array('warning', $this->lang->line('plateforme_jeton_invalide'));
        }
        $reste = $this->acces->blocage($ip);
        if ($reste > 0) {
            $this->acces->journaliser($ip, 'connexion', 'bloquee');
            return array('danger', $this->message_blocage($reste));
        }
        if ($this->reglages['mot_de_passe'] === '') {
            return array('warning', $this->lang->line('plateforme_mdp_non_defini'));
        }
        if (Console_acces::mot_de_passe_correct($this->input->post('mot_de_passe'), $this->reglages['mot_de_passe'])) {
            $this->acces->oublier_echecs($ip);
            $this->acces->ouvrir_session_operateur();
            $this->acces->journaliser($ip, 'connexion', 'reussie');
            return null;
        }
        $blocage = $this->acces->noter_echec($ip);
        $this->acces->journaliser($ip, 'connexion', 'echec');
        return $blocage > 0
            ? array('danger', $this->message_blocage($blocage))
            : array('danger', $this->lang->line('plateforme_mdp_incorrect'));
    }

    private function message_blocage($secondes) {
        return sprintf($this->lang->line('plateforme_bloque'), (int) ceil($secondes / 60));
    }

    /**
     * Déconnexion de l'opérateur (POST, jeton de la session).
     */
    public function deconnexion() {
        if ($this->input->is_cli_request()) {
            show_404();
        }
        $this->exiger_action();
        $this->acces->journaliser($this->ip(), 'deconnexion', 'reussie');
        $this->acces->fermer_session();
        redirect('plateforme/connexion/deconnecte');
    }

    /**
     * Commande : définit ou remplace le mot de passe de l'opérateur.
     * Saisi deux fois sans écho au terminal, ou lu sur l'entrée standard
     * quand elle n'est pas un terminal ; jamais sur la ligne de commande.
     */
    public function mot_de_passe() {
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        $mot_de_passe = $this->lire_mot_de_passe();
        if ($mot_de_passe === null) {
            $this->echec_commande($this->lang->line('plateforme_cli_mdp_differents'));
        }
        $erreur = Console_acces::erreur_mot_de_passe($mot_de_passe);
        if ($erreur !== null) {
            $this->echec_commande(sprintf($this->lang->line('plateforme_cli_mdp_court'), Console_acces::MOT_DE_PASSE_MIN));
        }
        try {
            Plateforme_clubs::modifier_plateforme(Contexte_club::actuel()->data_root(),
                array('mot_de_passe' => password_hash($mot_de_passe, PASSWORD_DEFAULT)));
        } catch (RuntimeException $e) {
            $this->echec_commande($e->getMessage());
        }
        $this->acces->journaliser('cli', 'mot_de_passe', 'defini');
        echo $this->lang->line('plateforme_cli_mdp_defini') . "\n";
        // Un opérateur bloqué après des échecs retrouve l'accès à la console
        $debloquees = $this->acces->oublier_tous_echecs();
        if ($debloquees > 0) {
            $this->acces->journaliser('cli', 'echecs_effaces', $debloquees . ' adresse(s)');
            echo sprintf($this->lang->line('plateforme_cli_mdp_echecs_effaces'), $debloquees) . "\n";
        }
    }

    /**
     * Commande : liste des clubs déclarés, avec leur statut et leurs adresses.
     */
    public function clubs() {
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        $clubs = $this->registre()->clubs();
        if (!$clubs) {
            echo $this->lang->line('plateforme_cli_aucun_club') . "\n";
            return;
        }
        foreach ($clubs as $c) {
            if ($c['erreur'] !== null) {
                printf("%-20s %s\n", $c['club'], sprintf($this->lang->line('plateforme_cli_club_invalide'), $c['erreur']));
                continue;
            }
            $secondaires = array_slice($c['adresses'], 1);
            printf("%-20s %s %s%s\n", $c['club'], mb_str_pad($this->statut($c['statut']), 14), $c['adresse_principale'],
                $secondaires ? ' (' . implode(', ', $secondaires) . ')' : '');
        }
    }

    /**
     * Commandes : archives de remise des clubs retirés.
     *   remises                     liste, la plus récente en premier
     *   remise <archive> supprimer  supprime une archive remise au club
     */
    public function remises() {
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        $archives = $this->retrait_club()->archives();
        if (!$archives) {
            echo $this->lang->line('plateforme_aucune_remise') . "\n";
            return;
        }
        foreach ($archives as $a) {
            printf("%-20s %10s  %s\n", $a['club'], Retrait_club::taille_lisible($a['taille']), $a['chemin']);
        }
    }

    public function remise($nom = '', $action = '') {
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        if ($nom === '' || $action !== 'supprimer') {
            $this->echec_commande($this->lang->line('plateforme_cli_remise_usage'));
        }
        try {
            $this->retrait_club()->supprimer_archive($nom);
        } catch (RuntimeException $e) {
            $this->acces->journaliser('cli', 'remise_supprimer', 'refusee ' . $nom);
            $this->echec_commande(sprintf($this->lang->line('plateforme_cli_club_refus'), $e->getMessage()));
        }
        $this->acces->journaliser('cli', 'remise_supprimer', 'reussie ' . $nom);
        echo sprintf($this->lang->line('plateforme_remise_supprimee'), $nom) . "\n";
    }

    /**
     * Commande : affiche un club, ou le modifie.
     *   club <id>
     *   club <id> desactiver | activer
     *   club <id> adresses <adresse principale> [<adresse secondaire> …]
     *   club <id> ajouter
     *   club <id> admin <identifiant>
     *   club <id> retirer : désactive et produit l'archive de remise
     *   club <id> supprimer : supprime le club retiré (identifiant à ressaisir)
     *   club <id> reinitialiser : remet la base du club à neuf, avec un
     *     nouveau premier administrateur (identifiant à ressaisir)
     * Chaque modification régénère l'index des adresses et est inscrite au
     * journal. L'ajout demande ses valeurs une à une (voir saisie_ajout()).
     */
    public function club($club = '', $action = '') {
        if (!$this->input->is_cli_request()) {
            show_404();
        }
        if ($club === '') {
            $this->echec_commande($this->lang->line('plateforme_cli_club_usage'));
        }
        $registre = $this->registre();
        try {
            switch ($action) {
                case '':
                    $this->afficher_club($club, $registre->lire($club));
                    return;
                case 'desactiver':
                    $change = $registre->desactiver($club);
                    $message = $change ? 'plateforme_cli_club_desactive' : 'plateforme_cli_club_deja_desactive';
                    break;
                case 'activer':
                    $change = $registre->activer($club);
                    $message = $change ? 'plateforme_cli_club_active' : 'plateforme_cli_club_deja_actif';
                    break;
                case 'adresses':
                    $adresses = $this->arguments_action('adresses');
                    if (!$adresses) {
                        $this->echec_commande($this->lang->line('plateforme_cli_club_usage'));
                    }
                    $registre->changer_adresses($club, array_shift($adresses), $adresses);
                    $change = true;
                    $message = 'plateforme_cli_club_adresses';
                    break;
                case 'ajouter':
                    $ajout = $this->ajout_club();
                    // Refus connu d'avance : rien n'est demandé à l'opérateur
                    $prealables = $ajout->erreurs_config_commune();
                    if ($prealables) {
                        throw new RuntimeException(implode(' ; ', $prealables));
                    }
                    $declaration = $ajout->ajouter($club, $this->saisie_ajout());
                    $this->acces->journaliser('cli', 'club_ajouter', 'reussie', $club);
                    echo sprintf($this->lang->line('plateforme_cli_club_ajoute'), $club, $declaration['adresse_principale']) . "\n";
                    return;
                case 'admin':
                    $this->acces_administrateur($club, $registre->lire($club));
                    return;
                case 'retirer':
                    set_time_limit(0);
                    $r = $this->retrait_club()->preparer($club, $this->version_code());
                    $this->acces->journaliser('cli', 'club_retirer', 'archive ' . $r['archive'], $club);
                    echo sprintf($this->lang->line('plateforme_retrait_prepare'), $club, $r['chemin'], Retrait_club::taille_lisible($r['taille'])) . "\n";
                    return;
                case 'reinitialiser':
                    $confirmation = $this->lire_ligne('plateforme_cli_confirmer_reinitialisation');
                    $a = $this->saisie_administrateur();
                    set_time_limit(0);
                    $base = $this->reinitialisation_club()->reinitialiser($club, $confirmation, $a);
                    $this->acces->journaliser('cli', 'club_reinitialiser', 'administrateur ' . $a['identifiant'], $club);
                    echo sprintf($this->lang->line('plateforme_club_reinitialise'), $club, $base['database'], $a['identifiant']) . "\n";
                    return;
                case 'supprimer':
                    $base = $this->retrait_club()->supprimer($club, $this->lire_ligne('plateforme_cli_confirmer_suppression'));
                    $this->acces->journaliser('cli', 'club_supprimer', 'reussie', $club);
                    echo sprintf($this->lang->line('plateforme_club_supprime'), $club, $base['database'], $base['username'], $base['hostname']) . "\n";
                    return;
                default:
                    $this->echec_commande($this->lang->line('plateforme_cli_club_usage'));
                    return;
            }
        } catch (RuntimeException $e) {
            if ($action !== '') {
                $this->acces->journaliser('cli', 'club_' . $action, 'refusee', $club);
            }
            $refus = array('ajouter' => 'plateforme_cli_ajout_refus', 'retirer' => 'plateforme_retrait_refus',
                'reinitialiser' => 'plateforme_reinitialisation_refus');
            $this->echec_commande(sprintf($this->lang->line(isset($refus[$action]) ? $refus[$action] : 'plateforme_cli_club_refus'),
                $e->getMessage()));
            return;
        }
        if ($change) {
            $this->acces->journaliser('cli', 'club_' . $action, 'reussie', $club);
        }
        echo sprintf($this->lang->line($message), $club) . "\n";
    }

    /**
     * Accès de l'opérateur à un club en service, pour y investiguer : compte
     * administrateur créé, ou mot de passe d'un compte existant remplacé
     * (Premier_administrateur::acces_operateur()). Fonctionne aussi après la
     * restauration d'une sauvegarde, qui remplace tous les comptes du club.
     *
     * @throws RuntimeException refus, inscrit au journal par l'appelant
     */
    private function acces_administrateur($club, array $declaration) {
        $arguments = $this->arguments_action('admin');
        if (count($arguments) !== 1) {
            $this->echec_commande($this->lang->line('plateforme_cli_club_usage'));
        }
        $identifiant = $arguments[0];
        $cnx = Base_club::connecter_club($declaration['base']);
        try {
            $email = null;
            if (!Premier_administrateur::compte_existe($cnx, $identifiant)) {
                $email = $this->lire_ligne('plateforme_cli_admin_email');
            }
            $invite = sprintf($this->lang->line('plateforme_cli_admin_mdp'), $identifiant);
            $mot_de_passe = $this->lire_secret($invite, false);
            if (stream_isatty(STDIN) && $mot_de_passe !== $this->lire_secret('plateforme_cli_mdp_confirmation')) {
                $this->echec_commande($this->lang->line('plateforme_cli_admin_differents'));
            }
            $this->config->load('dx_auth', true);
            $r = Premier_administrateur::acces_operateur($cnx, $identifiant, $email, $mot_de_passe,
                (string) $this->config->item('DX_salt', 'dx_auth'));
        } catch (RuntimeException $e) {
            $this->acces->journaliser('cli', 'club_admin', 'refusee', $club);
            $this->echec_commande(sprintf($this->lang->line('plateforme_cli_admin_refus'), $e->getMessage()));
            return;
        } finally {
            $cnx->close();
        }
        $this->acces->journaliser('cli', 'club_admin', ($r['cree'] ? 'compte_cree ' : 'mot_de_passe_remplace ') . $identifiant, $club);
        echo sprintf($this->lang->line($r['cree'] ? 'plateforme_cli_admin_cree' : 'plateforme_cli_admin_remplace'),
            $identifiant, $club) . "\n";
        if (!$r['admin']) {
            echo sprintf($this->lang->line('plateforme_cli_admin_pas_admin'), $identifiant) . "\n";
        }
    }

    /**
     * Valeurs d'un nouveau club, demandées une à une au terminal, ou lues
     * ligne par ligne sur l'entrée standard dans le même ordre. Les mots de
     * passe ne s'affichent pas et ne passent jamais sur la ligne de commande.
     */
    private function saisie_ajout() {
        $d = array(
            'adresse_principale' => $this->lire_ligne('plateforme_cli_ajout_adresse'),
            'adresses_secondaires' => preg_split('/[\s,]+/', $this->lire_ligne('plateforme_cli_ajout_secondaires'), -1, PREG_SPLIT_NO_EMPTY),
            'sigle' => $this->lire_ligne('plateforme_cli_ajout_sigle'),
            'nom' => $this->lire_ligne('plateforme_cli_ajout_nom'),
            'base' => array(
                'hostname' => $this->lire_ligne('plateforme_cli_ajout_serveur') ?: 'localhost',
                'database' => $this->lire_ligne('plateforme_cli_ajout_base'),
                'username' => $this->lire_ligne('plateforme_cli_ajout_utilisateur'),
                'password' => $this->lire_secret('plateforme_cli_ajout_mdp_base'),
            ),
        );
        $d['administrateur'] = $this->saisie_administrateur();
        return $d;
    }

    /**
     * Premier administrateur d'un club ajouté ou réinitialisé : identifiant,
     * email, mot de passe sans écho, confirmé au terminal.
     */
    private function saisie_administrateur() {
        $a = array(
            'identifiant' => $this->lire_ligne('plateforme_cli_ajout_admin'),
            'email' => $this->lire_ligne('plateforme_cli_ajout_admin_email'),
            'mot_de_passe' => $this->lire_secret('plateforme_cli_ajout_admin_mdp'),
        );
        if (stream_isatty(STDIN) && $a['mot_de_passe'] !== $this->lire_secret('plateforme_cli_mdp_confirmation')) {
            $this->echec_commande($this->lang->line('plateforme_cli_ajout_mdp_differents'));
        }
        return $a;
    }

    /**
     * Ligne saisie, avec une invite au terminal.
     */
    private function lire_ligne($invite) {
        if (stream_isatty(STDIN)) {
            fwrite(STDOUT, $this->lang->line($invite) . ' ');
        }
        $ligne = fgets(STDIN);
        return $ligne === false ? '' : trim($ligne);
    }

    /**
     * Secret lu sans écho au terminal, ou sur l'entrée standard quand elle
     * n'est pas un terminal.
     *
     * @param bool $cle $invite est une clé de traduction (sinon : le texte)
     */
    private function lire_secret($invite, $cle = true) {
        if (!stream_isatty(STDIN)) {
            $ligne = fgets(STDIN);
            return $ligne === false ? '' : rtrim($ligne, "\r\n");
        }
        fwrite(STDOUT, ($cle ? $this->lang->line($invite) : $invite) . ' ');
        system('stty -echo');
        $ligne = fgets(STDIN);
        system('stty echo');
        fwrite(STDOUT, "\n");
        return $ligne === false ? '' : rtrim($ligne, "\r\n");
    }

    // ------------------------------------------------------------------
    // Écrans de la console : les opérations des commandes club, clubs,
    // index et info. Le mot de passe de l'opérateur (EF18) et l'accès
    // administrateur à un club (EF47) restent des commandes du serveur.

    /**
     * Fiche d'un club : déclaration sans secret, changement de statut et
     * d'adresses.
     */
    public function fiche($club = '') {
        $this->exiger_web();
        $this->exiger_operateur();
        $this->afficher_fiche($club, null);
    }

    /**
     * Action : désactive ou réactive un club.
     *
     * @param string $statut desactiver | activer
     */
    public function changer_statut($club = '', $statut = '') {
        $this->exiger_web();
        $this->exiger_action();
        if (!in_array($statut, array('desactiver', 'activer'), true)) {
            show_404();
        }
        try {
            $change = $statut === 'desactiver' ? $this->registre()->desactiver($club) : $this->registre()->activer($club);
        } catch (RuntimeException $e) {
            $this->acces->journaliser($this->ip(), 'club_' . $statut, 'refusee', $club);
            $this->afficher_fiche($club, array('danger', sprintf($this->lang->line('plateforme_cli_club_refus'), $e->getMessage())));
            return;
        }
        if ($change) {
            $this->acces->journaliser($this->ip(), 'club_' . $statut, 'reussie', $club);
            $message = $statut === 'desactiver' ? 'plateforme_cli_club_desactive' : 'plateforme_cli_club_active';
        } else {
            $message = $statut === 'desactiver' ? 'plateforme_cli_club_deja_desactive' : 'plateforme_cli_club_deja_actif';
        }
        $this->afficher_fiche($club, array($change ? 'success' : 'info', sprintf($this->lang->line($message), $club)));
    }

    /**
     * Action : remplace les adresses d'un club.
     */
    public function changer_adresses($club = '') {
        $this->exiger_web();
        $this->exiger_action();
        $principale = trim((string) $this->input->post('adresse_principale'));
        $secondaires = preg_split('/[\s,]+/', (string) $this->input->post('adresses_secondaires'), -1, PREG_SPLIT_NO_EMPTY);
        try {
            $this->registre()->changer_adresses($club, $principale, $secondaires);
        } catch (RuntimeException $e) {
            $this->acces->journaliser($this->ip(), 'club_adresses', 'refusee', $club);
            $this->afficher_fiche($club, array('danger', sprintf($this->lang->line('plateforme_cli_club_refus'), $e->getMessage())),
                array('adresse_principale' => $principale, 'adresses_secondaires' => implode(' ', $secondaires)));
            return;
        }
        $this->acces->journaliser($this->ip(), 'club_adresses', 'reussie', $club);
        $this->afficher_fiche($club, array('success', sprintf($this->lang->line('plateforme_cli_club_adresses'), $club)));
    }

    /**
     * Ajout d'un club : formulaire, puis contrôle de toute la saisie et
     * ajout. En cas de refus, le formulaire revient avec les erreurs et les
     * valeurs saisies, sauf les mots de passe.
     */
    public function ajout() {
        $this->exiger_web();
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            $this->exiger_operateur();
            // Refus connu d'avance, annoncé avant que l'opérateur ne remplisse
            $this->afficher($this->lang->line('plateforme_ajout_titre'), 'plateforme/bs_ajout',
                array('saisie' => array(), 'erreurs' => $this->ajout_club()->erreurs_config_commune()));
            return;
        }
        $this->exiger_action();
        $club = trim((string) $this->input->post('club'));
        $saisie = array(
            'club' => $club,
            'adresse_principale' => trim((string) $this->input->post('adresse_principale')),
            'adresses_secondaires' => trim((string) $this->input->post('adresses_secondaires')),
            'sigle' => trim((string) $this->input->post('sigle')),
            'nom' => trim((string) $this->input->post('nom')),
            'base_serveur' => trim((string) $this->input->post('base_serveur')),
            'base_nom' => trim((string) $this->input->post('base_nom')),
            'base_utilisateur' => trim((string) $this->input->post('base_utilisateur')),
            'admin_identifiant' => trim((string) $this->input->post('admin_identifiant')),
            'admin_email' => trim((string) $this->input->post('admin_email')),
        );
        $d = array(
            'adresse_principale' => $saisie['adresse_principale'],
            'adresses_secondaires' => preg_split('/[\s,]+/', $saisie['adresses_secondaires'], -1, PREG_SPLIT_NO_EMPTY),
            'sigle' => $saisie['sigle'],
            'nom' => $saisie['nom'],
            'base' => array(
                'hostname' => $saisie['base_serveur'] !== '' ? $saisie['base_serveur'] : 'localhost',
                'database' => $saisie['base_nom'],
                'username' => $saisie['base_utilisateur'],
                'password' => (string) $this->input->post('base_mot_de_passe'),
            ),
            'administrateur' => array(
                'identifiant' => $saisie['admin_identifiant'],
                'email' => $saisie['admin_email'],
                'mot_de_passe' => (string) Mot_de_passe::saisie_brute('admin_mot_de_passe'),
            ),
        );
        $erreurs = array();
        if ($d['administrateur']['mot_de_passe'] !== (string) Mot_de_passe::saisie_brute('admin_confirmation')) {
            $erreurs[] = $this->lang->line('plateforme_cli_ajout_mdp_differents');
        }
        $ajout = $this->ajout_club();
        $erreurs = array_merge($erreurs, $ajout->erreurs($club, $d));
        if (!$erreurs) {
            set_time_limit(300);
            try {
                $declaration = $ajout->ajouter($club, $d);
            } catch (RuntimeException $e) {
                $erreurs[] = $e->getMessage();
            }
        }
        if ($erreurs) {
            $this->acces->journaliser($this->ip(), 'club_ajouter', 'refusee', $club);
            $this->afficher($this->lang->line('plateforme_ajout_titre'), 'plateforme/bs_ajout',
                array('saisie' => $saisie, 'erreurs' => $erreurs));
            return;
        }
        $this->acces->journaliser($this->ip(), 'club_ajouter', 'reussie', $club);
        $this->afficher_accueil(array('success',
            sprintf($this->lang->line('plateforme_cli_club_ajoute'), $club, $declaration['adresse_principale'])));
    }

    /**
     * Informations sur l'installation, les données et la plateforme
     * (comme « gvvctl info »).
     */
    public function informations() {
        $this->exiger_web();
        $this->exiger_operateur();
        $this->afficher_informations(null);
    }

    /**
     * Action : régénère l'index des adresses à partir des déclarations.
     */
    public function regenerer_index() {
        $this->exiger_web();
        $this->exiger_action();
        try {
            $index = $this->registre()->regenerer_index();
        } catch (RuntimeException $e) {
            $this->acces->journaliser($this->ip(), 'index', 'refusee');
            $this->afficher_informations(array('danger', sprintf($this->lang->line('plateforme_cli_club_refus'), $e->getMessage())));
            return;
        }
        $this->acces->journaliser($this->ip(), 'index', 'reussie');
        $this->afficher_informations(array('success', sprintf($this->lang->line('plateforme_index_regenere'), count($index))));
    }

    /**
     * Journal des connexions et des actions, le plus récent en premier.
     */
    public function journal() {
        $this->exiger_web();
        $this->exiger_operateur();
        $this->afficher($this->lang->line('plateforme_journal_titre'), 'plateforme/bs_journal',
            array('entrees' => $this->acces->journal(self::JOURNAL_LIGNES), 'nombre' => self::JOURNAL_LIGNES));
    }

    /**
     * Action : prépare le retrait d'un club, qui le désactive et produit son
     * archive de remise.
     */
    public function preparer_retrait($club = '') {
        $this->exiger_web();
        $this->exiger_action();
        set_time_limit(0);
        ignore_user_abort(true);
        try {
            $r = $this->retrait_club()->preparer($club, $this->version_code());
        } catch (RuntimeException $e) {
            $this->acces->journaliser($this->ip(), 'club_retirer', 'refusee', $club);
            $this->afficher_fiche($club, array('danger', sprintf($this->lang->line('plateforme_retrait_refus'), $e->getMessage())));
            return;
        }
        $this->acces->journaliser($this->ip(), 'club_retirer', 'archive ' . $r['archive'], $club);
        $this->afficher_fiche($club, array('success',
            sprintf($this->lang->line('plateforme_retrait_prepare_web'), $club, $r['archive'], Retrait_club::taille_lisible($r['taille']))));
    }

    /**
     * Action : supprime un club retiré, sur saisie de son identifiant.
     */
    public function supprimer_club($club = '') {
        $this->exiger_web();
        $this->exiger_action();
        try {
            $base = $this->retrait_club()->supprimer($club, trim((string) $this->input->post('confirmation')));
        } catch (RuntimeException $e) {
            $this->acces->journaliser($this->ip(), 'club_supprimer', 'refusee', $club);
            $this->afficher_fiche($club, array('danger', sprintf($this->lang->line('plateforme_cli_club_refus'), $e->getMessage())));
            return;
        }
        $this->acces->journaliser($this->ip(), 'club_supprimer', 'reussie', $club);
        $this->afficher_accueil(array('success', sprintf($this->lang->line('plateforme_club_supprime'),
            $club, $base['database'], $base['username'], $base['hostname'])));
    }

    /**
     * Action : remet la base du club à neuf, avec un nouveau premier
     * administrateur, sur saisie de l'identifiant du club.
     */
    public function reinitialiser_club($club = '') {
        $this->exiger_web();
        $this->exiger_action();
        $a = array(
            'identifiant' => trim((string) $this->input->post('admin_identifiant')),
            'email' => trim((string) $this->input->post('admin_email')),
            'mot_de_passe' => (string) Mot_de_passe::saisie_brute('admin_mot_de_passe'),
        );
        $confirmation = trim((string) $this->input->post('confirmation'));
        $erreurs = array();
        if ($a['mot_de_passe'] !== (string) Mot_de_passe::saisie_brute('admin_confirmation')) {
            $erreurs[] = $this->lang->line('plateforme_cli_ajout_mdp_differents');
        }
        $reinitialisation = $this->reinitialisation_club();
        $erreurs = array_merge($erreurs, $reinitialisation->erreurs($club, $confirmation, $a));
        if (!$erreurs) {
            set_time_limit(300);
            try {
                $base = $reinitialisation->reinitialiser($club, $confirmation, $a);
            } catch (RuntimeException $e) {
                $erreurs[] = $e->getMessage();
            }
        }
        if ($erreurs) {
            $this->acces->journaliser($this->ip(), 'club_reinitialiser', 'refusee', $club);
            $this->afficher_fiche($club, array('danger', sprintf($this->lang->line('plateforme_reinitialisation_refus'),
                implode(' ; ', $erreurs))), null,
                array('admin_identifiant' => $a['identifiant'], 'admin_email' => $a['email']));
            return;
        }
        $this->acces->journaliser($this->ip(), 'club_reinitialiser', 'administrateur ' . $a['identifiant'], $club);
        $this->afficher_fiche($club, array('success', sprintf($this->lang->line('plateforme_club_reinitialise'),
            $club, $base['database'], $a['identifiant'])));
    }

    /**
     * Téléchargement d'une archive de remise.
     */
    public function telecharger_remise($nom = '') {
        $this->exiger_web();
        $this->exiger_operateur();
        try {
            $chemin = $this->retrait_club()->chemin_archive($nom);
        } catch (RuntimeException $e) {
            $this->afficher_accueil(array('danger', $e->getMessage()));
            return;
        }
        $this->acces->journaliser($this->ip(), 'remise_telecharger', $nom);
        $this->load->helper('gvv_paths');
        $this->load->library('file_response');
        if (!$this->file_response->send('remises', basename($chemin), array('inline' => false))) {
            $this->afficher_accueil(array('danger', sprintf($this->lang->line('plateforme_cli_club_refus'), $nom)));
            return;
        }
        exit;
    }

    /**
     * Action : supprime une archive de remise, une fois remise au club.
     */
    public function supprimer_remise($nom = '') {
        $this->exiger_web();
        $this->exiger_action();
        if ($this->input->post('remise_confirmee') !== '1') {
            $this->afficher_accueil(array('warning', $this->lang->line('plateforme_remise_a_confirmer')));
            return;
        }
        try {
            $this->retrait_club()->supprimer_archive($nom);
        } catch (RuntimeException $e) {
            $this->acces->journaliser($this->ip(), 'remise_supprimer', 'refusee ' . $nom);
            $this->afficher_accueil(array('danger', sprintf($this->lang->line('plateforme_cli_club_refus'), $e->getMessage())));
            return;
        }
        $this->acces->journaliser($this->ip(), 'remise_supprimer', 'reussie ' . $nom);
        $this->afficher_accueil(array('success', sprintf($this->lang->line('plateforme_remise_supprimee'), $nom)));
    }

    /** Entrées du journal affichées par la console */
    const JOURNAL_LIGNES = 200;

    private function afficher_accueil($message) {
        $this->config->load('migration', true);
        $clubs = $this->registre()->clubs();
        foreach ($clubs as &$c) {
            $c['niveau_base'] = null;
            $c['erreur_base'] = null;
            if ($c['erreur'] === null) {
                try {
                    $c['niveau_base'] = Base_club::niveau_migration($this->registre()->lire($c['club'])['base']);
                } catch (RuntimeException $e) {
                    $c['erreur_base'] = $e->getMessage();
                }
            }
        }
        unset($c);
        $this->afficher($this->lang->line('plateforme_titre'), 'plateforme/bs_accueil', array(
            'clubs' => $clubs,
            'niveau_code' => (int) $this->config->item('migration_version', 'migration'),
            'remises' => $this->retrait_club()->archives(),
            'message' => $message,
        ));
    }

    /**
     * @param array|null $saisie adresses saisies refusées, à représenter
     * @param array $saisie_reinitialisation administrateur saisi pour une
     *        réinitialisation refusée, sans mot de passe
     */
    private function afficher_fiche($club, $message, $saisie = null, array $saisie_reinitialisation = array()) {
        try {
            $declaration = $this->registre()->lire($club);
        } catch (RuntimeException $e) {
            $this->afficher_accueil(array('danger', $e->getMessage()));
            return;
        }
        if ($saisie === null) {
            $saisie = array('adresse_principale' => $declaration['adresse_principale'],
                'adresses_secondaires' => implode(' ', array_slice($declaration['adresses'], 1)));
        }
        $this->afficher(sprintf($this->lang->line('plateforme_fiche_titre'), $club), 'plateforme/bs_fiche',
            array('club' => $club, 'declaration' => $declaration, 'message' => $message, 'saisie' => $saisie,
                'saisie_reinitialisation' => $saisie_reinitialisation,
                'remises' => $this->retrait_club()->archives($club)));
    }

    private function afficher_informations($message) {
        $this->config->load('migration', true);
        $this->afficher($this->lang->line('plateforme_informations_titre'), 'plateforme/bs_informations', array(
            'message' => $message,
            'etat' => Etat_plateforme::lire(Gvv_storage::lire_paths(), APPPATH . 'config'),
            'code' => array(
                'repertoire' => Gvv_storage::racine_code(),
                'commit' => $this->version_code(),
                'migration' => $this->config->item('migration_version', 'migration'),
                'php' => PHP_VERSION,
            ),
        ));
    }

    /**
     * Version du code, comme « gvvctl info » : commit, branche et date lus
     * dans git quand le code en est un dépôt ; sinon application/config/version.php,
     * écrit par bin/git_version.sh au déploiement.
     */
    private function version_code() {
        $racine = Gvv_storage::racine_code();
        if (is_dir($racine . '/.git') && function_exists('exec')) {
            // Le serveur web n'est pas propriétaire du dépôt : safe.directory
            // évite le refus de git, pour cette lecture seulement
            $git = 'git -c safe.directory=' . escapeshellarg($racine) . ' -C ' . escapeshellarg($racine);
            $sortie = array();
            exec($git . " log -1 --format='%h|%cd' --date=format:'%d/%m/%Y %H:%M' 2>/dev/null", $sortie, $code);
            if ($code === 0 && isset($sortie[0]) && strpos($sortie[0], '|') !== false) {
                list($commit, $date) = explode('|', $sortie[0], 2);
                $branche = array();
                exec($git . ' branch --show-current 2>/dev/null', $branche);
                return $commit . (!empty($branche[0]) ? ' (' . $branche[0] . ')' : '') . ', ' . $date;
            }
        }
        $this->config->load('version', true, true);
        return trim($this->config->item('commit', 'version') . ' ' . $this->config->item('commit_date', 'version'));
    }

    /** Les écrans de la console n'existent pas en ligne de commande */
    private function exiger_web() {
        if ($this->input->is_cli_request()) {
            show_404();
        }
    }

    private function retrait_club() {
        $this->config->load('migration', true);
        return new Retrait_club(Contexte_club::actuel()->data_root(),
            $this->config->item('migration_version', 'migration'));
    }

    private function ajout_club() {
        $this->config->load('migration', true);
        $this->config->load('dx_auth', true);
        return new Ajout_club(Contexte_club::actuel()->data_root(),
            Gvv_storage::racine_code() . '/install/gvv_init.sql',
            $this->config->item('migration_version', 'migration'),
            (string) $this->config->item('DX_salt', 'dx_auth'),
            APPPATH . 'config');
    }

    private function reinitialisation_club() {
        $this->config->load('migration', true);
        $this->config->load('dx_auth', true);
        return new Reinitialisation_club(Contexte_club::actuel()->data_root(),
            Gvv_storage::racine_code() . '/install/gvv_init.sql',
            $this->config->item('migration_version', 'migration'),
            (string) $this->config->item('DX_salt', 'dx_auth'));
    }

    private function afficher_club($club, array $d) {
        $secondaires = array_slice($d['adresses'], 1);
        printf("%s\n  %-22s %s\n  %-22s %s\n  %-22s %s\n  %-22s %s@%s/%s\n", $club,
            $this->lang->line('plateforme_club_statut'), $this->statut($d['statut']),
            $this->lang->line('plateforme_club_adresse_principale'), $d['adresse_principale'],
            $this->lang->line('plateforme_club_adresses_secondaires'), $secondaires ? implode(', ', $secondaires) : '-',
            $this->lang->line('plateforme_club_base'), $d['base']['username'], $d['base']['hostname'], $d['base']['database']);
    }

    private function statut($statut) {
        return $this->lang->line('plateforme_statut_' . $statut);
    }

    private function registre() {
        return new Registre_clubs(Contexte_club::actuel()->data_root());
    }

    /**
     * Arguments qui suivent « php index.php plateforme club <id> <action> »,
     * tels que saisis : une adresse complète (https://…/) n'est pas découpée
     * en segments comme le fait le routeur.
     *
     * @return string[] vide si la commande n'a pas cette forme
     */
    private function arguments_action($action) {
        $argv = isset($_SERVER['argv']) ? $_SERVER['argv'] : array();
        if (count($argv) < 5 || $argv[2] !== 'club' || $argv[4] !== $action) {
            return array();
        }
        return array_values(array_slice($argv, 5));
    }

    /**
     * @return string|null null si les deux saisies diffèrent
     */
    private function lire_mot_de_passe() {
        if (!stream_isatty(STDIN)) {
            return $this->lire_secret('plateforme_cli_mdp_saisie');
        }
        $premiere = $this->lire_secret('plateforme_cli_mdp_saisie');
        return $premiere === $this->lire_secret('plateforme_cli_mdp_confirmation') ? $premiere : null;
    }

    private function echec_commande($message) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }

    /**
     * Arrête la requête si l'opérateur n'est pas connecté : renvoi vers la
     * connexion.
     */
    private function exiger_operateur() {
        if (!$this->acces->operateur_connecte()) {
            redirect('plateforme/connexion');
            exit;
        }
    }

    /**
     * Une action : opérateur connecté, POST, jeton de la session. Sinon,
     * refus explicite.
     */
    private function exiger_action() {
        $this->exiger_operateur();
        if ($this->input->server('REQUEST_METHOD') !== 'POST' || !$this->acces->jeton_valide($this->input->post('jeton'))) {
            $this->acces->journaliser($this->ip(), $this->router->fetch_method(), 'refusee');
            $this->output->set_status_header(403);
            $this->afficher($this->lang->line('plateforme_titre'), 'plateforme/bs_message',
                array('message' => array('danger', $this->lang->line('plateforme_action_refusee'))));
            $this->output->_display();
            exit;
        }
    }

    /** Adresse du client, telle que vue par le serveur (jamais un en-tête) */
    private function ip() {
        return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    }

    /**
     * Page de la console : contenu dans le gabarit commun.
     */
    private function afficher($titre, $vue, array $donnees, $connecte = true) {
        $donnees['jeton'] = $this->acces->jeton();
        $this->load->view('plateforme/bs_page', array(
            'titre' => $titre,
            'contenu' => $this->load->view($vue, $donnees, true),
            'connecte' => $connecte,
            'jeton' => $donnees['jeton'],
        ));
    }
}

/* End of file plateforme.php */
/* Location: ./application/controllers/plateforme.php */
