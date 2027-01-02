<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Numéros de membre : termine le travail de la migration 108.
 *
 * La 108 ne numérotait que les membres sans numéro. Là où plusieurs membres
 * avaient le numéro 0, la clé unique puis l'AUTO_INCREMENT échouaient sans
 * message. Les membres sans numéro ou à 0 sont numérotés à la suite du plus
 * grand ; un numéro déjà attribué n'est jamais modifié.
 */
class Migration_Numeros_membre extends CI_Migration {

    const A_NUMEROTER = '(mnumero IS NULL OR mnumero = 0)';

    public function up()
    {
        // Avant toute modification : rien n'est changé en cas de refus
        $this->refuser_doublons();

        $max = (int) $this->executer('SELECT COALESCE(MAX(mnumero), 0) AS n
            FROM membres')->row()->n;
        $membres = $this->executer('SELECT mlogin FROM membres
            WHERE ' . self::A_NUMEROTER . ' ORDER BY mlogin')->result_array();
        foreach ($membres as $membre) {
            $this->executer('UPDATE membres SET mnumero = ' . ++$max
                . ' WHERE mlogin = ' . $this->db->escape($membre['mlogin'])
                . ' AND ' . self::A_NUMEROTER);
        }

        $cle = $this->executer("SHOW INDEX FROM membres
            WHERE Column_name = 'mnumero' AND Non_unique = 0");
        $ajout = $cle->num_rows() > 0 ? ''
            : 'ADD UNIQUE KEY uk_membres_mnumero (mnumero), ';
        $this->executer("ALTER TABLE membres $ajout
            MODIFY COLUMN mnumero INT UNSIGNED NOT NULL AUTO_INCREMENT
            COMMENT 'Numéro de membre pour impression carte'");
        return TRUE;
    }

    /** Le niveau 108 prévoit déjà ce schéma : rien à défaire */
    public function down()
    {
        return TRUE;
    }

    /** Un même numéro porté par deux membres se corrige à la main */
    private function refuser_doublons()
    {
        $doublons = $this->executer("SELECT mnumero,
                GROUP_CONCAT(mlogin ORDER BY mlogin SEPARATOR ', ') AS logins
            FROM membres WHERE mnumero > 0
            GROUP BY mnumero HAVING COUNT(*) > 1")->result_array();
        if (!$doublons) {
            return;
        }
        $liste = array();
        foreach ($doublons as $d) {
            $liste[] = $d['mnumero'] . ' (' . $d['logins'] . ')';
        }
        $this->arreter('numéros portés par plusieurs membres, à corriger'
            . ' avant la mise à jour : ' . implode(' ; ', $liste));
    }

    /** Une erreur de la base arrête la migration avec son message */
    private function executer($sql)
    {
        $resultat = $this->db->query($sql);
        if (!$resultat) {
            $this->arreter($this->db->_error_message());
        }
        return $resultat;
    }

    private function arreter($raison)
    {
        $message = 'Migration 209 : ' . $raison;
        gvv_error($message);
        throw new RuntimeException($message);
    }
}
