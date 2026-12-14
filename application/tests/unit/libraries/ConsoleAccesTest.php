<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Console_acces.php';
require_once APPPATH . 'libraries/Plateforme_clubs.php';

/*
 * Accès à la console de la plateforme (lot 4 multi-clubs, étape 2).
 *
 * @feature Hébergement multi-clubs
 */
class ConsoleAccesTest extends TestCase
{
    private $racine;
    private $heure = 1800000000;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_console_test_' . uniqid('', true);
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

    private function acces()
    {
        return new Console_acces($this->racine, function () {
            return $this->heure;
        });
    }

    /**
     * Scénario: Après plusieurs échecs, les connexions depuis une adresse sont refusées un temps
     *   Étant donné une adresse depuis laquelle on se trompe de mot de passe
     *   Quand les échecs atteignent le seuil
     *   Alors les connexions depuis cette adresse sont refusées pendant une minute
     *   Et chaque nouvel échec double ce délai, sans dépasser une heure
     *   Mais les autres adresses ne sont pas bloquées
     */
    public function testRepeatedFailures_BlockAddressWithGrowingDelay()
    {
        $acces = $this->acces();
        for ($i = 1; $i < Console_acces::SEUIL_ECHECS; $i++) {
            $this->assertSame(0, $acces->noter_echec('192.0.2.1'));
        }
        $this->assertSame(0, $acces->blocage('192.0.2.1'));

        $this->assertSame(60, $acces->noter_echec('192.0.2.1'));
        $this->assertSame(60, $acces->blocage('192.0.2.1'));
        $this->assertSame(120, $acces->noter_echec('192.0.2.1'));
        for ($i = 0; $i < 10; $i++) {
            $dernier = $acces->noter_echec('192.0.2.1');
        }
        $this->assertSame(Console_acces::DELAI_MAX, $dernier);
        $this->assertSame(0, $acces->blocage('198.51.100.7'));

        $this->heure += Console_acces::DELAI_MAX + 1;
        $this->assertSame(0, $acces->blocage('192.0.2.1'));
    }

    /**
     * Scénario: Une connexion réussie, ou un jour sans échec, efface les échecs passés
     *   Étant donné une adresse qui a accumulé des échecs sans être bloquée
     *   Quand l'opérateur se connecte depuis cette adresse, ou après un jour sans échec
     *   Alors un nouvel échec n'entraîne plus de blocage immédiat
     */
    public function testSuccessOrOneQuietDay_ForgetsFailures()
    {
        $acces = $this->acces();
        for ($i = 1; $i < Console_acces::SEUIL_ECHECS; $i++) {
            $acces->noter_echec('192.0.2.1');
            $acces->noter_echec('192.0.2.2');
        }
        $acces->oublier_echecs('192.0.2.1');
        $this->assertSame(0, $acces->noter_echec('192.0.2.1'));

        $this->heure += Console_acces::OUBLI_ECHECS + 1;
        $this->assertSame(0, $acces->noter_echec('192.0.2.2'));
    }

    /**
     * Scénario: Redéfinir le mot de passe en ligne de commande débloque la console
     *   Étant donné deux adresses bloquées après des échecs répétés
     *   Quand l'opérateur redéfinit le mot de passe de la console sur le serveur
     *   Alors les connexions depuis ces adresses sont de nouveau acceptées
     *   Et il est informé du nombre d'adresses débloquées
     */
    public function testPasswordReset_UnblocksAllAddresses()
    {
        $acces = $this->acces();
        for ($i = 0; $i < Console_acces::SEUIL_ECHECS; $i++) {
            $acces->noter_echec('192.0.2.1');
            $acces->noter_echec('192.0.2.2');
        }
        $this->assertGreaterThan(0, $acces->blocage('192.0.2.1'));

        $this->assertSame(2, $acces->oublier_tous_echecs());
        $this->assertSame(0, $acces->blocage('192.0.2.1'));
        $this->assertSame(0, $acces->blocage('192.0.2.2'));
        $this->assertSame(0, $acces->oublier_tous_echecs());
    }

    /**
     * Scénario: Les échecs de connexion comptés restent modifiables par les administrateurs du serveur
     *   Étant donné une adresse dont un échec de connexion à la console est compté
     *   Alors ce compte est modifiable par les administrateurs du serveur, comme les autres fichiers de la plateforme
     *   Et il ne l'est pas par les autres utilisateurs du serveur
     */
    public function testFailureCount_WritableByServerGroupOnly()
    {
        $this->acces()->noter_echec('192.0.2.1');

        $fichiers = glob($this->racine . '/plateforme/securite/*.json');
        $this->assertCount(1, $fichiers);
        $this->assertSame(0660, fileperms($fichiers[0]) & 0777);
    }

    /**
     * Scénario: La session de l'opérateur expire
     *   Étant donné l'opérateur connecté à la console
     *   Quand il reste trente minutes sans rien faire
     *   Ou que huit heures ont passé depuis sa connexion, même s'il est resté actif
     *   Alors sa session n'est plus valable
     *   Et une session qui n'a jamais été celle de l'opérateur ne l'est pas non plus
     */
    public function testOperatorSession_Expires()
    {
        $acces = $this->acces();
        $session = array('operateur' => true, 'connecte_a' => $this->heure, 'derniere_activite' => $this->heure);
        $this->assertFalse($acces->session_expiree($session));

        $this->heure += Console_acces::INACTIVITE + 1;
        $this->assertTrue($acces->session_expiree($session));

        $session['derniere_activite'] = $this->heure;
        $this->assertFalse($acces->session_expiree($session));
        $this->heure = $session['connecte_a'] + Console_acces::DUREE_MAX + 1;
        $session['derniere_activite'] = $this->heure;
        $this->assertTrue($acces->session_expiree($session));

        $this->assertTrue($acces->session_expiree(array('jeton' => 'abc')));
    }

    /**
     * Scénario: Le mot de passe de l'opérateur est vérifié sur son empreinte
     *   Étant donné un mot de passe défini sur le serveur
     *   Quand il est saisi exactement, ou avec une erreur
     *   Alors seul le mot de passe exact est accepté
     *   Et tant qu'aucun mot de passe n'est défini, aucune saisie n'est acceptée
     *   Et un mot de passe trop court est refusé à la définition
     */
    public function testOperatorPassword_CheckedAgainstHash()
    {
        $empreinte = password_hash('Un-mot-de-passe-long', PASSWORD_DEFAULT);
        $this->assertTrue(Console_acces::mot_de_passe_correct('Un-mot-de-passe-long', $empreinte));
        $this->assertFalse(Console_acces::mot_de_passe_correct('un-mot-de-passe-long', $empreinte));
        $this->assertFalse(Console_acces::mot_de_passe_correct('', ''));
        $this->assertFalse(Console_acces::mot_de_passe_correct(null, $empreinte));

        $this->assertNotNull(Console_acces::erreur_mot_de_passe('court'));
        $this->assertNull(Console_acces::erreur_mot_de_passe(str_repeat('é', Console_acces::MOT_DE_PASSE_MIN)));
    }

    /**
     * Scénario: Connexions et actions de l'opérateur sont consignées hors des clubs
     *   Étant donné la console de la plateforme
     *   Quand des connexions réussissent ou échouent
     *   Alors chacune est consignée avec sa date, l'adresse et le résultat
     *   Et la consultation montre les plus récentes en premier
     */
    public function testJournal_RecordsConnectionsNewestFirst()
    {
        $acces = $this->acces();
        $acces->journaliser('192.0.2.1', 'connexion', 'echec');
        $this->heure += 10;
        $acces->journaliser('192.0.2.1', 'connexion', 'reussie', "club\nfaux");

        $journal = $acces->journal();

        $this->assertCount(2, $journal);
        $this->assertSame('reussie', $journal[0]['resultat']);
        $this->assertSame("club\nfaux", $journal[0]['club']);
        $this->assertSame('echec', $journal[1]['resultat']);
        $this->assertSame(date('c', $this->heure), $journal[0]['date']);
        $this->assertSame(2, count(file($this->racine . '/plateforme/logs/console.log')));
    }

    /**
     * Scénario: Le mot de passe enregistré sur le serveur ne touche pas aux autres réglages
     *   Étant donné les réglages de la plateforme, avec l'adresse de la console
     *   Quand le mot de passe de l'opérateur est enregistré
     *   Alors l'empreinte est enregistrée et les autres réglages restent identiques
     *   Mais un réglage invalide n'est jamais enregistré
     */
    public function testSettingsUpdate_KeepsOtherSettings()
    {
        $fichier = Plateforme_clubs::fichier_plateforme($this->racine);
        file_put_contents($fichier, "<?php return array('adresse_console' => 'https://console.example.org/', 'autre' => 42);");
        $empreinte = password_hash('Un-mot-de-passe-long', PASSWORD_DEFAULT);

        Plateforme_clubs::modifier_plateforme($this->racine, array('mot_de_passe' => $empreinte));

        $lu = include $fichier;
        $this->assertSame(array('adresse_console' => 'https://console.example.org/', 'autre' => 42,
            'mot_de_passe' => $empreinte), $lu);
        try {
            Plateforme_clubs::modifier_plateforme($this->racine, array('mot_de_passe' => 'en-clair'));
            $this->fail('réglage invalide enregistré');
        } catch (RuntimeException $e) {
            $this->assertSame($empreinte, (include $fichier)['mot_de_passe']);
        }
    }
}
