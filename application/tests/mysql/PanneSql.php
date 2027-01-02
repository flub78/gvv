<?php

/**
 * Panne provoquée à une étape choisie d'une opération, et vraie connexion.
 *
 * La panne est un déclencheur SQL temporaire, qui refuse les seules lignes
 * désignées par le test : le code livré ne contient aucun point d'entrée de
 * test. Le test appelle reparer() dans son tearDown().
 *
 * vraie_base() remplace la base simulée des tests, qui gère les transactions
 * imbriquées autrement que CodeIgniter.
 */
trait PanneSql
{
    private $pannes = array();
    private $base_simulee = null;

    /**
     * @param string $moment 'INSERT' ou 'UPDATE'
     * @param string $condition sur NEW (et OLD), propre aux données du test
     */
    private function provoquer_panne($table, $moment, $condition)
    {
        $nom = 'phpunit_panne_' . count($this->pannes) . '_' . getmypid();
        $this->pannes[] = $nom;
        $this->sql_direct("CREATE TRIGGER `$nom` BEFORE $moment ON `$table`"
            . " FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE"
            . " '45000' SET MESSAGE_TEXT = 'panne PHPUnit'; END IF; END");
    }

    /** À appeler à la fin du test, même en cas d'échec */
    private function reparer()
    {
        if ($this->base_simulee) {
            get_instance()->db->close();
            get_instance()->db = $this->base_simulee;
            $this->base_simulee = null;
        }
        $this->supprimer_pannes();
    }

    private function supprimer_pannes()
    {
        foreach ($this->pannes as $nom) {
            $this->sql_direct("DROP TRIGGER IF EXISTS `$nom`");
        }
        $this->pannes = array();
    }

    /** Une connexion à part : créer un déclencheur valide la transaction */
    private function sql_direct($sql)
    {
        $c = gvv_test_app_db_config();
        $m = new mysqli($c['hostname'], $c['username'], $c['password'],
            $c['database']);
        $m->query($sql);
        if ($m->error) {
            throw new RuntimeException($m->error);
        }
        $m->close();
    }

    /** Les modèles utilisent le vrai pilote jusqu'à reparer() */
    private function vraie_base()
    {
        require_once BASEPATH . 'database/DB.php';
        $CI = get_instance();
        $this->base_simulee = $CI->db;
        $params = array_merge(gvv_test_app_db_config(),
            array('pconnect' => FALSE, 'db_debug' => FALSE));
        $vraie = DB($params, TRUE);
        $CI->db = $vraie;
        return $vraie;
    }

    /** Texte affiché à un utilisateur francophone */
    private function texte_francais($fichier, $cle)
    {
        $lang = array();
        include APPPATH . "language/french/{$fichier}_lang.php";
        return $lang[$cle];
    }
}
