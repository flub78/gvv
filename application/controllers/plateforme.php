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

class Plateforme extends CI_Controller {

    /** @var Console_acces */
    private $acces;

    /** @var array réglages de la plateforme */
    private $reglages;

    public function __construct() {
        parent::__construct();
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
     * Accueil de la console ; en ligne de commande, liste des commandes.
     */
    public function index() {
        if ($this->input->is_cli_request()) {
            echo $this->lang->line('plateforme_cli_titre') . "\n\n"
                . $this->lang->line('plateforme_cli_commandes') . "\n";
            return;
        }
        $this->exiger_operateur();
        $this->afficher($this->lang->line('plateforme_titre'), 'plateforme/bs_accueil', array());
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
     * Commande : affiche un club, ou le modifie.
     *   club <id>
     *   club <id> desactiver | activer
     *   club <id> adresses <adresse principale> [<adresse secondaire> …]
     *   club <id> ajouter
     *   club <id> admin <identifiant>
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
                    $this->config->load('migration', true);
                    $this->config->load('dx_auth', true);
                    $ajout = new Ajout_club(Contexte_club::actuel()->data_root(),
                        Gvv_storage::racine_code() . '/install/gvv_init.sql',
                        $this->config->item('migration_version', 'migration'),
                        (string) $this->config->item('DX_salt', 'dx_auth'));
                    $declaration = $ajout->ajouter($club, $this->saisie_ajout());
                    $this->acces->journaliser('cli', 'club_ajouter', 'reussie', $club);
                    echo sprintf($this->lang->line('plateforme_cli_club_ajoute'), $club, $declaration['adresse_principale']) . "\n";
                    return;
                case 'admin':
                    $this->acces_administrateur($club, $registre->lire($club));
                    return;
                default:
                    $this->echec_commande($this->lang->line('plateforme_cli_club_usage'));
                    return;
            }
        } catch (RuntimeException $e) {
            if ($action !== '') {
                $this->acces->journaliser('cli', 'club_' . $action, 'refusee', $club);
            }
            $this->echec_commande(sprintf($this->lang->line($action === 'ajouter' ? 'plateforme_cli_ajout_refus' : 'plateforme_cli_club_refus'),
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
        $terminal = stream_isatty(STDIN);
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
        $a = array(
            'identifiant' => $this->lire_ligne('plateforme_cli_ajout_admin'),
            'email' => $this->lire_ligne('plateforme_cli_ajout_admin_email'),
            'mot_de_passe' => $this->lire_secret('plateforme_cli_ajout_admin_mdp'),
        );
        if ($terminal && $a['mot_de_passe'] !== $this->lire_secret('plateforme_cli_mdp_confirmation')) {
            $this->echec_commande($this->lang->line('plateforme_cli_ajout_mdp_differents'));
        }
        $d['administrateur'] = $a;
        return $d;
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
