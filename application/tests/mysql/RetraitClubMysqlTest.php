<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Retrait_club.php';
require_once APPPATH . 'libraries/Secret_box.php';

/*
 * Préparation du retrait d'un club (lot 4 multi-clubs, étape 6) : archive de
 * remise produite à partir d'une vraie base. Le test ne fait que lire la
 * base du club servi par les tests ; le club retiré est déclaré dans une
 * racine de données temporaire, supprimée à la fin.
 *
 * @feature Hébergement multi-clubs
 */
class RetraitClubMysqlTest extends TestCase
{
    /** Racine de données temporaire, propre au test */
    private $racine;

    /** Répertoire d'extraction de l'archive */
    private $extraction;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_retrait_mysql_' . uniqid('', true);
        $this->extraction = $this->racine . '_extraction';
        mkdir($this->racine . '/plateforme', 0700, true);
        mkdir($this->extraction, 0700);
    }

    protected function tearDown(): void
    {
        foreach (array($this->racine, $this->extraction) as $dir) {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    /** Accès à la base du club servi par les tests */
    private function base_du_club()
    {
        $db = get_instance()->db;
        return array('hostname' => $db->hostname, 'username' => $db->username,
            'password' => $db->password, 'database' => $db->database);
    }

    private function niveau_de_la_base()
    {
        $row = get_instance()->db->select_max('version')->get('migrations')->row();
        return $row ? (int) $row->version : 0;
    }

    /** Déclare le club « partant » sur la base des tests, avec ses fichiers et ses clés */
    private function declarer_club()
    {
        (new Registre_clubs($this->racine))->ecrire('partant', array(
            'statut' => 'actif',
            'adresse_principale' => 'https://partant.example.org/',
            'adresses_secondaires' => array(),
            'base' => $this->base_du_club(),
            'cle_session' => str_repeat('k', 40),
        ));
        $club = $this->racine . '/clubs/partant';
        mkdir($club . '/config', 0770, true);
        mkdir($club . '/uploads/documents', 0770, true);
        mkdir($club . '/logs', 0770, true);
        file_put_contents($club . '/config/helloasso_crypto.php',
            "<?php if (!defined('BASEPATH')) exit('No direct script access allowed');\n"
            . "\$config['helloasso_crypto_key'] = '" . bin2hex(random_bytes(32)) . "';\n");
        file_put_contents($club . '/config/agenda_google.php', Secret_box::contenu_fichier_cle());
        file_put_contents($club . '/uploads/documents/statuts.pdf', 'statuts');
        file_put_contents($club . '/logs/log-2026-12-13.php', 'journal');
    }

    /**
     * Scénario: L'archive de remise contient de quoi réinstaller le club ailleurs
     *   Étant donné un club en service, avec sa base, ses documents et ses clés
     *   Quand l'opérateur prépare son retrait
     *   Alors le club est désactivé
     *   Et une archive de remise est produite, lisible par le seul serveur et ses administrateurs
     *   Et elle contient la base complète, la configuration avec les clés, les documents et une notice
     *   Et la notice et le manifeste donnent la version de GVV et le niveau de la base
     *   Mais les journaux techniques du club n'y sont pas
     *   Et aucun fichier de travail ne reste sur le serveur
     */
    public function testPreparer_ProduitUneArchiveComplete()
    {
        $this->declarer_club();
        $retrait = new Retrait_club($this->racine, 192);

        $r = $retrait->preparer('partant', 'abc1234 (main), 13/12/2026 10:00');

        $this->assertTrue($r['desactive']);
        $this->assertSame('desactive', (new Registre_clubs($this->racine))->lire('partant')['statut']);
        $this->assertSame($this->niveau_de_la_base(), $r['niveau_base']);
        $this->assertSame(0640, fileperms($r['chemin']) & 0777);
        $this->assertSame(array($r['archive']), array_column($retrait->archives('partant'), 'archive'));
        $this->assertSame(array($r['archive']), array_map('basename', glob($this->racine . '/plateforme/remises/*')));

        exec('tar -xzf ' . escapeshellarg($r['chemin']) . ' -C ' . escapeshellarg($this->extraction), $sortie, $code);
        $this->assertSame(0, $code);
        $dossier = $this->extraction . '/' . basename($r['archive'], '.tar.gz');
        $this->assertStringContainsString('CREATE TABLE `migrations`', file_get_contents($dossier . '/base.sql'));
        $this->assertFileExists($dossier . '/config/helloasso_crypto.php');
        $this->assertFileExists($dossier . '/config/agenda_google.php');
        $this->assertSame('statuts', file_get_contents($dossier . '/uploads/documents/statuts.pdf'));
        $this->assertFalse(file_exists($dossier . '/logs'));
        $this->assertFalse(file_exists($dossier . '/club_plateforme.php'));

        $manifeste = json_decode(file_get_contents($dossier . '/manifeste.json'), true);
        $this->assertSame('partant', $manifeste['club']);
        $this->assertSame($r['niveau_base'], $manifeste['niveau_base']);
        $this->assertSame(array('config', 'uploads'), $manifeste['repertoires']);
        $lisezmoi = file_get_contents($dossier . '/LISEZMOI.txt');
        $this->assertStringContainsString('abc1234 (main), 13/12/2026 10:00', $lisezmoi);
        $this->assertStringContainsString('Niveau de la base (migration) : ' . $r['niveau_base'], $lisezmoi);
    }

    /**
     * Scénario: Avec la notice de l'archive, le club relit ses secrets chiffrés sans GVV
     *   Étant donné l'archive de remise d'un club qui a enregistré un secret de paiement en ligne et un jeton d'agenda
     *   Quand le club suit les commandes de déchiffrement de la notice, avec les clés de l'archive
     *   Alors il retrouve le secret de paiement et le jeton d'agenda en clair
     */
    public function testLisezmoi_LesCommandesDeDechiffrementFonctionnent()
    {
        $this->declarer_club();
        $r = (new Retrait_club($this->racine, 192))->preparer('partant', 'abc1234');
        exec('tar -xzf ' . escapeshellarg($r['chemin']) . ' -C ' . escapeshellarg($this->extraction));
        $dossier = $this->extraction . '/' . basename($r['archive'], '.tar.gz');

        // Valeurs chiffrées comme GVV les enregistre en base, avec les clés de l'archive
        $config = array();
        include $dossier . '/config/helloasso_crypto.php';
        $cle = hash('sha256', $config['helloasso_crypto_key'], true);
        $iv = random_bytes(12);
        $tag = '';
        $chiffre = openssl_encrypt('secret-helloasso', 'aes-256-gcm', $cle, OPENSSL_RAW_DATA, $iv, $tag, '');
        $helloasso = 'enc:v1:' . base64_encode($iv . $tag . $chiffre);
        $agenda = (new Secret_box(array('key_file' => $dossier . '/config/agenda_google.php')))->encrypt('jeton-agenda');

        preg_match_all("/php -r '(.*?)' '<valeur>'/s", file_get_contents($dossier . '/LISEZMOI.txt'), $commandes);
        $this->assertCount(2, $commandes[1]);
        $resultats = array();
        foreach (array($helloasso, $agenda) as $i => $valeur) {
            $sortie = array();
            exec('cd ' . escapeshellarg($dossier) . ' && ' . escapeshellarg(PHP_BINARY) . ' -r '
                . escapeshellarg($commandes[1][$i]) . ' ' . escapeshellarg($valeur) . ' 2>&1', $sortie);
            $resultats[] = implode("\n", $sortie);
        }
        $this->assertSame(array('secret-helloasso', 'jeton-agenda'), $resultats);
    }
}
