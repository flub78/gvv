<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 194 : pages statiques
 *
 * Crée les tables des pages statiques (doc/design_notes/pages_statiques_design.md
 * §2) et reprend chaque procédure en page : markdown lu dans son fichier,
 * images copiées dans uploads/pages/<id>/, brouillon réservé à l'administrateur
 * du club (§8).
 *
 * La reprise peut être rejouée : une procédure déjà reprise (page de même
 * procedure_id) est ignorée. La table procedures et ses fichiers ne sont pas
 * touchés ; ils seront supprimés au retrait du module (lot 7).
 *
 * La descente supprime les tables des pages. Les images copiées restent sur
 * le disque : la descente ne supprime aucun fichier.
 *
 * Autonome : n'utilise aucun modèle ni aucune bibliothèque du module, qui
 * évolueront après elle.
 */
class Migration_Pages_statiques extends CI_Migration {

    /** Types d'image repris (constantes IMAGETYPE_*) */
    const TYPES_IMAGE = array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF,
        IMAGETYPE_WEBP);

    public function up() {
        $this->db->query("CREATE TABLE IF NOT EXISTS `pages` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `slug` varchar(100) NOT NULL COMMENT 'Adresse de la page : pages/<slug>',
              `titre` varchar(255) NOT NULL,
              `markdown` mediumtext DEFAULT NULL,
              `etat` enum('brouillon','publiee') NOT NULL DEFAULT 'brouillon',
              `acces` enum('public','connectes','roles') NOT NULL DEFAULT 'roles',
              `procedure_id` bigint(20) unsigned DEFAULT NULL COMMENT 'Procédure reprise, pour rediriger ses anciennes adresses',
              `created_at` datetime DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `created_by` varchar(50) DEFAULT NULL,
              `updated_by` varchar(50) DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_pages_slug` (`slug`),
              KEY `idx_pages_procedure` (`procedure_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
              COMMENT='Pages statiques en markdown'");

        $this->db->query("CREATE TABLE IF NOT EXISTS `pages_roles` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `page_id` int(11) NOT NULL,
              `role` varchar(64) NOT NULL COMMENT 'types_roles.nom',
              `created_at` datetime DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `created_by` varchar(50) DEFAULT NULL,
              `updated_by` varchar(50) DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_pages_roles` (`page_id`, `role`),
              CONSTRAINT `fk_pages_roles_page` FOREIGN KEY (`page_id`)
                REFERENCES `pages` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
              COMMENT='Rôles ayant accès à une page réservée'");

        $this->db->query("CREATE TABLE IF NOT EXISTS `pages_emplacements` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `page_id` int(11) NOT NULL,
              `type` enum('menu','tableau_de_bord') NOT NULL,
              `menu` varchar(50) DEFAULT NULL COMMENT 'Clé du menu (type menu)',
              `tableau_de_bord` varchar(50) DEFAULT NULL COMMENT 'Tableau de bord : user, flights… (type tableau_de_bord)',
              `rubrique` varchar(100) DEFAULT NULL COMMENT 'Sous-titre du tableau de bord, NULL = non catégorisé',
              `libelle` varchar(100) NOT NULL,
              `icone` varchar(50) DEFAULT NULL COMMENT 'Classe Font Awesome, ex. fa-book',
              `couleur` varchar(20) DEFAULT NULL COMMENT 'Classe Bootstrap text-*',
              `ordre` int(11) NOT NULL DEFAULT 0,
              `created_at` datetime DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `created_by` varchar(50) DEFAULT NULL,
              `updated_by` varchar(50) DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_pages_emplacements_page` (`page_id`),
              KEY `idx_pages_emplacements_menu` (`type`, `menu`),
              KEY `idx_pages_emplacements_tdb` (`type`, `tableau_de_bord`),
              CONSTRAINT `fk_pages_emplacements_page` FOREIGN KEY (`page_id`)
                REFERENCES `pages` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
              COMMENT='Entrées de menu et cartes de tableau de bord des pages'");

        $this->reprendre_procedures();
        return TRUE;
    }

    public function down() {
        $this->db->query("DROP TABLE IF EXISTS `pages_emplacements`");
        $this->db->query("DROP TABLE IF EXISTS `pages_roles`");
        $this->db->query("DROP TABLE IF EXISTS `pages`");
        return TRUE;
    }

    /**
     * Une page par procédure non encore reprise.
     */
    private function reprendre_procedures() {
        if (!$this->db->table_exists('procedures')) {
            return;
        }
        $this->load->helper('gvv_paths');
        $procedures = $this->db->order_by('id')->get('procedures')->result_array();
        // Le markdown peut contenir des caractères sur 4 octets (emoji) que
        // la connexion utf8 de GVV refuse : utf8mb4 le temps de la reprise.
        $avant = $this->db->query('SELECT @@character_set_client AS cs')
            ->row()->cs;
        $this->db->query('SET NAMES utf8mb4');
        try {
            foreach ($procedures as $procedure) {
                $deja = $this->db->where('procedure_id', $procedure['id'])
                    ->count_all_results('pages');
                if ($deja) {
                    continue;
                }
                $this->reprendre($procedure);
            }
        } finally {
            $this->db->query('SET NAMES ' . $avant);
        }
    }

    private function reprendre(array $procedure) {
        $nom = $procedure['name'];
        $source = rtrim(gvv_upload_path('procedures/' . $nom), '/');
        $fichier_md = $source . '/procedure_' . $nom . '.md';
        $markdown = is_file($fichier_md) ? file_get_contents($fichier_md) : '';

        $now = date('Y-m-d H:i:s');
        $this->inserer('pages', array(
            'slug'         => $this->slug_libre($nom),
            'titre'        => $procedure['title'],
            'markdown'     => $markdown,
            'etat'         => 'brouillon',
            'acces'        => 'roles',
            'procedure_id' => $procedure['id'],
            'created_at'   => $now,
            'updated_at'   => $now,
            'created_by'   => $procedure['created_by'],
            'updated_by'   => $procedure['created_by'],
        ));
        $page_id = $this->db->insert_id();
        $this->inserer('pages_roles', array(
            'page_id'    => $page_id,
            'role'       => 'club-admin',
            'created_at' => $now,
            'updated_at' => $now,
        ));

        $this->copier_images($source, $page_id, basename($fichier_md));
    }

    /**
     * Insère une ligne ; un échec arrête la migration avec le message de
     * la base, au lieu de laisser une reprise incomplète passer inaperçue.
     */
    private function inserer($table, array $ligne) {
        if (!$this->db->insert($table, $ligne)) {
            throw new RuntimeException("Migration 194 : insertion dans $table"
                . ' impossible : ' . $this->db->_error_message());
        }
    }

    /**
     * Copie les images de la procédure ; les autres fichiers sont signalés
     * au journal (ils restent dans le répertoire de la procédure).
     */
    private function copier_images($source, $page_id, $fichier_md) {
        if (!is_dir($source)) {
            return;
        }
        $cible = rtrim(gvv_upload_path('pages/' . $page_id), '/');
        foreach (scandir($source) as $nom) {
            $chemin = $source . '/' . $nom;
            if ($nom === $fichier_md || !is_file($chemin)) {
                continue;
            }
            $info = @getimagesize($chemin);
            if (!$info || !in_array($info[2], self::TYPES_IMAGE, TRUE)) {
                if (function_exists('gvv_info')) {
                    gvv_info("Migration 194 : $chemin n'est pas une image,"
                        . " non repris dans la page $page_id");
                }
                continue;
            }
            if (!is_dir($cible) && !mkdir($cible, 0770, TRUE)) {
                throw new RuntimeException("Migration 194 : création de $cible impossible");
            }
            if (!copy($chemin, $cible . '/' . $nom)) {
                throw new RuntimeException("Migration 194 : copie de $chemin impossible");
            }
        }
    }

    /**
     * Slug dérivé du nom de la procédure, rendu unique.
     */
    private function slug_libre($nom) {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $nom), '-'));
        if ($base === '') {
            $base = 'page';
        }
        $slug = $base;
        $suffixe = 2;
        while ($this->db->where('slug', $slug)->count_all_results('pages')) {
            $slug = $base . '-' . $suffixe++;
        }
        return $slug;
    }
}
