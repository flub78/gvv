<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Année choisie dans les listes, gardée pendant la visite.
 *
 * @feature Socle technique
 */
class AnneeChoisieTest extends TestCase
{
    use ComptesDeTest;

    /**
     * Scénario: Une année fantaisiste dans l'adresse ne bloque pas les pages
     *   Étant donné un membre connecté
     *   Quand il ouvre une adresse où l'année est remplacée par un texte
     *   Alors les pages qui dépendent de l'année s'affichent
     *   Et elles portent sur l'année en cours
     *   Et une année réelle reste acceptée
     */
    public function testNonsenseYearIsIgnored()
    {
        $this->creer('a');
        $cookie = $this->connecter($this->prefixe . 'a');
        foreach (array('ZXSS' => date('Y'), '65146' => date('Y'),
            '2019' => '2019') as $demandee => $attendue) {
            GvvTestHttp::get(
                $this->url("vols_planeur/new_year/$demandee"), $cookie);
            $r = GvvTestHttp::get($this->url('vols_planeur/page'), $cookie);
            $this->assertSame(200, $r['status'], (string) $demandee);
            $this->assertMatchesYear($attendue, $r['body']);
        }
    }

    private function assertMatchesYear($annee, $page)
    {
        $this->assertSame(1, preg_match(
            '/<option value="' . $annee . '" selected/', $page), $annee);
    }
}
