<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Renouvellement des mots de passe : un administrateur du club exige que des
 * utilisateurs changent le leur, une fois ou périodiquement, et invalide celui
 * des comptes inactifs.
 *
 *   index    choix des utilisateurs ou des rôles, demandes et règles en cours
 *   verifier récapitulatif avant validation, où décocher des comptes si le
 *            changement n'est demandé qu'une fois
 *   demander enregistrement d'une demande unique, et e-mails si demandé
 *   imposer  enregistrement de règles périodiques, et e-mails si demandé
 *   annuler  annulation de demandes en attente
 *   arreter  arrêt de règles périodiques
 *   inactifs comptes concernés par un délai d'inactivité, avant validation
 *   definir_inactivite  activation, changement ou arrêt de ce délai
 */
class Renouvellement_mots_de_passe extends MY_Controller {

    protected $post_only_methods = array('verifier', 'demander', 'imposer',
        'annuler', 'arreter', 'inactifs', 'definir_inactivite');

    /** @var Renouvellement_mot_de_passe */
    private $renouvellement;

    /** @var Comptes_inactifs */
    private $inactifs;

    function __construct()
    {
        parent::__construct();
        $this->dx_auth->check_login();
        $this->require_roles(array('club-admin'));

        $this->lang->load('gvv');
        $this->lang->load('admin');
        $this->lang->load('renouvellement_mdp');
        $this->renouvellement = new Renouvellement_mot_de_passe();
        $this->inactifs = new Comptes_inactifs();
        if (!$this->renouvellement->disponible()) {
            redirect('migration');
        }
        $this->load->vars(array('nav_back_url' => 'backend/users',
            'nav_back_label' => $this->lang->line('gvv_admin_menu_users')));
    }

    /**
     * Aussi appelé en POST par « Modifier la sélection », et avec ?regle=<id>
     * pour modifier une règle périodique
     */
    function index()
    {
        $this->afficher_choix($this->saisie_de_regle(
            (int) $this->input->get('regle')) ?: $this->saisie());
    }

    function verifier()
    {
        $saisie = $this->saisie();
        if ($saisie['periodique']) {
            $this->verifier_regles($saisie);
            return;
        }
        $comptes = $this->comptes($saisie);
        $erreur = $this->erreur($saisie, $comptes);
        if ($erreur !== null) {
            $this->afficher_choix($saisie, $erreur);
            return;
        }
        $this->afficher_verification($saisie, $comptes, $comptes);
    }

    function demander()
    {
        $saisie = $this->saisie();
        // Exactement les comptes cochés, sans relire les rôles
        $comptes = $this->renouvellement->comptes(
            $this->entiers('comptes'), array());
        // Un compte exclu entre-temps, ou un formulaire que PHP a tronqué
        // (max_input_vars), ne doit pas réduire la demande sans le dire
        $nombre = (int) $this->input->post('nombre');
        $selection = $this->comptes($saisie);
        $erreur = $this->erreur($saisie, $selection);
        if ($erreur === null && (!$nombre || count($comptes) !== $nombre)) {
            $this->afficher_verification($saisie, $selection, $comptes, $nombre
                ? sprintf($this->lang->line('rmdp_ecart'), $nombre, count($comptes))
                : $this->lang->line('rmdp_aucun_coche'));
            return;
        }
        if ($erreur === null && !$this->renouvellement->demander(
            array_column($comptes, 'id'), $saisie['motif'],
            $this->dx_auth->get_username())) {
            $erreur = $this->lang->line('rmdp_echec');
        }
        if ($erreur !== null) {
            $this->afficher_choix($saisie, $erreur);
            return;
        }
        gvv_info('Changement de mot de passe exigé par '
            . $this->dx_auth->get_username() . ' : '
            . implode(', ', array_column($comptes, 'username')));
        $message = sprintf($this->lang->line('rmdp_fait'), count($comptes));
        if ($saisie['prevenir']) {
            $message .= "\n" . $this->prevenir($comptes, $saisie['motif']);
        }
        $this->session->set_flashdata('success', $message);
        redirect('renouvellement_mots_de_passe');
    }

    function annuler()
    {
        $nombre = $this->renouvellement->annuler($this->entiers('demandes'),
            $this->dx_auth->get_username());
        if ($nombre > 0) {
            gvv_info("Demandes de changement de mot de passe annulées par "
                . $this->dx_auth->get_username() . " : $nombre");
            $this->session->set_flashdata('success',
                sprintf($this->lang->line('rmdp_annule'), $nombre));
        } else {
            $this->session->set_flashdata('error',
                $this->lang->line('rmdp_annuler_aucune'));
        }
        redirect('renouvellement_mots_de_passe');
    }

    function imposer()
    {
        $saisie = $this->saisie();
        $cibles = $this->cibles($saisie);
        $erreur = $this->erreur_regles($saisie, $cibles);
        // Formulaire tronqué, ou compte ou rôle disparu entre-temps
        $nombre = count($cibles['utilisateurs']) + count($cibles['roles']);
        if ($erreur === null && $nombre !== (int) $this->input->post('nombre')) {
            $this->verifier_regles($saisie, $this->lang->line('rmdp_regle_ecart'));
            return;
        }
        $auteur = $this->dx_auth->get_username();
        if ($erreur === null && !$this->renouvellement->imposer(
            $cibles['utilisateurs'], array_column($cibles['roles'], 'id'),
            $saisie['mois'], $saisie['motif'], $auteur, $saisie['regle'])) {
            $erreur = $this->lang->line('rmdp_echec');
        }
        if ($erreur !== null) {
            $this->afficher_choix($saisie, $erreur);
            return;
        }
        gvv_info("Changement de mot de passe tous les {$saisie['mois']} mois"
            . " imposé par $auteur : " . implode(', ', array_merge(
                array_map(function ($r) { return 'rôle ' . $r['nom']; }, $cibles['roles']),
                array_map(function ($id) { return "compte $id"; }, $cibles['utilisateurs']))));
        $message = sprintf($this->lang->line('rmdp_regle_faite'), $nombre, $saisie['mois']);
        if ($saisie['prevenir']) {
            $message .= "\n" . $this->prevenir($this->comptes($saisie),
                $saisie['motif'], $saisie['mois']);
        }
        $this->session->set_flashdata('success', $message);
        redirect('renouvellement_mots_de_passe');
    }

    function arreter()
    {
        $auteur = $this->dx_auth->get_username();
        $nombre = $this->renouvellement->arreter($this->entiers('regles'), $auteur);
        if ($nombre > 0) {
            gvv_info("Règles périodiques de mot de passe arrêtées par $auteur : $nombre");
            $this->session->set_flashdata('success',
                sprintf($this->lang->line('rmdp_regle_arretee'), $nombre));
        } else {
            $this->session->set_flashdata('error',
                $this->lang->line('rmdp_regle_arreter_aucune'));
        }
        redirect('renouvellement_mots_de_passe');
    }

    function inactifs()
    {
        $mois = $this->delai_saisi();
        load_last_view('renouvellement_mots_de_passe/inactifs', array(
            'mois' => $mois,
            'comptes' => $this->inactifs->comptes($mois),
        ));
    }

    function definir_inactivite()
    {
        $mois = $this->input->post('arreter') ? null : $this->delai_saisi();
        $auteur = $this->dx_auth->get_username();
        if ($this->inactifs->definir($mois, $auteur)) {
            gvv_info($mois === null
                ? "Invalidation des comptes inactifs arrêtée par $auteur"
                : "Comptes inactifs invalidés après $mois mois par $auteur");
            $this->session->set_flashdata('success', $mois === null
                ? $this->lang->line('rmdp_inactif_arrete')
                : sprintf($this->lang->line('rmdp_inactif_fait'), $mois));
        } else {
            $this->session->set_flashdata('error', $this->lang->line('rmdp_echec'));
        }
        redirect('renouvellement_mots_de_passe');
    }

    /** Délai d'inactivité saisi ; s'il est refusé, revient à l'écran */
    private function delai_saisi()
    {
        $mois = trim((string) $this->input->post('mois_inactivite'));
        $erreur = null;
        if (!Comptes_inactifs::delai_valide($mois)) {
            $erreur = sprintf($this->lang->line('rmdp_mois_invalide'),
                Comptes_inactifs::MOIS_MIN, Comptes_inactifs::MOIS_MAX);
        } elseif (!$this->config->item('DX_login_record_time')) {
            $erreur = $this->lang->line('rmdp_inactif_impossible');
        }
        if ($erreur !== null) {
            $this->session->set_flashdata('error', $erreur);
            redirect('renouvellement_mots_de_passe');
        }
        return (int) $mois;
    }

    private function saisie()
    {
        $mois = $this->input->post('mois');
        return array(
            // Règle en cours de modification, 0 si aucune
            'regle' => (int) $this->input->post('regle'),
            'periodique' => $this->input->post('type') === 'periodique',
            'mois' => $mois === FALSE ? '12' : trim((string) $mois),
            'utilisateurs' => $this->entiers('utilisateurs'),
            'roles' => $this->entiers('roles'),
            'ancien_format' => (bool) $this->input->post('ancien_format'),
            'motif' => trim((string) $this->input->post('motif')),
            'prevenir' => (bool) $this->input->post('prevenir'),
        );
    }

    /** Règle en vigueur, sous la forme d'une saisie à modifier, ou null */
    private function saisie_de_regle($id)
    {
        $r = $this->regle($id);
        // Un compte exclu ne peut plus être visé : sa règle s'arrête seulement
        if ($r === null || $r['banned']) {
            return null;
        }
        return array_merge($this->saisie(), array(
            'regle' => $id,
            'periodique' => true,
            'mois' => $r['months'],
            'motif' => (string) $r['reason'],
            'utilisateurs' => array_filter(array((int) $r['user_id'])),
            'roles' => array_filter(array((int) $r['types_roles_id'])),
        ));
    }

    /** @return array|null règle en vigueur, voir regles() */
    private function regle($id)
    {
        foreach ($id ? $this->renouvellement->regles() : array() as $r) {
            if ((int) $r['id'] === $id) {
                return $r;
            }
        }
        return null;
    }

    /** @return int[] */
    private function entiers($champ)
    {
        $valeurs = $this->input->post($champ);
        return is_array($valeurs)
            ? array_values(array_filter(array_map('intval', $valeurs)))
            : array();
    }

    private function comptes(array $saisie)
    {
        return $this->renouvellement->comptes($saisie['utilisateurs'],
            $saisie['roles'], $saisie['ancien_format'],
            $saisie['periodique'] ? (int) $saisie['mois'] : 0);
    }

    /**
     * Cibles d'une règle qui existent encore. Un rôle sans titulaire en est
     * une : la règle vaudra pour les prochains.
     *
     * @return array utilisateurs (identifiants) et roles (voir roles())
     */
    private function cibles(array $saisie)
    {
        return array(
            'utilisateurs' => array_column($this->renouvellement->comptes(
                $saisie['utilisateurs'], array()), 'id'),
            'roles' => array_values(array_filter($this->renouvellement->roles(),
                function ($role) use ($saisie) {
                    return in_array((int) $role['id'], $saisie['roles'], true);
                })),
        );
    }

    /** @return string|null raison pour laquelle aucune règle n'est créée */
    private function erreur_regles(array $saisie, array $cibles)
    {
        $min = Renouvellement_mot_de_passe::PERIODE_MIN;
        $max = Renouvellement_mot_de_passe::PERIODE_MAX;
        if (!ctype_digit($saisie['mois']) || $saisie['mois'] < $min || $saisie['mois'] > $max) {
            return sprintf($this->lang->line('rmdp_mois_invalide'), $min, $max);
        }
        if ($saisie['ancien_format']) {
            return $this->lang->line('rmdp_ancien_unique');
        }
        if (!$cibles['utilisateurs'] && !$cibles['roles']) {
            return $this->lang->line('rmdp_regle_aucune_cible');
        }
        return $this->erreur_motif($saisie['motif']);
    }

    private function verifier_regles(array $saisie, $ecart = null)
    {
        $cibles = $this->cibles($saisie);
        $erreur = $this->erreur_regles($saisie, $cibles);
        if ($erreur !== null) {
            $this->afficher_choix($saisie, $erreur);
            return;
        }
        load_last_view('renouvellement_mots_de_passe/verification_regles', array(
            'saisie' => $saisie,
            'cibles' => $cibles,
            'modifiee' => $this->regle($saisie['regle']),
            'comptes' => $this->comptes($saisie),
            'erreur' => $ecart,
            'utilisateur' => (int) $this->dx_auth->get_user_id(),
        ));
    }

    private function erreur_motif($motif)
    {
        $max = Renouvellement_mot_de_passe::MOTIF_MAX;
        return mb_strlen($motif, 'UTF-8') > $max
            ? sprintf($this->lang->line('rmdp_motif_long'), $max) : null;
    }

    /** @return string|null raison pour laquelle rien n'est demandé */
    private function erreur(array $saisie, array $comptes)
    {
        if (!$comptes) {
            $vide = !$saisie['utilisateurs'] && !$saisie['roles']
                && !$saisie['ancien_format'];
            return $this->lang->line($vide ? 'rmdp_aucun' : 'rmdp_personne');
        }
        return $this->erreur_motif($saisie['motif']);
    }

    /** @param array[] $coches ceux des comptes qui sont cochés */
    private function afficher_verification(array $saisie, array $comptes,
        array $coches, $erreur = null)
    {
        load_last_view('renouvellement_mots_de_passe/verification', array(
            'saisie' => $saisie,
            'comptes' => $comptes,
            'coches' => array_intersect(array_column($comptes, 'id'),
                array_column($coches, 'id')),
            'erreur' => $erreur,
            'utilisateur' => (int) $this->dx_auth->get_user_id(),
        ));
    }

    private function afficher_choix(array $saisie, $erreur = null)
    {
        load_last_view('renouvellement_mots_de_passe/choix', array(
            'saisie' => $saisie,
            'modifiee' => $this->regle($saisie['regle']),
            'erreur' => $erreur,
            'roles' => $this->renouvellement->roles(),
            'comptes' => $this->renouvellement->tous_les_comptes(),
            'demandes' => $this->renouvellement->en_attente(),
            'regles' => $this->renouvellement->regles(),
            'inactivite' => $this->inactifs->delai(),
        ));
    }

    /** @return string bilan des envois */
    private function prevenir(array $comptes, $motif, $mois = 0)
    {
        $r = $this->renouvellement->prevenir($comptes, $motif,
            $this->lang->language, $mois);
        $bilan = sprintf($this->lang->line('rmdp_envois'), $r['envoyes']);
        return $r['echecs'] ? $bilan . "\n" . sprintf(
            $this->lang->line('rmdp_echecs'), count($r['echecs']),
            implode(', ', $r['echecs'])) : $bilan;
    }
}

/* End of file renouvellement_mots_de_passe.php */
