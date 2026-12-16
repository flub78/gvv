<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Etat_plateforme.php';

/*
 * État de la plateforme multi-clubs, présenté par « gvvctl info » et par la
 * page d'informations de la console (lot 4 multi-clubs, étape 7). Tous les
 * tests travaillent sur une racine de données temporaire.
 *
 * @feature Hébergement multi-clubs
 */
class EtatPlateformeTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_etat_test_' . uniqid('', true);
        mkdir($this->racine . '/plateforme', 0700, true);
    }

    protected function tearDown(): void
    {
        $this->supprimer($this->racine);
    }

    private function supprimer($chemin)
    {
        if (is_link($chemin) || is_file($chemin)) {
            unlink($chemin);
        } elseif (is_dir($chemin)) {
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer($chemin . '/' . $entree);
                }
            }
            rmdir($chemin);
        }
    }

    private function etat()
    {
        return Etat_plateforme::lire(array('data_root' => $this->racine));
    }

    private function plateforme($mot_de_passe)
    {
        file_put_contents(Plateforme_clubs::fichier_plateforme($this->racine), '<?php return ' . var_export(array(
            'adresse_console' => 'https://console.example.org/', 'mot_de_passe' => $mot_de_passe), true) . ';');
    }

    private function declarer($club, $statut = 'actif')
    {
        (new Registre_clubs($this->racine))->ecrire($club, array(
            'statut' => $statut,
            'adresse_principale' => "https://$club.example.org/",
            'adresses_secondaires' => array(),
            'base' => array('hostname' => 'localhost', 'username' => "gvv_$club",
                'password' => "secret-$club", 'database' => "gvv_$club"),
            'cle_session' => str_repeat('k', 40),
        ));
    }

    /**
     * Scénario: Une plateforme en ordre ne signale rien
     *   Étant donné une plateforme avec une adresse de console et un mot de passe d'opérateur
     *   Et deux clubs déclarés, l'un actif, l'autre désactivé
     *   Quand l'opérateur consulte l'état de la plateforme
     *   Alors il voit un club actif et un club désactivé
     *   Et l'index des adresses est à jour avec les adresses des deux clubs
     *   Et rien n'est à corriger
     *   Et aucun secret n'apparaît
     */
    public function testLire_PlateformeEnOrdre()
    {
        $this->plateforme(password_hash('mot-de-passe-operateur', PASSWORD_DEFAULT));
        $this->declarer('alpha');
        $this->declarer('beta', 'desactive');

        $etat = $this->etat();

        $this->assertSame('commun', $etat['mode']);
        $this->assertSame('ok', $etat['plateforme']['etat']);
        $this->assertTrue($etat['plateforme']['mot_de_passe_defini']);
        $this->assertSame(array('actifs' => 1, 'desactives' => 1, 'invalides' => array(), 'total' => 2), $etat['clubs']);
        $this->assertSame('a_jour', $etat['index']['etat']);
        $this->assertSame(2, $etat['index']['adresses']);
        $this->assertFalse(Etat_plateforme::probleme($etat));
        $this->assertStringNotContainsString('secret-', json_encode($etat));
        $this->assertStringNotContainsString('$2y$', json_encode($etat));
    }

    /**
     * Scénario: Les points à corriger sont signalés
     *   Étant donné une plateforme dont le mot de passe d'opérateur n'est pas défini
     *   Et un club dont la déclaration a été abîmée à la main
     *   Et un index des adresses qui ne correspond plus aux déclarations
     *   Quand l'opérateur consulte l'état de la plateforme
     *   Alors le mot de passe non défini, le club invalide et l'index en erreur sont signalés
     */
    public function testLire_SignaleLesPointsACorriger()
    {
        $this->plateforme('');
        $this->declarer('alpha');
        file_put_contents($this->racine . '/clubs/alpha/club_plateforme.php', '<?php return array("statut" => "actif");');

        $etat = $this->etat();

        $this->assertFalse($etat['plateforme']['mot_de_passe_defini']);
        $this->assertSame(array('alpha'), $etat['clubs']['invalides']);
        $this->assertSame('erreurs', $etat['index']['etat']);
        $this->assertTrue(Etat_plateforme::probleme($etat));
    }

    /**
     * Scénario: Un index des adresses en retard sur les déclarations est signalé
     *   Étant donné un club déclaré, dont l'index des adresses a été remplacé par une version périmée
     *   Quand l'opérateur consulte l'état de la plateforme
     *   Alors l'index est signalé en retard
     */
    public function testLire_IndexEnRetard()
    {
        $this->plateforme(password_hash('mot-de-passe-operateur', PASSWORD_DEFAULT));
        $this->declarer('alpha');
        Plateforme_clubs::ecrire_index($this->racine, array());

        $etat = $this->etat();

        $this->assertSame('en_retard', $etat['index']['etat']);
        $this->assertTrue(Etat_plateforme::probleme($etat));
    }

    /**
     * Scénario: Sans plateforme déclarée, la console n'existe pas et c'est signalé
     *   Étant donné une racine de données en hébergement commun sans réglages de plateforme
     *   Quand l'opérateur consulte l'état de la plateforme
     *   Alors l'absence de réglages est signalée
     */
    public function testLire_PlateformeAbsente()
    {
        $etat = $this->etat();

        $this->assertSame('absent', $etat['plateforme']['etat']);
        $this->assertTrue(Etat_plateforme::probleme($etat));
    }

    /**
     * Scénario: Une instance indépendante n'a pas de plateforme
     *   Étant donné une installation qui ne sert qu'un club
     *   Quand l'opérateur consulte l'état de la plateforme
     *   Alors il voit le club de l'instance et aucune plateforme
     *   Et rien n'est à corriger
     */
    public function testLire_InstanceSansPlateforme()
    {
        $etat = Etat_plateforme::lire(array('data_root' => $this->racine, 'club' => 'alpha'));

        $this->assertSame('instance', $etat['mode']);
        $this->assertSame('alpha', $etat['club_instance']);
        $this->assertNull($etat['plateforme']);
        $this->assertFalse(Etat_plateforme::probleme($etat));
    }

    /**
     * Scénario: Les réglages d'un club restés dans les fichiers communs sont à corriger
     *   Étant donné une plateforme en ordre, avec un club déclaré
     *   Et des fichiers communs qui gardent le titre d'un club
     *   Quand l'opérateur consulte l'état de la plateforme
     *   Alors il voit le fichier et le réglage concernés
     *   Et ce point est à corriger
     *   Quand le fichier commun est remis au modèle
     *   Alors rien n'est plus à corriger
     */
    public function testLire_ReglagesDeClubDansLesFichiersCommuns()
    {
        $this->plateforme(password_hash('mot-de-passe-operateur', PASSWORD_DEFAULT));
        $this->declarer('alpha');
        $config = $this->racine . '/config_commune';
        mkdir($config);
        $modele = Gvv_storage::racine_code() . '/application/config/program.example.php';
        copy($modele, "$config/program.example.php");
        copy($modele, "$config/program.php");
        file_put_contents("$config/program.php", "\n\$config['program_title'] = 'Club d\\'origine';\n", FILE_APPEND);

        $etat = Etat_plateforme::lire(array('data_root' => $this->racine), $config);

        $this->assertSame(array('program.php' => array('program_title')), $etat['config_commune']);
        $this->assertTrue(Etat_plateforme::probleme($etat));

        copy($modele, "$config/program.php");
        $this->assertFalse(Etat_plateforme::probleme(Etat_plateforme::lire(array('data_root' => $this->racine), $config)));
    }
}
