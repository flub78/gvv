<?php

/**
 * @feature Formation
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL tests for migrations 093 and 094 (Lot 2 audit fields on membres, fleet
 * and formation tables).
 *
 * Uses plain TestCase (DDL is not transactional).
 */
class AuditMembresFormationMigrationTest extends TestCase
{
    /** @var CI_DB_driver */
    private $db;

    /** Colonnes de suivi relevées au début du test, remises à la fin */
    private $releve = array();

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;

        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        if (!class_exists('Migration_Audit_membres_flotte')) {
            require_once APPPATH . 'migrations/093_audit_membres_flotte.php';
        }
        if (!class_exists('Migration_Audit_formation')) {
            require_once APPPATH . 'migrations/094_audit_formation.php';
        }
        // Relevé avant toute migration : up() remplit les dates de suivi
        // laissées vides, il ne doit pas modifier les lignes du club testé
        $this->releve = $this->releverSuivi();
    }

    protected function tearDown(): void
    {
        $this->remettreSuivi($this->releve);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function columnExists($table, $column)
    {
        $t = $this->db->escape_str($table);
        $c = $this->db->escape_str($column);
        $row = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME = '$c'"
        )->row_array();
        return isset($row['cnt']) && (int) $row['cnt'] > 0;
    }

    private function runUp093()
    {
        $migration = new Migration_Audit_membres_flotte();
        $migration->up();
    }

    private function runDown093()
    {
        $migration = new Migration_Audit_membres_flotte();
        $migration->down();
    }

    private function runUp094()
    {
        $migration = new Migration_Audit_formation();
        $migration->up();
    }

    private function runDown094()
    {
        $migration = new Migration_Audit_formation();
        $migration->down();
    }

    /** Tables auxquelles les migrations 093 et 094 ajoutent les colonnes de suivi */
    const TABLES_093 = array('membres', 'licences', 'machinesa', 'machinesp',
        'terrains', 'planc', 'pompes');
    const TABLES_094 = array('formation_chapitres', 'formation_evaluations',
        'formation_inscriptions', 'formation_item', 'formation_lecons',
        'formation_progres', 'formation_seances', 'formation_seances_participants',
        'formation_sujets', 'formation_types_seance',
        'formation_autorisations_solo', 'formation_programmes');
    const COLONNES_SUIVI = array('created_by', 'created_at', 'updated_by', 'updated_at');

    /**
     * Relève les valeurs des colonnes de suivi de chaque ligne, par clé
     * primaire : l'annulation des migrations supprime ces colonnes et ce
     * qu'elles contiennent.
     */
    private function releverSuivi()
    {
        $releve = array();
        foreach (array_merge(self::TABLES_093, self::TABLES_094) as $table) {
            if (!$this->db->table_exists($table)) {
                continue;
            }
            $colonnes = array_values(array_filter(self::COLONNES_SUIVI,
                function ($c) use ($table) { return $this->columnExists($table, $c); }));
            $cles = array_column($this->db->query(
                "SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                    AND CONSTRAINT_NAME = 'PRIMARY'", array($table))->result_array(),
                'COLUMN_NAME');
            if (!$colonnes || !$cles) {
                continue;
            }
            $lignes = $this->db->select(implode(", ", array_merge($cles, $colonnes)))
                ->get($table)->result_array();
            $releve[$table] = array('cles' => $cles, 'lignes' => $lignes,
                'places' => $this->placesDesColonnes($table, $colonnes));
        }
        return $releve;
    }

    /**
     * Définition et colonne précédente de chaque colonne de suivi : la
     * migration réappliquée les ajoute en fin de table, elles sont remises à
     * leur place.
     */
    private function placesDesColonnes($table, array $colonnes)
    {
        $create = $this->db->query("SHOW CREATE TABLE `$table`")->row_array();
        $lignes = explode("\n", array_values($create)[1]);
        $places = array();
        $precedente = null;
        foreach ($lignes as $ligne) {
            if (!preg_match('/^\s*`([^`]+)`/', $ligne, $m)) {
                continue;
            }
            if (in_array($m[1], $colonnes, true)) {
                $places[] = array('definition' => rtrim(trim($ligne), ','),
                    'apres' => $precedente);
            }
            $precedente = $m[1];
        }
        return $places;
    }

    /**
     * Réapplique les migrations (colonnes supprimées par un test
     * d'annulation) puis remet les valeurs relevées et la place des
     * colonnes : la base est rendue telle que le test l'a trouvée.
     */
    private function remettreSuivi(array $releve)
    {
        $this->runUp093();
        $this->runUp094();
        foreach ($releve as $table => $r) {
            foreach ($r['places'] as $place) {
                $position = $place['apres'] === null ? 'FIRST' : "AFTER `{$place['apres']}`";
                $this->db->query("ALTER TABLE `$table` MODIFY COLUMN {$place['definition']} $position");
            }
            foreach ($r['lignes'] as $ligne) {
                $cle = array_intersect_key($ligne, array_flip($r['cles']));
                $valeurs = array_diff_key($ligne, $cle);
                $this->db->where($cle)->update($table, $valeurs);
            }
        }
    }

    // -------------------------------------------------------------------------
    // Migration 093 — membres & fleet
    // -------------------------------------------------------------------------

    public function testMigration093AddsAuditColumnsToMembresAndFleet()
    {
        $this->runUp093();

        $tables = array('membres', 'licences', 'machinesa', 'machinesp', 'terrains', 'planc', 'pompes');
        $cols   = array('created_by', 'created_at', 'updated_by', 'updated_at');

        foreach ($tables as $table) {
            foreach ($cols as $col) {
                $this->assertTrue(
                    $this->columnExists($table, $col),
                    "Expected column $col to exist in $table after migration 093"
                );
            }
        }
    }

    public function testMigration093IsIdempotent()
    {
        $this->runUp093();
        // Running up() a second time must not throw or fail
        $this->runUp093();

        $this->assertTrue($this->columnExists('membres', 'created_by'), 'created_by still present after idempotent re-run');
    }

    /**
     * @feature Sauvegarde et migrations
     * Scénario: Annuler l'évolution qui trace les modifications des membres et de la flotte
     *   Étant donné une base où les membres, licences, machines, terrains, comptes et pompes
     *     gardent qui les a créés et modifiés, et quand
     *   Quand cette évolution est annulée
     *   Alors ces informations de suivi disparaissent de ces tables
     *   Et une fois l'évolution réappliquée, chaque ligne retrouve son suivi
     */
    public function testMigration093Rollback()
    {
        $this->runUp093();
        $this->runDown093();

        foreach (self::TABLES_093 as $table) {
            $this->assertFalse(
                $this->columnExists($table, 'created_by'),
                "created_by should be removed from $table after migration 093 rollback"
            );
        }
    }

    // -------------------------------------------------------------------------
    // Migration 094 — formation
    // -------------------------------------------------------------------------

    public function testMigration094AddsAuditColumnsToFormationTables()
    {
        $this->runUp093();
        $this->runUp094();

        $tables = array(
            'formation_chapitres',
            'formation_evaluations',
            'formation_inscriptions',
            'formation_item',
            'formation_lecons',
            'formation_progres',
            'formation_seances',
            'formation_seances_participants',
            'formation_sujets',
            'formation_types_seance',
            'formation_autorisations_solo',
            'formation_programmes',
        );
        $cols = array('created_by', 'created_at', 'updated_by', 'updated_at');

        foreach ($tables as $table) {
            foreach ($cols as $col) {
                $this->assertTrue(
                    $this->columnExists($table, $col),
                    "Expected column $col to exist in $table after migration 094"
                );
            }
        }
    }

    /**
     * Scénario: La mise à jour reprend la date de création des programmes de formation
     *   Étant donné un programme de formation dont on connaît la date de création
     *   Quand l'application est mise à jour
     *   Alors cette date est conservée comme date de création
     */
    public function testMigration094BackfillsFromDateCreation()
    {
        $this->runUp093();
        $this->runUp094();

        $row = $this->db->query(
            "SELECT date_creation, created_at FROM formation_programmes WHERE date_creation IS NOT NULL AND created_at IS NOT NULL LIMIT 1"
        )->row_array();

        if (empty($row)) {
            $this->markTestSkipped('No formation_programmes with date_creation for backfill assertion');
        }

        $this->assertEquals(
            $row['date_creation'],
            $row['created_at'],
            'created_at should match date_creation after backfill in formation_programmes'
        );
    }

    /**
     * @feature Sauvegarde et migrations
     * Scénario: Annuler l'évolution qui trace les modifications de la formation
     *   Étant donné une base où la formation, les membres et la flotte gardent
     *     qui les a créés et modifiés, et quand
     *   Quand les deux évolutions de suivi sont annulées
     *   Alors ces informations de suivi disparaissent
     *   Et une fois les évolutions réappliquées, chaque ligne retrouve son suivi
     */
    public function testMigration094Rollback()
    {
        $this->runUp093();
        $this->runUp094();
        $this->runDown094();
        $this->runDown093();

        $check_tables = array('formation_seances', 'membres', 'pompes');
        foreach ($check_tables as $table) {
            $this->assertFalse(
                $this->columnExists($table, 'created_by'),
                "created_by should not exist in $table after rollback"
            );
        }
    }
}

