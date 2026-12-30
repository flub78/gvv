<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 204 : types de vol gérés depuis l'interface
 *
 * Les types quittent config/program.php pour une table. Ils sont repris de
 * la configuration du club avec leur numéro : les vols existants gardent
 * leur type sans être modifiés. Un numéro porté par un vol mais absent de
 * la configuration est repris inactif, pour que ce vol reste lisible.
 *
 * Voir doc/design_notes/configuration_facturation_design.md (§3.4)
 */
class Migration_Types_vol extends CI_Migration {

    public function up()
    {
        $this->executer("CREATE TABLE `types_vol` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `domaine` varchar(16) NOT NULL COMMENT 'avion ou planeur',
            `numero` tinyint(4) NOT NULL
                COMMENT 'Valeur enregistrée dans les vols, immuable',
            `nom` varchar(64) NOT NULL,
            `abrege` varchar(10) NOT NULL COMMENT 'Nom dans les tableaux',
            `actif` tinyint(1) NOT NULL DEFAULT 1
                COMMENT 'Proposé à la saisie d''un vol',
            `created_by` varchar(25) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_by` varchar(25) DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_types_vol_numero` (`domaine`, `numero`),
            UNIQUE KEY `uk_types_vol_nom` (`domaine`, `nom`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            COLLATE=utf8mb4_general_ci");

        foreach (array('avion' => array('volsa', 'vacategorie'),
            'planeur' => array('volsp', 'vpcategorie'))
            as $domaine => $vols) {
            $this->reprendre($domaine, $vols[0], $vols[1]);
        }
    }

    public function down()
    {
        $this->executer('DROP TABLE `types_vol`');
    }

    private function reprendre($domaine, $table, $colonne)
    {
        $noms = $this->liste("categories_vol_$domaine");
        $abreges = $this->liste("categories_vol_{$domaine}_short");
        $inactifs = array();
        if ($domaine === 'avion' && !isset($noms[8])) {
            // Plus proposée à la saisie, mais encore facturée
            $inactifs[8] = array('Remise en vol', 'REV');
        }
        $portes = $this->db->query("SELECT DISTINCT `$colonne` AS numero
            FROM `$table`")->result_array();
        foreach (array_column($portes, 'numero') as $numero) {
            if (!isset($noms[$numero]) && !isset($inactifs[$numero])) {
                $inactifs[$numero] = array("Type $numero", "T$numero");
            }
        }
        foreach ($noms as $numero => $nom) {
            $this->inserer($domaine, $numero, $nom,
                isset($abreges[$numero]) ? $abreges[$numero] : $nom, 1);
        }
        foreach ($inactifs as $numero => $textes) {
            $this->inserer($domaine, $numero, $textes[0], $textes[1], 0);
        }
    }

    /**
     * Liste du fichier de configuration, même si la base de l'instance a
     * déjà fourni la sienne (construction du schéma initial)
     */
    private function liste($nom)
    {
        $fichier = $this->config->item($nom . '_fichier');
        return (array) ($fichier ? $fichier : $this->config->item($nom));
    }

    private function inserer($domaine, $numero, $nom, $abrege, $actif)
    {
        $nom = mb_substr($nom, 0, 64, 'UTF-8');
        $pris = $this->db->where('domaine', $domaine)->where('nom', $nom)
            ->count_all_results('types_vol');
        $this->executer('INSERT INTO types_vol (domaine, numero, nom,
            abrege, actif, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            array($domaine, $numero,
                $pris ? mb_substr($nom, 0, 58, 'UTF-8') . " ($numero)" : $nom,
                mb_substr($abrege, 0, 10, 'UTF-8'), $actif));
    }

    private function executer($sql, $valeurs = FALSE)
    {
        if (!$this->db->query($sql, $valeurs)) {
            throw new RuntimeException('Migration 204 : '
                . $this->db->_error_message());
        }
    }
}
