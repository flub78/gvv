<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Mot_de_passe.php';

/**
 * Migration 198 : colonnes des mots de passe pour bcrypt
 *
 * - password : 255 caractères (34 suffisaient à l'ancien format) ;
 * - password_changed_at : date du dernier changement, vide si inconnue ;
 * - password_is_login : le mot de passe est l'identifiant du compte. Le
 *   recalculer à chaque page serait trop lent avec bcrypt.
 *
 * La présence de password_is_login indique au programme qu'il peut écrire des
 * empreintes bcrypt : elle est ajoutée en dernier.
 *
 * Aucun mot de passe n'est modifié : chacun est converti à la connexion de
 * son utilisateur.
 *
 * Voir doc/design_notes/securite_mots_de_passe_design.md
 */
class Migration_Mots_de_passe_bcrypt extends CI_Migration {

    public function up()
    {
        $this->load->dbforge();
        $password = array('password' => array(
            'type' => 'VARCHAR', 'constraint' => 255, 'null' => FALSE));
        $this->dbforge->modify_column('users', $password);
        $this->dbforge->modify_column('user_temp', $password);

        if (!$this->db->field_exists('password_changed_at', 'users')) {
            $this->dbforge->add_column('users', array(
                'password_changed_at' => array(
                    'type' => 'DATETIME', 'null' => TRUE),
            ));
        }
        if (!$this->db->field_exists('password_is_login', 'users')) {
            $this->dbforge->add_column('users', array(
                'password_is_login' => array(
                    'type' => 'TINYINT', 'constraint' => 1,
                    'default' => 0, 'null' => FALSE),
            ));
            $this->_marquer_identifiants();
        }
    }

    /**
     * password n'est pas réduite : les empreintes bcrypt déjà enregistrées
     * seraient tronquées et leurs comptes perdus.
     */
    public function down()
    {
        $this->load->dbforge();
        foreach (array('password_is_login', 'password_changed_at') as $col) {
            if ($this->db->field_exists($col, 'users')) {
                $this->dbforge->drop_column('users', $col);
            }
        }
    }

    /**
     * Comptes dont le mot de passe est l'identifiant. Une empreinte déjà en
     * bcrypt est ignorée, sa vérification est lente : son compte est évalué à
     * sa prochaine connexion.
     */
    private function _marquer_identifiants()
    {
        $this->config->load('dx_auth');
        $sel = (string) $this->config->item('DX_salt');
        $comptes = $this->db->query('SELECT id, username, password FROM users')
            ->result();
        foreach ($comptes as $c) {
            if (Mot_de_passe::est_ancien_format($c->password)
                && Mot_de_passe::verifier($c->username, $c->username,
                    $c->password, $sel)) {
                // modified inchangé : le compte n'a pas été modifié
                $this->db->query('UPDATE users SET password_is_login = 1,'
                    . ' modified = modified WHERE id = ?', array($c->id));
            }
        }
    }
}
