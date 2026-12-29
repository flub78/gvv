<?php

/**
 * @feature Alarmes et notifications
 */

use PHPUnit\Framework\TestCase;

/**
 * Migration 177 : tables des alarmes, rôle élève, documents obligatoires par
 * rôle, catalogue initial.
 *
 * L'aller-retour down()/up() supprime les tables : il n'est exécuté que si
 * aucune donnée d'alarme réelle n'existe (abonnements, réglages, historique,
 * élèves), pour ne jamais détruire de données.
 *
 * @see application/migrations/177_alarmes_lot1.php
 */
class AlarmesLot1MigrationTest extends TestCase
{
    /** @var RealDatabase */
    private $db;

    protected function setUp(): void
    {
        $CI = &get_instance();
        $this->db = $CI->db;

        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/177_alarmes_lot1.php';
    }

    private function up()
    {
        $migration = new Migration_Alarmes_lot1();
        $this->assertTrue($migration->up(), 'Migration 177 up() doit réussir');
    }

    private function countSql($sql)
    {
        $row = $this->db->query($sql)->row_array();
        return (int) array_shift($row);
    }

    private function eleveRoleId()
    {
        return $this->countSql("SELECT COALESCE(MAX(id), 0) FROM types_roles WHERE nom = 'eleve'");
    }

    public function testUpCreatesTablesRoleAndColumn()
    {
        $this->up();

        foreach (array('alarm_definitions', 'alarm_subscriptions', 'alarm_subscription_optouts',
                       'alarm_member_settings', 'notification_history') as $table) {
            $this->assertTrue($this->db->table_exists($table), "Table $table");
        }
        $this->assertGreaterThan(0, $this->eleveRoleId(), 'Rôle eleve');
        $this->assertTrue($this->db->field_exists('required_role_id', 'document_types'));
        $this->assertTrue($this->db->field_exists('alarm_enabled', 'document_types'));
    }

    /**
     * Scénario: Les types de documents existants peuvent avoir des alarmes
     *   Étant donné des types de documents créés avant l'arrivée des alarmes
     *   Quand l'application est mise à jour
     *   Alors les alarmes sont permises pour chacun d'eux
     */
    public function testExistingDocumentTypesAllowAlarms()
    {
        $this->up();

        $this->assertEquals(0, $this->countSql("SELECT COUNT(*) FROM document_types WHERE alarm_enabled IS NULL"));
        $column = $this->db->query("SHOW COLUMNS FROM document_types LIKE 'alarm_enabled'")->row_array();
        $this->assertEquals('1', $column['Default'], 'Alarmes possibles par défaut');
    }

    /**
     * Scénario: Refaire la mise à jour des alarmes ne crée pas de doublon
     *   Étant donné une application où les alarmes sont déjà installées
     *   Quand la même mise à jour est appliquée de nouveau
     *   Alors le nombre d'alarmes est inchangé
     *   Et le rôle d'élève n'existe qu'une fois
     */
    public function testUpIsIdempotent()
    {
        $this->up();
        $definitions = $this->countSql("SELECT COUNT(*) FROM alarm_definitions");
        $roles = $this->countSql("SELECT COUNT(*) FROM types_roles WHERE nom = 'eleve'");

        $this->up();

        $this->assertEquals($definitions, $this->countSql("SELECT COUNT(*) FROM alarm_definitions"));
        $this->assertEquals(1, $roles);
        $this->assertEquals(1, $this->countSql("SELECT COUNT(*) FROM types_roles WHERE nom = 'eleve'"));
    }

    /**
     * Scénario: Chaque type de document qui expire reçoit une alarme à la mise à jour
     *   Étant donné des types de documents qui ont une date d'expiration
     *   Quand l'application est mise à jour
     *   Alors chacun a une alarme et une seule
     *   Et personne n'est abonné d'office
     */
    public function testCatalogueCoversExpiringDocumentTypes()
    {
        $subscriptions = $this->db->table_exists('alarm_subscriptions')
            ? $this->countSql("SELECT COUNT(*) FROM alarm_subscriptions") : 0;
        $this->up();

        $types = $this->db->query(
            "SELECT id, scope FROM document_types WHERE active = 1 AND has_expiration = 1 AND alarm_enabled = 1"
        )->result_array();
        foreach ($types as $type) {
            $this->assertEquals(1, $this->countSql(
                "SELECT COUNT(*) FROM alarm_definitions WHERE code = 'document_{$type['id']}'"
            ), "Une alarme pour le type {$type['id']}");
        }
        $this->assertEquals(1, $this->countSql(
            "SELECT COUNT(*) FROM alarm_definitions WHERE source = 'missing_document'"
        ), 'Une alarme pour les documents manquants');
        $medical = $this->countSql("SELECT COALESCE(MAX(id), 0) FROM document_types WHERE code = 'medical' AND scope = 'pilot'");
        if ($medical) {
            $this->assertEquals($this->eleveRoleId(), $this->countSql(
                "SELECT target_role_id FROM alarm_definitions WHERE code = 'document_{$medical}_eleve'"
            ), 'Visites médicales des élèves');
        }
        $this->assertEquals($subscriptions, $this->countSql("SELECT COUNT(*) FROM alarm_subscriptions"),
            'Aucun abonnement créé par la migration');
    }

    /**
     * Scénario: La visite médicale n'est obligatoire que pour les élèves
     *   Étant donné les types de documents demandés aux pilotes
     *   Quand l'application est mise à jour
     *   Alors la visite médicale est obligatoire pour les élèves seulement
     */
    public function testMedicalRequiredForStudentsOnly()
    {
        $this->up();

        $medical = $this->db->query(
            "SELECT required, required_role_id FROM document_types WHERE code = 'medical' AND scope = 'pilot' LIMIT 1"
        )->row_array();
        if (!$medical) {
            $this->markTestSkipped('Pas de type de document medical');
        }
        $this->assertEquals(1, (int) $medical['required'], 'La visite médicale est obligatoire');
        $this->assertEquals($this->eleveRoleId(), (int) $medical['required_role_id'], 'Pour les élèves seulement');
    }

    /**
     * Scénario: Retirer puis remettre les alarmes conserve les réglages des documents
     *   Étant donné une application où personne n'utilise encore les alarmes
     *   Quand on retire la mise à jour puis on l'applique de nouveau
     *   Alors les types de documents gardent les mêmes réglages qu'avant
     *   Et la liste des alarmes est la même qu'avant
     */
    public function testDownUpRoundtrip()
    {
        $this->up();

        $dismissals = $this->db->table_exists('alarm_dismissals')
            ? $this->countSql("SELECT COUNT(*) FROM alarm_dismissals") : 0;
        $user_data = $this->countSql("SELECT COUNT(*) FROM alarm_subscriptions")
            + $this->countSql("SELECT COUNT(*) FROM alarm_member_settings")
            + $this->countSql("SELECT COUNT(*) FROM notification_history")
            + $dismissals
            + $this->countSql("SELECT COUNT(*) FROM user_roles_per_section WHERE types_roles_id = " . $this->eleveRoleId());
        if ($user_data > 0) {
            $this->markTestSkipped('Des données d\'alarme réelles existent : aller-retour down/up non exécuté');
        }

        $types_before = $this->db->query(
            "SELECT id, required FROM document_types ORDER BY id"
        )->result_array();
        // Sauvegarde pour restauration à l'identique : catalogue complet (y compris
        // les alarmes des lots suivants, dans la même table), colonnes ajoutées à
        // document_types et rôle élève, recréé par up() avec un autre identifiant
        $eleve = $this->db->get_where('types_roles', array('nom' => 'eleve'))->row_array();
        $definitions = $this->db->order_by('id')->get('alarm_definitions')->result_array();
        $type_columns = $this->db->query(
            "SELECT id, alarm_enabled, required_role_id FROM document_types ORDER BY id"
        )->result_array();

        // Les désactivations (migration 180) dépendent du catalogue : une
        // descente de version les retire d'abord, et les remet après
        require_once APPPATH . 'migrations/180_alarmes_lot4.php';
        $lot4 = new Migration_Alarmes_lot4();
        $migration = new Migration_Alarmes_lot1();
        try {
            $this->assertTrue($lot4->down(), 'Migration 180 down() doit réussir');
            $this->assertTrue($migration->down(), 'Migration 177 down() doit réussir');
            $this->assertFalse($this->db->table_exists('alarm_definitions'));
            $this->assertFalse($this->db->field_exists('required_role_id', 'document_types'));
            $this->assertFalse($this->db->field_exists('alarm_enabled', 'document_types'));
            $this->assertEquals(0, $this->eleveRoleId());
        } finally {
            $this->up();
            $this->restore($definitions, $type_columns, $eleve);
            $this->assertTrue($lot4->up(), 'Migration 180 up() doit réussir');
        }

        $this->assertEquals($types_before, $this->db->query(
            "SELECT id, required FROM document_types ORDER BY id"
        )->result_array(), 'document_types identique après down/up');
        $this->assertEquals($type_columns, $this->db->query(
            "SELECT id, alarm_enabled, required_role_id FROM document_types ORDER BY id"
        )->result_array(), 'alarm_enabled et required_role_id restaurés');
        $this->assertEquals($definitions,
            $this->db->order_by('id')->get('alarm_definitions')->result_array(),
            'catalogue des alarmes restauré à l\'identique');
        $this->assertEquals($eleve,
            $this->db->get_where('types_roles', array('nom' => 'eleve'))->row_array(),
            'rôle élève restauré avec son identifiant');
    }

    /**
     * Restaure le rôle élève avec son identifiant, le catalogue avec ses
     * identifiants et les colonnes de document_types. Le catalogue recréé
     * par up() et le rôle de document qu'il référence sont retirés d'abord :
     * l'identifiant du rôle ne peut changer tant qu'il est référencé.
     */
    private function restore($definitions, $type_columns, $eleve)
    {
        $this->db->query("DELETE FROM alarm_definitions");
        $this->db->query("UPDATE document_types SET required_role_id = NULL");
        if ($eleve) {
            $this->db->where('nom', 'eleve')->update('types_roles', $eleve);
        }
        foreach ($definitions as $row) {
            $this->db->insert('alarm_definitions', $row);
        }
        foreach ($type_columns as $row) {
            $this->db->where('id', $row['id'])->update('document_types', array(
                'alarm_enabled' => $row['alarm_enabled'],
                'required_role_id' => $row['required_role_id']));
        }
    }

}
