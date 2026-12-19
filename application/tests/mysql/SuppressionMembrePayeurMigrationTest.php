<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Membres
 *
 * Migration 195 : suppression du membre payeur et de l'ancien rattachement
 * d'un membre à un compte.
 *
 * Le test redescend la migration, ce qui recrée les colonnes vides (la base
 * est au niveau 195 : elles n'existent pas et ne contiennent donc rien à
 * perdre), y place des rattachements entre membres qu'il crée lui-même, puis
 * remonte la migration. Il laisse toujours la base remontée et supprime ses
 * membres et ses comptes.
 *
 * Sur une base non migrée (colonnes encore présentes, peut-être remplies de
 * rattachements réels), le test s'arrête sans rien toucher : il ne doit pas
 * appliquer la migration à la place de l'administrateur.
 */
class SuppressionMembrePayeurMigrationTest extends TestCase
{
    private $CI;
    private $db;
    private $migration;
    private $membres = array();
    private $comptes = array();
    /** Base au niveau 195 au début du test : seul cas où le test agit */
    private $base_migree = false;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->db = $this->CI->db;
        if (!class_exists('CI_Migration')) {
            require_once BASEPATH . 'libraries/Migration.php';
        }
        require_once APPPATH . 'migrations/195_suppression_membre_payeur.php';
        $this->migration = new Migration_Suppression_membre_payeur();

        if ($this->db->field_exists('membre_payeur', 'membres')
            || $this->db->field_exists('compte', 'membres')) {
            $this->markTestSkipped('Base non migrée au niveau 195 :'
                . ' le test ne touche pas aux rattachements existants');
        }
        $this->base_migree = true;
    }

    protected function tearDown(): void
    {
        if (!$this->base_migree) {
            return;
        }
        // Base remise au niveau 195 : les colonnes, recréées vides par la
        // descente, ne contiennent que les rattachements du test.
        if ($this->db->field_exists('membre_payeur', 'membres')
            || $this->db->field_exists('compte', 'membres')) {
            $this->migration->up();
        }
        foreach ($this->comptes as $id) {
            $this->db->where('id', $id)->delete('comptes');
        }
        foreach (array_reverse($this->membres) as $login) {
            $this->db->where('mlogin', $login)->delete('membres');
        }
    }

    private function membre($prefixe)
    {
        $login = substr($prefixe . uniqid(), 0, 25);
        $this->db->insert('membres', array(
            'mlogin' => $login, 'mnom' => 'Nom ' . $login,
            'mprenom' => 'Prenom', 'memail' => $login . '@test.invalid',
            'msexe' => 'M', 'actif' => 1, 'ext' => 0, 'm25ans' => 0,
        ));
        $this->membres[] = $login;
        return $login;
    }

    private function compte($login)
    {
        $this->db->insert('comptes', array(
            'nom' => 'Test ' . $login, 'pilote' => $login, 'codec' => '411',
            'club' => 1, 'actif' => 1, 'debit' => 12.5, 'credit' => 40,
        ));
        $id = $this->db->insert_id();
        $this->comptes[] = $id;
        return $id;
    }

    private function totaux_comptes()
    {
        return $this->db->query('SELECT COUNT(*) n, SUM(debit) d, SUM(credit) c'
            . ' FROM comptes')->row_array();
    }

    /**
     * Scénario: Plus aucun membre n'est rattaché au compte d'un autre
     *   Étant donné un membre dont les dépenses étaient payées par un parent
     *   Et dont la fiche désignait directement le compte de ce parent
     *   Quand le rattachement au payeur est supprimé
     *   Alors la fiche membre ne connaît plus ni payeur ni compte rattaché
     *   Et les deux membres restent enregistrés
     *   Et aucun compte ni aucun solde ne change
     */
    public function testSuppression_RattachementsRetires_ComptesIntacts()
    {
        $this->migration->down();
        $parent = $this->membre('tpayeur');
        $enfant = $this->membre('tpaye');
        $compte_parent = $this->compte($parent);
        $this->db->where('mlogin', $enfant)->update('membres',
            array('membre_payeur' => $parent, 'compte' => $compte_parent));
        $avant = $this->totaux_comptes();

        $this->migration->up();

        $this->assertFalse($this->db->field_exists('membre_payeur', 'membres'));
        $this->assertFalse($this->db->field_exists('compte', 'membres'));
        $this->assertSame(2, $this->db->where_in('mlogin', array($parent, $enfant))
            ->count_all_results('membres'));
        $this->assertEquals($avant, $this->totaux_comptes());
    }

    /**
     * Scénario: Revenir en arrière rend le champ sans les anciens rattachements
     *   Étant donné le rattachement au payeur supprimé
     *   Quand la suppression est annulée
     *   Alors la fiche membre peut de nouveau désigner un payeur
     *   Mais aucun ancien rattachement n'est rétabli
     *   Et un payeur désigné reste lié à un membre existant
     */
    public function testAnnulation_ColonnesRecreeesVides()
    {
        $this->migration->down();

        $this->assertTrue($this->db->field_exists('membre_payeur', 'membres'));
        $this->assertTrue($this->db->field_exists('compte', 'membres'));
        $this->assertSame(0, $this->db->where('membre_payeur IS NOT NULL')
            ->count_all_results('membres'));
        $this->assertSame(0, $this->db->where('compte IS NOT NULL')
            ->count_all_results('membres'));

        // Clé étrangère recréée : un payeur inconnu est refusé
        $membre = $this->membre('tfk');
        try {
            $this->db->where('mlogin', $membre)->update('membres',
                array('membre_payeur' => 'inconnu-' . uniqid()));
            $refuse = (int) $this->db->_error_number() === 1452;
        } catch (Throwable $e) {
            $refuse = strpos($e->getMessage(), '1452') !== FALSE
                || stripos($e->getMessage(), 'foreign key') !== FALSE;
        }
        $this->assertTrue($refuse, 'Payeur inconnu refusé par la base');
    }

    /**
     * Scénario: La suppression peut être rejouée sans erreur
     *   Étant donné le rattachement au payeur déjà supprimé
     *   Quand la suppression est relancée
     *   Alors elle se termine sans erreur et sans rien changer
     */
    public function testSuppression_Rejouable()
    {
        $avant = $this->totaux_comptes();

        $this->migration->up();

        $this->assertFalse($this->db->field_exists('membre_payeur', 'membres'));
        $this->assertEquals($avant, $this->totaux_comptes());
    }
}
