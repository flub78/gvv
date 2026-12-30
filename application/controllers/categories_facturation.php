<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Catégories de facturation des membres (CU3, EF13, EF14), gérées et
 * affectées par le trésorier (EF20a, ENF2).
 *
 * @see doc/design_notes/configuration_facturation_design.md (§3.4)
 */
class Categories_facturation extends MY_Controller {

    protected $post_only_methods = array('enregistrer', 'supprimer',
        'affecter');

    function __construct() {
        parent::__construct();
        if (!$this->dx_auth->is_logged_in()) {
            redirect('auth/login');
            return;
        }
        if (!$this->user_has_role('tresorier')
            && !$this->user_has_role('super-tresorier')) {
            $this->dx_auth->deny_access();
            return;
        }
        $this->lang->load('categories_facturation');
        $this->lang->load('grilles');
        $this->lang->load('tableaux_de_bord');
        $this->load->model('categories_facturation_model');
        $this->load->model('membres_model');
        $this->load->vars(array(
            'nav_back_url' => 'welcome/section/treasurer',
            'nav_back_label' => $this->lang->line('db_section_treasury'),
        ));
    }

    public function index() {
        $this->page();
    }

    public function page() {
        $this->_afficher('categories_facturation/bs_liste', array(
            'categories' => $this->categories_facturation_model->lister(),
            'membres' => $this->categories_facturation_model->membres(),
            'pilotes' => $this->categories_facturation_model->pilotes(),
        ));
    }

    public function create() {
        $this->_formulaire(array('id' => 0, 'nom' => '', 'actif' => 1));
    }

    public function edit($id = 0) {
        $categorie = $this->_categorie($id);
        if ($categorie) {
            $this->_formulaire($categorie);
        }
    }

    public function enregistrer($id = 0) {
        $categorie = array('id' => 0);
        if ($id) {
            $categorie = $this->_categorie($id);
            if (!$categorie) {
                return;
            }
        }
        $saisie = array(
            'nom' => trim((string) $this->input->post('nom')),
            'actif' => $this->input->post('actif') ? 1 : 0,
        );
        $erreur = '';
        if ($saisie['nom'] === ''
            || mb_strlen($saisie['nom'], 'UTF-8') > 64) {
            $erreur = 'erreur_nom';
        } elseif ($this->categories_facturation_model->nom_pris(
            $saisie['nom'], $categorie['id'])) {
            $erreur = 'erreur_pris';
        }
        if ($erreur) {
            $this->_formulaire($saisie + $categorie, $erreur);
            return;
        }
        try {
            if ($id) {
                $this->categories_facturation_model->modifier($id, $saisie);
            } else {
                $this->categories_facturation_model->creer($saisie);
            }
        } catch (RuntimeException $e) {
            gvv_error($e->getMessage());
            $this->_formulaire($saisie + $categorie, 'echec_enregistrer');
            return;
        }
        $this->_retour('success', 'enregistree', $saisie['nom']);
    }

    public function supprimer($id = 0) {
        $categorie = $this->_categorie($id);
        if (!$categorie) {
            return;
        }
        if ($categorie['role'] !== NULL) {
            $this->_retour('danger', 'refus_systeme', $categorie['nom']);
            return;
        }
        $porteurs = array();
        foreach ($this->categories_facturation_model->membres() as $m) {
            if ($m['categorie_facturation'] == $id) {
                $porteurs[] = $m['mnom'] . ' ' . $m['mprenom'];
            }
        }
        if ($porteurs) {
            $noms = implode(', ', array_slice($porteurs, 0, 5))
                . (count($porteurs) > 5 ? '…' : '');
            $this->_retour('danger', 'refus_utilisee', $categorie['nom'],
                count($porteurs), $noms);
            return;
        }
        $this->load->model('grilles_tarifaires_model');
        $versions = $this->grilles_tarifaires_model->versions_citant(
            'categorie', $id);
        if ($versions) {
            $this->_retour('danger', 'refus_citee', $categorie['nom'],
                implode(', ', array_map(function ($v) {
                    return sprintf($this->lang->line('grilles_version'),
                        $v['version']);
                }, $versions)));
            return;
        }
        if (!$this->categories_facturation_model->supprimer($id)) {
            $this->_retour('danger', 'echec', $categorie['nom']);
            return;
        }
        $this->_retour('success', 'supprimee', $categorie['nom']);
    }

    /** Affecte une catégorie à un membre, ou la retire */
    public function affecter() {
        $mlogin = (string) $this->input->post('mlogin');
        $membre = $mlogin === '' ? array()
            : $this->membres_model->get_by_id('mlogin', $mlogin);
        if (!$membre) {
            $this->_retour('danger', 'membre_inconnu');
            return;
        }
        $nom = $membre['mnom'] . ' ' . $membre['mprenom'];
        $id = (string) $this->input->post('categorie');
        if ($id === '') {
            if ($this->_affecter($mlogin, NULL)) {
                $this->_retour('success', 'retiree', $nom);
            }
            return;
        }
        $categorie = $this->_categorie($id);
        if (!$categorie) {
            return;
        }
        if (!$categorie['actif']
            && $membre['categorie_facturation'] !== $id) {
            $this->_retour('danger', 'refus_inactive', $categorie['nom']);
            return;
        }
        if ($this->_affecter($mlogin, (int) $id)) {
            $this->_retour('success', 'affectee', $nom, $categorie['nom']);
        }
    }

    // ------------------------------------------------------------------

    /** @return bool FALSE si la base a refusé, ce qui est alors annoncé */
    private function _affecter($mlogin, $id) {
        try {
            $this->categories_facturation_model->affecter($mlogin, $id);
        } catch (RuntimeException $e) {
            gvv_error($e->getMessage());
            $this->_retour('danger', 'echec_enregistrer');
            return FALSE;
        }
        return TRUE;
    }

    private function _formulaire($categorie, $erreur = '') {
        $this->_afficher('categories_facturation/bs_formulaire',
            array('categorie' => $categorie, 'erreur' => $erreur));
    }

    private function _afficher($vue, $data) {
        $data['compte_rendu'] =
            $this->session->flashdata('categories_facturation');
        $this->load->view('bs_header', $data);
        $this->load->view('bs_menu');
        $this->load->view('bs_banner');
        $this->load->view($vue, $data);
        $this->load->view('bs_footer');
    }

    private function _categorie($id) {
        $categorie = ctype_digit((string) $id)
            ? $this->categories_facturation_model->get_by_id('id', (int) $id)
            : NULL;
        if (!$categorie) {
            $this->_retour('danger', 'inconnue');
            return NULL;
        }
        return $categorie;
    }

    private function _retour($alerte, $cle, ...$valeurs) {
        $this->session->set_flashdata('categories_facturation', array(
            'type' => $alerte,
            'texte' => vsprintf(
                $this->lang->line('cat_fact_' . $cle), $valeurs)));
        redirect('categories_facturation/page');
    }
}
