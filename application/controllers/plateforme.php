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
    }

    /**
     * @return string|null null si les deux saisies diffèrent
     */
    private function lire_mot_de_passe() {
        if (!stream_isatty(STDIN)) {
            $ligne = fgets(STDIN);
            return $ligne === false ? '' : rtrim($ligne, "\r\n");
        }
        $saisies = array();
        foreach (array('plateforme_cli_mdp_saisie', 'plateforme_cli_mdp_confirmation') as $invite) {
            fwrite(STDOUT, $this->lang->line($invite) . ' ');
            system('stty -echo');
            $ligne = fgets(STDIN);
            system('stty echo');
            fwrite(STDOUT, "\n");
            $saisies[] = $ligne === false ? '' : rtrim($ligne, "\r\n");
        }
        return $saisies[0] === $saisies[1] ? $saisies[0] : null;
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
