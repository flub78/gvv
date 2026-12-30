<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

$CI = &get_instance();
$CI->load->model('common_model');
require_once APPPATH . 'libraries/Grilles_vocabulaire.php';

/**
 * Configurations de la facturation : versions, lignes et critères.
 *
 * Une configuration est toujours lue et écrite en entier, sous la forme
 * décrite dans Grilles_vocabulaire. Une fois activée elle ne change plus :
 * les achats qu'elle a produits y font référence.
 */
class Grilles_tarifaires_model extends Common_Model {
    public $table = 'facturation_configs';
    protected $primary_key = 'id';

    /** Colonnes d'une ligne, en plus de sa grille et de son rang */
    private $colonnes = array('produit_source', 'produit', 'produit_defaut',
        'quantite_fonction', 'quantite_parametre', 'quantite_seuil',
        'quantite_pas', 'quantite_quota', 'libelle', 'facture_a', 'paiement', 'ticket_type',
        'ignorer_prix_nul');

    /** Configurations déjà lues pendant la requête */
    private $cache = array();

    /**
     * Enregistre une nouvelle version, en brouillon
     *
     * @return int identifiant de la configuration
     */
    public function creer_brouillon($config) {
        $this->db->trans_start();
        try {
            $derniere = $this->db->select_max('version')
                ->where('domaine', $config['domaine'])
                ->get($this->table)->row_array();
            $id = $this->inserer('facturation_configs', array(
                'domaine' => $config['domaine'],
                'club' => $config['club'],
                'version' => (int) $derniere['version'] + 1,
                'statut' => 'brouillon',
                'date_effet' => $config['date_effet'],
                'commentaire' => $config['commentaire'],
            ));
            $this->inserer_lignes($id, $config['lignes']);
        } catch (Exception $e) {
            $this->db->_trans_status = FALSE;
            $this->db->trans_complete();
            throw $e;
        }
        $this->exiger($this->db->trans_complete(), $this->table);
        return $id;
    }

    /**
     * Remplace le contenu d'un brouillon (date d'effet, commentaire, lignes)
     *
     * @param string|null $empreinte contenu que l'on croit remplacer, NULL
     *     pour ne pas le vérifier
     * @return bool FALSE si la version n'est pas, ou plus, un brouillon, ou
     *     si son contenu a changé
     * @throws RuntimeException rien n'est alors enregistré
     */
    public function modifier_brouillon($id, $config, $empreinte = NULL) {
        $this->db->trans_start();
        try {
            // Verrou : la version ne peut être ni activée ni modifiée
            // ailleurs pendant ce temps
            $lu = $this->db->query('SELECT id FROM facturation_configs'
                . " WHERE id = ? AND statut = 'brouillon' FOR UPDATE",
                array($id));
            $this->exiger($lu, $this->table);
            if (!$lu->num_rows() || ($empreinte !== NULL
                && $empreinte !== $this->empreinte($this->charger($id)))) {
                $this->db->trans_complete();
                return FALSE;
            }
            $this->exiger($this->db->where('id', $id)
                ->update($this->table, array(
                    'date_effet' => $config['date_effet'],
                    'commentaire' => $config['commentaire'],
                ) + $this->audit()), $this->table);
            $this->exiger($this->db->delete('facturation_lignes',
                array('config_id' => $id)), 'facturation_lignes');
            $this->inserer_lignes($id, $config['lignes']);
        } catch (Exception $e) {
            $this->db->_trans_status = FALSE;
            $this->db->trans_complete();
            throw $e;
        }
        $this->exiger($this->db->trans_complete(), $this->table);
        return TRUE;
    }

    public function supprimer_brouillon($id) {
        $this->exiger($this->db->delete($this->table,
            array('id' => $id, 'statut' => 'brouillon')), $this->table);
    }

    /** Un échec de la base ne doit pas passer pour une réussite */
    private function exiger($resultat, $table) {
        if (!$resultat) {
            throw new RuntimeException("$table : "
                . $this->db->_error_message());
        }
    }

    /** Retire une version active : elle ne s'applique plus à aucun vol */
    public function archiver($id) {
        $this->exiger($this->db->where('id', $id)
            ->where('statut', 'active')->update($this->table,
                array('statut' => 'archivee') + $this->audit()),
            $this->table);
        $this->cache = array();
    }

    /** Empreinte du contenu, pour détecter une modification simultanée */
    public function empreinte($config) {
        return sha1(json_encode(array($config['statut'],
            $config['date_effet'], $config['commentaire'],
            $config['lignes'])));
    }

    /** Versions d'un domaine, la plus récente d'abord, sans leurs lignes */
    public function lister($domaine) {
        return $this->db->select('c.*, s.nom AS section_nom')
            ->from('facturation_configs c')
            ->join('sections s', 's.id = c.club', 'left')
            ->where('c.domaine', $domaine)
            ->order_by('c.version', 'desc')->get()->result_array();
    }

    private function audit() {
        return array('updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => $this->current_username());
    }

    private function inserer_lignes($id, $lignes) {
        $rangs = array();
        foreach ($lignes as $ligne) {
            $this->inserer_ligne($id, $ligne, $rangs);
        }
    }

    private function inserer_ligne($config_id, $ligne, &$rangs) {
        $grille = $ligne['composante'];
        $rangs[$grille] = isset($rangs[$grille]) ? $rangs[$grille] + 1 : 1;
        $ligne += Grilles_vocabulaire::LIGNE;
        if ($ligne['libelle'] === '') {
            unset($ligne['libelle']);
        }
        $id = $this->inserer('facturation_lignes', array(
            'config_id' => $config_id,
            'composante' => $grille,
            'rang' => $rangs[$grille],
        ) + array_intersect_key($ligne, array_flip($this->colonnes)));
        foreach ($ligne['criteres'] as $critere => $valeurs) {
            foreach ($valeurs as $valeur) {
                $this->inserer('facturation_criteres', array(
                    'ligne_id' => $id, 'critere' => $critere,
                    'valeur' => (string) $valeur));
            }
        }
    }

    private function inserer($table, $data) {
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['created_by'] = $this->current_username();
        $this->exiger($this->db->insert($table, $data), $table);
        return (int) $this->db->insert_id();
    }

    /**
     * @return array|null configuration complète, NULL si elle n'existe pas
     */
    public function charger($id) {
        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }
        $config = $this->db->where('id', $id)
            ->get($this->table)->row_array();
        if (!$config) {
            return NULL;
        }
        $criteres = array();
        $lus = $this->db->select('c.ligne_id, c.critere, c.valeur')
            ->from('facturation_criteres c')
            ->join('facturation_lignes l', 'l.id = c.ligne_id')
            ->where('l.config_id', $id)->order_by('c.id')
            ->get()->result_array();
        foreach ($lus as $c) {
            $criteres[$c['ligne_id']][$c['critere']][] = $c['valeur'];
        }
        $config['lignes'] = $this->db->where('config_id', $id)
            ->order_by('id')->get('facturation_lignes')->result_array();
        foreach ($config['lignes'] as &$ligne) {
            $ligne['criteres'] = isset($criteres[$ligne['id']])
                ? $criteres[$ligne['id']] : array();
        }
        unset($ligne);
        // Un brouillon peut encore changer
        if ($config['statut'] !== 'brouillon') {
            $this->cache[$id] = $config;
        }
        return $config;
    }

    /**
     * Configuration à appliquer à un vol : celle de sa section, en vigueur
     * à la date du vol, à défaut la configuration commune.
     *
     * @return array|null
     */
    public function en_vigueur($domaine, $section_id, $date) {
        $row = $this->db->query(
            "SELECT id FROM facturation_configs
            WHERE domaine = ? AND statut = 'active' AND date_effet <= ?
                AND (club IS NULL OR club = ?)
            ORDER BY club IS NULL, date_effet DESC
            LIMIT 1",
            array($domaine, $date, (int) $section_id))->row_array();
        return $row ? $this->charger($row['id']) : NULL;
    }

    /**
     * Met un brouillon en service. Il remplace la version active de même
     * section et de même date d'effet ; les autres restent en service pour
     * leur période.
     *
     * @return array erreurs qui empêchent l'activation, vide si c'est fait
     */
    public function activer($id) {
        $config = $this->charger($id);
        $this->load->library('Grilles_validation');
        if (!$config || $config['statut'] !== 'brouillon') {
            return array($this->lang->line('grilles_erreur_statut'));
        }
        $erreurs = $this->grilles_validation->erreurs($config,
            $this->connus($config['domaine'], $config['club']));
        if ($erreurs) {
            return $erreurs;
        }

        $this->db->trans_start();
        $modif = $this->audit();
        $this->db->where('domaine', $config['domaine'])
            ->where('club', $config['club'])
            ->where('date_effet', $config['date_effet'])
            ->where('statut', 'active');
        $this->db->update($this->table, array('statut' => 'archivee')
            + $modif);
        $this->db->where('id', $id)->update($this->table,
            array('statut' => 'active') + $modif);
        if ($this->db->trans_complete() === FALSE) {
            throw new RuntimeException("Activation de la configuration $id");
        }
        $this->cache = array();
        return array();
    }

    /** Ce qu'une configuration peut citer (voir Grilles_validation) */
    public function connus($domaine, $club) {
        $this->db->select('reference')->from('produits');
        if ($club !== NULL) {
            $this->db->where('club', $club);
        }
        $produits = $this->db->get()->result_array();
        $sections = $this->db->select('id')->get('sections')
            ->result_array();
        $this->load->model('types_vol_model');
        $connus = array(
            // Même ceux qui ne sont plus proposés : des vols les portent
            'types_vol' => $this->types_vol_model->noms($domaine),
            'machines' => $domaine === 'planeur'
                ? $this->colonne('machinesp', 'mpimmat')
                : $this->colonne('machinesa', 'macimmat'),
            'produits' => array_column($produits, 'reference'),
            'sections' => array_map('intval',
                array_column($sections, 'id')),
        );
        if ($domaine === 'planeur') {
            $tickets = array_column($this->db->select('id, nom')
                ->get('type_ticket')->result_array(), 'nom', 'id');
            $connus += array(
                'terrains' => $this->colonne('terrains', 'oaci'),
                'categories' => array_column($this->db->select('id, nom')
                    ->get('categories_facturation')->result_array(),
                    'nom', 'id'),
                'tickets' => array_keys($tickets),
                'noms_tickets' => $tickets,
            );
        }
        return $connus;
    }

    /**
     * Produits d'une configuration commune qu'une section n'a pas : ses vols
     * concernés seraient refusés. Ce n'est pas une erreur, car une ligne peut
     * ne viser que les vols d'une autre section.
     *
     * @param array $sections sections qui ont ces vols : id => nom
     * @return array nom de section => produits absents
     */
    public function produits_absents($config, $sections) {
        if ($config['club'] !== NULL) {
            return array();
        }
        $absents = array();
        foreach ($sections as $id => $nom) {
            $connus = array_column($this->db->select('reference')
                ->where('club', $id)->get('produits')->result_array(),
                'reference');
            $manque = array();
            foreach ($config['lignes'] as $ligne) {
                // Un remplaçant suffit si le produit n'a pas de tarif
                $cites = array_filter(array($ligne['produit'],
                    $ligne['produit_defaut']), 'strlen');
                if ($cites && !array_intersect($cites, $connus)) {
                    $manque[] = reset($cites);
                }
            }
            if ($manque) {
                $absents[$nom] = array_values(array_unique($manque));
            }
        }
        return $absents;
    }

    /** Versions en service ou en préparation qui citent une valeur */
    public function versions_citant($critere, $valeur) {
        return $this->db->select('c.id, c.domaine, c.version')->distinct()
            ->from('facturation_configs c')
            ->join('facturation_lignes l', 'l.config_id = c.id')
            ->join('facturation_criteres r', 'r.ligne_id = l.id')
            ->where('r.critere', $critere)
            ->where('r.valeur', (string) $valeur)
            ->where('c.statut !=', 'archivee')
            ->order_by('c.version')->get()->result_array();
    }

    private function colonne($table, $champ) {
        return array_column($this->db->select($champ)->get($table)
            ->result_array(), $champ);
    }
}
