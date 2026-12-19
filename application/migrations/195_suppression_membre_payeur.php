<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Migration 195 : suppression du membre payeur
 *
 * Un membre n'est plus jamais rattaché au compte d'un autre membre
 * (doc/design_notes/suppression_membre_payeur_design.md §3). Les colonnes
 * membres.membre_payeur (payeur, depuis la migration 053) et membres.compte
 * (ancien rattachement direct à un compte) sont supprimées.
 *
 * Avant la suppression, chaque rattachement existant est écrit au journal :
 * c'est la seule trace qui en reste.
 *
 * La descente recrée les deux colonnes vides, avec l'index et la clé
 * étrangère du payeur. Les anciens rattachements ne sont récupérables que
 * depuis une sauvegarde.
 *
 * Les comptes et les écritures ne sont pas touchés.
 */
class Migration_Suppression_membre_payeur extends CI_Migration {

    public function up() {
        $this->tracer_rattachements();

        if ($this->contrainte_existe('fk_membres_membre_payeur')) {
            $this->executer('ALTER TABLE `membres`'
                . ' DROP FOREIGN KEY `fk_membres_membre_payeur`');
        }
        if ($this->index_existe('idx_membre_payeur')) {
            $this->executer('ALTER TABLE `membres`'
                . ' DROP INDEX `idx_membre_payeur`');
        }
        foreach (array('membre_payeur', 'compte') as $colonne) {
            if ($this->db->field_exists($colonne, 'membres')) {
                $this->executer("ALTER TABLE `membres` DROP COLUMN `$colonne`");
            }
        }
    }

    public function down() {
        if (!$this->db->field_exists('compte', 'membres')) {
            $this->executer("ALTER TABLE `membres` ADD COLUMN `compte` int(11)"
                . " DEFAULT NULL COMMENT 'Compte pilote' AFTER `photo`");
        }
        if (!$this->db->field_exists('membre_payeur', 'membres')) {
            $this->executer('ALTER TABLE `membres` ADD COLUMN `membre_payeur`'
                . ' varchar(25) DEFAULT NULL AFTER `validation_date`');
        }
        if (!$this->index_existe('idx_membre_payeur')) {
            $this->executer('ALTER TABLE `membres`'
                . ' ADD INDEX `idx_membre_payeur` (`membre_payeur`)');
        }
        if (!$this->contrainte_existe('fk_membres_membre_payeur')) {
            $this->executer('ALTER TABLE `membres`'
                . ' ADD CONSTRAINT `fk_membres_membre_payeur`'
                . ' FOREIGN KEY (`membre_payeur`) REFERENCES `membres` (`mlogin`)'
                . ' ON DELETE SET NULL');
        }
    }

    /**
     * Journal des rattachements à un autre membre ou à un compte, avant leur
     * suppression.
     */
    private function tracer_rattachements() {
        $payeur = $this->db->field_exists('membre_payeur', 'membres');
        $compte = $this->db->field_exists('compte', 'membres');
        if (!$payeur && !$compte) {
            return;
        }
        $conditions = array();
        if ($payeur) {
            $conditions[] = "(membre_payeur IS NOT NULL AND membre_payeur <> '')";
        }
        if ($compte) {
            $conditions[] = '(compte IS NOT NULL AND compte <> 0)';
        }
        $lignes = $this->db->query('SELECT mlogin, actif'
            . ($payeur ? ', membre_payeur' : '')
            . ($compte ? ', compte' : '')
            . ' FROM membres WHERE ' . implode(' OR ', $conditions)
            . ' ORDER BY mlogin')->result_array();
        foreach ($lignes as $l) {
            gvv_info('Migration 195 : rattachement supprimé, membre='
                . $l['mlogin'] . ' actif=' . $l['actif']
                . ($payeur ? ' payeur=' . (string) $l['membre_payeur'] : '')
                . ($compte ? ' compte=' . (string) $l['compte'] : ''));
        }
        gvv_info('Migration 195 : ' . count($lignes)
            . ' rattachement(s) supprimé(s)');
    }

    private function executer($sql) {
        if (!$this->db->query($sql)) {
            throw new RuntimeException('Migration 195 : ' . $sql . ' : '
                . $this->db->_error_message());
        }
    }

    private function contrainte_existe($nom) {
        return $this->db->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS"
            . " WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'membres'"
            . " AND CONSTRAINT_NAME = ?", array($nom))->num_rows() > 0;
    }

    private function index_existe($nom) {
        return $this->db->query("SHOW INDEX FROM `membres` WHERE Key_name = ?",
            array($nom))->num_rows() > 0;
    }
}
