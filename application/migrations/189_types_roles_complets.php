<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 189 : rôles complets dans le schéma initial
 *
 * Le schéma initial (install/gvv_init.sql) a été construit à partir d'une
 * base déjà au-delà des migrations 042, 073, 082, 084 et 091 : un club neuf
 * n'avait ni les rôles instructeur, mecano, rp, gestion_vd, pilote_vd,
 * backup_db et pilote_rem, ni la portée, l'ordre d'affichage et la clé de
 * traduction des rôles de base.
 *
 * Un rôle ajouté reçoit l'identifiant qu'il a en production quand celui-ci
 * est libre : du code désigne encore certains rôles par leur numéro
 * (instructeur = 11, pilote_rem = 17).
 *
 * Les rôles sont retrouvés par leur nom : un rôle présent n'est pas modifié,
 * sauf ses métadonnées encore vides (clé de traduction absente). Dans un club
 * déjà à jour, la migration ne change donc rien.
 */
class Migration_Types_roles_complets extends CI_Migration {

    /**
     * nom => description, portée, ordre d'affichage, clé de traduction,
     * identifiant en production
     * (valeurs des migrations d'origine, telles qu'en production)
     */
    public static function roles() {
        return array(
            'club-admin'      => array('capacity to access all data and change everything', 'global', 10, 'role_club_admin', 10),
            'backup_db'       => array('Sauvegarde et restauration', 'global', 15, 'role_backup_db', 16),
            'super-tresorier' => array('Capacity to see an edit financial data for all sections', 'global', 20, 'role_super_tresorier', 9),
            'bureau'          => array('capacity to see all data for a section including personnal financial data', 'section', 30, 'role_bureau', 7),
            'tresorier'       => array('Capacity to edit financial data for one section', 'section', 40, 'role_tresorier', 8),
            'ca'              => array('capacity to see all data for a section including global financial data', 'section', 50, 'role_ca', 6),
            'planchiste'      => array('Authorization to create, modify and delete flight data', 'section', 60, 'role_planchiste', 5),
            'auto_planchiste' => array('Capacity to create, modify and delete the user own data', 'section', 70, 'role_auto_planchiste', 2),
            'user'            => array('Capacity to login and see user data', 'section', 80, 'role_user', 1),
            'rp'              => array('Responsable pédagogique', 'section', 90, 'role_rp', 13),
            'gestion_vd'      => array('Gestion des vols de découverte', 'section', 95, 'role_gestion_vd', 14),
            'pilote_vd'       => array('Pilote vols de découverte', 'section', 96, 'role_pilote_vd', 15),
            'pilote_rem'      => array('Pilote remorqueur', 'section', 97, 'role_pilote_rem', 17),
            'instructeur'     => array('Instructeur', 'section', 100, 'role_instructor', 11),
            'mecano'          => array('Mécanicien', 'section', 100, 'role_mecano', 12),
        );
    }

    public function up() {
        foreach (self::roles() as $nom => $r) {
            list($description, $portee, $ordre, $cle, $id) = $r;
            $existe = $this->db->query('SELECT id FROM types_roles WHERE nom = ?', array($nom))->num_rows() > 0;
            if (!$existe) {
                $libre = $this->db->query('SELECT id FROM types_roles WHERE id = ?', array($id))->num_rows() == 0;
                $this->db->query(
                    'INSERT INTO types_roles (id, nom, description, scope, is_system_role, display_order, translation_key)
                     VALUES (?, ?, ?, ?, 1, ?, ?)',
                    array($libre ? $id : null, $nom, $description, $portee, $ordre, $cle));
            } else {
                $this->db->query(
                    'UPDATE types_roles SET scope = ?, is_system_role = 1, display_order = ?, translation_key = ?
                     WHERE nom = ? AND translation_key IS NULL',
                    array($portee, $ordre, $cle, $nom));
            }
        }
        log_message('info', 'Migration 189: rôles complétés');
    }

    /**
     * Rien à défaire : dans un club existant, les rôles étaient déjà là (et
     * peuvent être attribués) ; les retirer casserait les droits des membres.
     */
    public function down() {
        log_message('info', 'Migration 189: descente sans effet');
    }
}
