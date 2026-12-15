<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 193 : les colonnes qui désignent une section acceptent tout
 * identifiant de section.
 *
 * Elles étaient en TINYINT (127 au plus), alors que sections.id est un
 * INT : une section créée après l'identifiant 127 ne pouvait recevoir ni
 * compte, ni écriture, ni vol, ni produit. Seul le type change ; la
 * nullabilité, la valeur par défaut et le commentaire de chaque colonne sont
 * repris tels qu'ils sont dans la base.
 *
 * Le retour en arrière est refusé si une colonne contient un identifiant de
 * section qui ne tiendrait plus dans l'ancien type.
 */
class Migration_Sections_au_dela_de_127 extends CI_Migration {

    /** Colonne => type d'origine */
    const COLONNES = array(
        'achats.club'          => 'TINYINT(1)',
        'attachments.club'     => 'TINYINT(4)',
        'clotures.section'     => 'TINYINT(1)',
        'comptes.club'         => 'TINYINT(1)',
        'configuration.club'   => 'TINYINT(1)',
        'ecritures.club'       => 'TINYINT(1)',
        'machinesa.club'       => 'TINYINT(1)',
        'machinesp.club'       => 'TINYINT(1)',
        'produits.club'        => 'TINYINT(1)',
        'tickets.club'         => 'TINYINT(4)',
        'volsa.club'           => 'TINYINT(1)',
        'volsp.club'           => 'TINYINT(1)',
        'vols_decouverte.club' => 'TINYINT(1)',
    );

    public function up() {
        foreach (array_keys(self::COLONNES) as $colonne) {
            if (!$this->modifier($colonne, 'INT(11)')) {
                return FALSE;
            }
        }
        log_message('info', 'Migration 193: colonnes de section en INT');
        return TRUE;
    }

    public function down() {
        foreach (array_keys(self::COLONNES) as $colonne) {
            list($table, $champ) = explode('.', $colonne);
            if (!$this->db->table_exists($table)) {
                continue;
            }
            $trop_grand = $this->db->query(
                "SELECT COUNT(*) AS n FROM `$table` WHERE `$champ` > 127")
                ->row()->n;
            if ($trop_grand > 0) {
                log_message('error', "Migration 193: retour impossible, $colonne"
                    . " contient des sections au-delà de 127");
                return FALSE;
            }
        }
        foreach (self::COLONNES as $colonne => $type) {
            if (!$this->modifier($colonne, $type)) {
                return FALSE;
            }
        }
        log_message('info', 'Migration 193: colonnes de section remises en TINYINT');
        return TRUE;
    }

    /** Change le type d'une colonne en gardant le reste de sa définition */
    private function modifier($colonne, $type) {
        list($table, $champ) = explode('.', $colonne);
        $def = $this->db->query(
            "SELECT IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                AND COLUMN_NAME = ?", array($table, $champ))->row_array();
        if (!$def) {
            return TRUE; // table ou colonne absente de cette installation
        }
        $sql = "ALTER TABLE `$table` MODIFY `$champ` $type";
        $sql .= $def['IS_NULLABLE'] === 'YES' ? ' NULL' : ' NOT NULL';
        if ($def['COLUMN_DEFAULT'] !== null && $def['COLUMN_DEFAULT'] !== 'NULL') {
            $sql .= ' DEFAULT ' . $this->db->escape(trim($def['COLUMN_DEFAULT'], "'"));
        } elseif ($def['IS_NULLABLE'] === 'YES') {
            $sql .= ' DEFAULT NULL';
        }
        if ($def['COLUMN_COMMENT'] !== '') {
            $sql .= ' COMMENT ' . $this->db->escape($def['COLUMN_COMMENT']);
        }
        if (!$this->db->query($sql)) {
            log_message('error', "Migration 193: $colonne : "
                . $this->db->_error_message());
            return FALSE;
        }
        return TRUE;
    }
}
