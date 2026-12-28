<?php

use PHPUnit\Framework\TestCase;

/**
 * La base utilisée par les tests écrit ses conditions comme CodeIgniter.
 *
 * @feature Socle technique
 */
class BaseDeTestTest extends TestCase
{
    private function condition($cle, $valeur = null)
    {
        $db = get_instance()->db;
        $db->where($cle, $valeur)->get('sections');
        return trim(explode('WHERE', $db->last_query())[1]);
    }

    /**
     * Scénario: Une recherche bien formulée aboutit
     *   Étant donné une recherche d'enregistrements selon un critère
     *   Quand le critère est une égalité, une comparaison ou une absence
     *   Alors la recherche s'exécute avec ce critère
     */
    public function testConditionsBienFormees()
    {
        $this->assertSame("id = '1'", $this->condition('id', 1));
        $this->assertSame("id >= '1'", $this->condition('id >=', 1));
        $this->assertSame('nom IS NULL', $this->condition('nom'));
        $this->assertSame('nom IS NOT NULL', $this->condition('nom IS NOT NULL'));
        $this->assertSame("id != '1' AND nom = 'x'",
            $this->condition(array('id !=' => 1, 'nom' => 'x')));
    }

    /**
     * Scénario: Une recherche mal formulée échoue aussi pendant les tests
     *   Étant donné une recherche que l'application refuserait d'exécuter
     *   Quand un test la lance
     *   Alors elle échoue également, au lieu d'être corrigée en silence
     */
    public function testConditionMalFormee()
    {
        $this->expectException(Exception::class);
        $this->condition("IFNULL(nom, '')", 'x');
    }
}
