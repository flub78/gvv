<?php

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
require_once APPPATH . 'libraries/Gvv_storage_move.php';
require_once APPPATH . 'libraries/Operations_serveur.php';

/**
 * @feature Opérations serveur
 *
 * Déplacement des fichiers d'un club hors de la racine web et son annulation,
 * sur une arborescence temporaire (code/ et donnees/) : aucun fichier de
 * l'instance n'est lu ni modifié.
 */
class GvvStorageMoveTest extends TestCase
{
    private $racine;
    private $code;
    private $donnees;
    private $messages = array();

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/gvv_move_test_' . uniqid('', true);
        $this->code = $this->racine . '/code';
        $this->donnees = $this->racine . '/donnees';
        mkdir($this->donnees, 0770, true);
        chmod($this->donnees, 02770);

        $fichiers = array(
            // Protections et images communes, qui restent dans le code
            'uploads/.htaccess' => 'Require all denied',
            'uploads/documents/.htaccess' => 'Require all denied',
            'uploads/restore/.htaccess' => 'Require all denied',
            'backups/.htaccess' => 'Require all denied',
            'assets/images/logo.png' => 'logo commun',
            'assets/images/vd_carousel/README.md' => 'mode d\'emploi',
            'application/config/program.php' => "<?php\n\$config['locked'] = FALSE;\n",
            // Fichiers du club
            'uploads/documents/2026/certificat.pdf' => 'certificat médical',
            'uploads/photos/asterix.jpg' => 'photo',
            'uploads/restore/transit.sql' => 'sql en transit',
            'backups/gvv_backup_20261205.zip' => str_repeat('sauvegarde', 1000),
            'application/storage/newsletter/editions/1/v1/brouillon.md' => '# Brouillon',
            'application/logs/log-2026-12-05.php' => "<?php exit; ?>\nDEBUG - début\n",
            'assets/images/vd_carousel/planeur.jpg' => 'photo du carrousel',
            'assets/images/avion_mois_2026.png' => 'graphique',
        );
        foreach ($fichiers as $relatif => $contenu) {
            $this->ecrire($this->code . '/' . $relatif, $contenu);
        }
        $this->code = realpath($this->code);
        $this->donnees = realpath($this->donnees);
    }

    protected function tearDown(): void
    {
        $this->supprimer($this->racine);
    }

    private function ecrire($chemin, $contenu)
    {
        if (!is_dir(dirname($chemin))) {
            mkdir(dirname($chemin), 0775, true);
        }
        file_put_contents($chemin, $contenu);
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

    /** Contenu de tous les fichiers d'un répertoire : relatif => empreinte */
    private function etat($repertoire)
    {
        $etat = array();
        if (!is_dir($repertoire)) {
            return $etat;
        }
        $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repertoire, FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            if ($fichier->isFile()) {
                $etat[substr($fichier->getPathname(), strlen($repertoire) + 1)] = sha1_file($fichier->getPathname());
            }
        }
        ksort($etat);
        return $etat;
    }

    private function deplacement(array $options = array())
    {
        $this->messages = array();
        return new Gvv_storage_move(array_merge(array(
            'code' => $this->code,
            'root' => $this->donnees,
            'club' => 'aeroclub',
            'sortie' => function ($m) { $this->messages[] = $m; },
        ), $options));
    }

    private function club($relatif = '')
    {
        return $this->donnees . '/clubs/aeroclub' . ($relatif === '' ? '' : '/' . $relatif);
    }

    private function verrou()
    {
        return strpos(file_get_contents($this->code . '/application/config/program.php'), "= TRUE;") !== false;
    }

    private function operation_faite()
    {
        $pointeur = is_file($this->code . '/application/config/paths.php')
            ? include $this->code . '/application/config/paths.php' : null;
        $contexte = array('racine_code' => $this->code, 'racine_web' => null, 'pointeur' => $pointeur, 'club' => 'aeroclub');
        foreach ((new Operations_serveur())->toutes() as $operation) {
            if ($operation->nom() === 'stockage_hors_racine_web') {
                return $operation->faite($contexte);
            }
        }
        $this->fail("L'opération stockage_hors_racine_web est absente du registre");
    }

    /**
     * Scénario: L'essai à blanc décrit le déplacement sans rien changer
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand l'administrateur du serveur fait un essai à blanc du déplacement
     *   Alors le nombre et la taille des fichiers à déplacer lui sont annoncés
     *   Et aucun fichier n'est déplacé ni créé
     */
    public function testEssaiABlanc_NeChangeRien()
    {
        $avant = $this->etat($this->racine);

        $retour = $this->deplacement(array('dry_run' => true))->executer();

        $this->assertSame(Gvv_storage_move::OK, $retour, implode("\n", $this->messages));
        $this->assertStringContainsString('À blanc : 8 fichier(s)', implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->racine));
    }

    /**
     * Scénario: Les fichiers du club sont déplacés hors de la racine web
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand l'administrateur du serveur lance le déplacement
     *   Alors une sauvegarde complète est faite pendant que l'instance est en maintenance
     *   Et chaque fichier du club se retrouve, identique, dans le répertoire de données du club
     *   Et les anciens répertoires ne gardent que leurs protections et les images communes
     *   Et GVV utilise désormais le répertoire de données
     *   Et l'opération serveur est reconnue comme faite
     *   Et la maintenance est levée
     */
    public function testDeplacement_Complet()
    {
        $avant = $this->etat($this->code);
        $verrou_pendant_sauvegarde = null;

        $retour = $this->deplacement(array(
            'sauvegarde' => function () use (&$verrou_pendant_sauvegarde) {
                $verrou_pendant_sauvegarde = $this->verrou();
                return true;
            },
        ))->executer();

        $this->assertSame(Gvv_storage_move::OK, $retour, implode("\n", $this->messages));
        $this->assertTrue($verrou_pendant_sauvegarde, 'maintenance pendant la sauvegarde');
        $this->assertFalse($this->verrou(), 'maintenance levée');

        $deplaces = array(
            'uploads/documents/2026/certificat.pdf' => 'uploads/documents/2026/certificat.pdf',
            'uploads/photos/asterix.jpg' => 'uploads/photos/asterix.jpg',
            'uploads/restore/transit.sql' => 'tmp/restore/transit.sql',
            'backups/gvv_backup_20261205.zip' => 'backups/gvv_backup_20261205.zip',
            'application/storage/newsletter/editions/1/v1/brouillon.md' => 'storage/newsletter/editions/1/v1/brouillon.md',
            'application/logs/log-2026-12-05.php' => 'logs/log-2026-12-05.php',
            'assets/images/vd_carousel/planeur.jpg' => 'public/vd_carousel/planeur.jpg',
            'assets/images/avion_mois_2026.png' => 'public/avion_mois_2026.png',
        );
        $apres = $this->etat($this->club());
        foreach ($deplaces as $ancien => $nouveau) {
            $this->assertArrayHasKey($nouveau, $apres, $nouveau);
            $this->assertSame($avant[$ancien], $apres[$nouveau], $nouveau);
        }
        $this->assertCount(count($deplaces), $apres);

        $restes = array_keys($this->etat($this->code));
        sort($restes);
        $this->assertSame(array(
            'application/config/paths.php',
            'application/config/program.php',
            'assets/images/logo.png',
            'assets/images/vd_carousel/README.md',
            'backups/.htaccess',
            'uploads/.htaccess',
            'uploads/documents/.htaccess',
            'uploads/restore/.htaccess',
        ), $restes);

        $pointeur = include $this->code . '/application/config/paths.php';
        $this->assertSame(array('data_root' => $this->donnees, 'club' => 'aeroclub'), $pointeur);
        $this->assertTrue($this->operation_faite());
        $this->assertSame(02770, fileperms($this->club('uploads')) & 07777);
    }

    /**
     * Scénario: Relancer le déplacement déjà fait ne change rien
     *   Étant donné une instance dont les fichiers ont été déplacés
     *   Quand l'administrateur du serveur relance la même commande
     *   Alors il lui est indiqué qu'il n'y a rien à faire
     *   Et aucun fichier ne change
     */
    public function testDeplacement_SecondeExecutionSansEffet()
    {
        $this->assertSame(Gvv_storage_move::OK, $this->deplacement()->executer());
        $avant = $this->etat($this->racine);

        $retour = $this->deplacement()->executer();

        $this->assertSame(Gvv_storage_move::OK, $retour);
        $this->assertStringContainsString('Rien à faire', implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->racine));
    }

    /**
     * Scénario: Une différence constatée après la copie arrête tout avant la bascule
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand, après la copie, des fichiers enregistrés en base ne sont plus retrouvés
     *   Alors le déplacement s'arrête sans basculer
     *   Et l'instance est exactement dans son état d'origine
     *   Et la maintenance est levée
     */
    public function testDeplacement_ArretSiLesReferencesNeSontPlusRetrouvees()
    {
        $avant = $this->etat($this->racine);

        $retour = $this->deplacement(array(
            'references' => function ($pointeur) { return $pointeur === null ? 3 : 5; },
        ))->executer();

        $this->assertSame(Gvv_storage_move::ARRET, $retour);
        $this->assertStringContainsString('3 avant, 5 après', implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->racine));
        $this->assertFalse(is_dir($this->club('uploads')), 'copies supprimées');
        $this->assertFalse($this->verrou());
    }

    /**
     * Scénario: Une bascule impossible arrête le déplacement sans rien supprimer
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Et dont la configuration ne peut pas recevoir l'emplacement des données
     *   Quand l'administrateur du serveur lance le déplacement
     *   Alors le déplacement s'arrête
     *   Et l'instance est exactement dans son état d'origine
     *   Et la maintenance est levée
     */
    public function testDeplacement_ArretSiLaBasculeEchoue()
    {
        // Un répertoire à la place du fichier de configuration : il ne peut pas être remplacé
        mkdir($this->code . '/application/config/paths.php');
        $avant = $this->etat($this->racine);

        $retour = $this->deplacement()->executer();

        $this->assertSame(Gvv_storage_move::ARRET, $retour, implode("\n", $this->messages));
        $this->assertStringContainsString('écriture impossible', implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->racine));
        $this->assertFalse(is_dir($this->club('uploads')), 'copies supprimées');
        $this->assertFalse($this->verrou());
    }

    /**
     * Scénario: Une erreur de la base pendant la vérification arrête le déplacement
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand la base devient inaccessible après la copie des fichiers
     *   Alors le déplacement s'arrête sans basculer
     *   Et l'instance est exactement dans son état d'origine
     *   Et la maintenance est levée
     */
    public function testDeplacement_ArretSurErreurDeLaBase()
    {
        $avant = $this->etat($this->racine);

        $retour = $this->deplacement(array(
            'references' => function ($pointeur) {
                if ($pointeur !== null) {
                    throw new RuntimeException('connexion à la base perdue');
                }
                return 0;
            },
        ))->executer();

        $this->assertSame(Gvv_storage_move::ARRET, $retour);
        $this->assertStringContainsString('connexion à la base perdue', implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->racine));
        $this->assertFalse(is_dir($this->club('uploads')), 'copies supprimées');
        $this->assertFalse($this->verrou());
    }

    /**
     * Scénario: La maintenance qui ne peut pas être levée est signalée
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand la configuration devient non modifiable pendant le déplacement
     *   Alors le déplacement s'arrête sans rien supprimer
     *   Et l'administrateur du serveur est averti que la maintenance reste active
     */
    public function testMaintenanceNonLevee_EstSignalee()
    {
        if (function_exists('posix_getuid') && posix_getuid() === 0) {
            $this->markTestSkipped('les droits ne limitent pas root');
        }
        $config = $this->code . '/application/config';
        try {
            $retour = $this->deplacement(array(
                'sauvegarde' => function () use ($config) {
                    chmod($config, 0555);
                    return true;
                },
            ))->executer();
        } finally {
            chmod($config, 0775);
        }

        $this->assertSame(Gvv_storage_move::ARRET, $retour, implode("\n", $this->messages));
        $this->assertStringContainsString('ATTENTION : application/config/program.php n\'a pas pu être modifié',
            implode("\n", $this->messages));
        $this->assertTrue($this->verrou(), 'maintenance restée active');
        $this->assertFileExists($this->code . '/uploads/photos/asterix.jpg');
    }

    /**
     * Scénario: Un fichier différent déjà présent à destination arrête le déplacement
     *   Étant donné un répertoire de données qui contient déjà un fichier du même nom avec un autre contenu
     *   Quand l'administrateur du serveur lance le déplacement
     *   Alors le déplacement s'arrête avant la bascule
     *   Et aucun des deux fichiers n'est modifié
     */
    public function testDeplacement_ArretSurConflit()
    {
        $this->ecrire($this->club('uploads/photos/asterix.jpg'), 'une autre photo');
        $avant = $this->etat($this->racine);

        $retour = $this->deplacement()->executer();

        $this->assertSame(Gvv_storage_move::ARRET, $retour);
        $this->assertStringContainsString('contenu différent', implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->racine));
    }

    /**
     * Scénario: Les écritures faites pendant le déplacement ne sont pas perdues
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand un journal s'allonge et qu'une photo est remplacée pendant le déplacement
     *   Alors la fin du journal est ajoutée à sa copie
     *   Et la photo remplacée reste à son ancien emplacement, signalée à l'administrateur
     *   Et relancer la commande signale le conflit sans rien écraser
     */
    public function testDeplacement_EcrituresPendantLOperation()
    {
        $journal = $this->code . '/application/logs/log-2026-12-05.php';
        $photo = $this->code . '/uploads/photos/asterix.jpg';
        $retour = $this->deplacement(array(
            // Appelé avant et après la copie : simule des écritures entre les deux
            'references' => function ($pointeur) use ($journal, $photo) {
                if ($pointeur !== null) {
                    file_put_contents($journal, "DEBUG - pendant\n", FILE_APPEND);
                    file_put_contents($photo, 'nouvelle photo');
                }
                return 0;
            },
        ))->executer();

        $this->assertSame(Gvv_storage_move::RESTES, $retour);
        $this->assertSame("<?php exit; ?>\nDEBUG - début\nDEBUG - pendant\n", file_get_contents($this->club('logs/log-2026-12-05.php')));
        $this->assertFileNotExists($journal);
        $this->assertSame('nouvelle photo', file_get_contents($photo));
        $this->assertStringContainsString($photo, implode("\n", $this->messages));
        $this->assertFalse($this->operation_faite(), "fichier resté dans uploads/");

        $this->assertSame(Gvv_storage_move::ARRET, $this->deplacement()->executer());
        $this->assertSame('nouvelle photo', file_get_contents($photo));
        $this->assertSame('photo', file_get_contents($this->club('uploads/photos/asterix.jpg')));
    }

    /**
     * Scénario: Un contrôle en ligne en échec laisse l'instance en maintenance
     *   Étant donné une instance dont les fichiers viennent d'être déplacés
     *   Quand le contrôle en ligne qui suit le déplacement échoue
     *   Alors l'instance reste en maintenance avec la raison de l'échec
     *   Et relancer la commande rappelle que la maintenance est toujours active
     */
    public function testControleEnLigne_EchecMaintientLaMaintenance()
    {
        $retour = $this->deplacement(array(
            'controle_en_ligne' => function (array $exemples) {
                return array('accès direct à ' . $exemples['uploads'] . ' : réponse 200');
            },
        ))->executer();

        $this->assertSame(Gvv_storage_move::CONTROLE, $retour);
        $this->assertTrue($this->verrou());
        $this->assertStringContainsString('réponse 200', implode("\n", $this->messages));
        $this->assertTrue($this->operation_faite());

        $this->assertSame(Gvv_storage_move::OK, $this->deplacement()->executer());
        $this->assertStringContainsString('Le mode maintenance est actif', implode("\n", $this->messages));
        $this->assertTrue($this->verrou());
    }

    /**
     * Scénario: L'annulation remet l'instance dans son état d'origine
     *   Étant donné une instance dont les fichiers ont été déplacés hors de la racine web
     *   Quand l'administrateur du serveur annule le déplacement
     *   Alors chaque fichier retrouve son emplacement et son contenu d'origine
     *   Et GVV utilise de nouveau ses emplacements historiques
     *   Et le déplacement est de nouveau proposé comme opération à faire
     */
    public function testAnnulation_RetablitLEtatInitial()
    {
        $avant = $this->etat($this->code);
        $this->assertSame(Gvv_storage_move::OK, $this->deplacement()->executer());

        $retour = $this->deplacement(array('rollback' => true))->executer();

        $this->assertSame(Gvv_storage_move::OK, $retour, implode("\n", $this->messages));
        $this->assertSame($avant, $this->etat($this->code));
        $this->assertFalse(is_dir($this->club()), 'répertoire du club supprimé');
        $this->assertFalse($this->operation_faite());
    }

    /**
     * Scénario: Une racine de données mal placée est refusée
     *   Étant donné une instance dont les fichiers sont dans la racine web
     *   Quand l'administrateur du serveur désigne une racine de données à l'intérieur du code
     *   Ou à l'intérieur du répertoire servi par le web
     *   Ou un identifiant de club invalide
     *   Alors le déplacement est refusé avec la raison
     *   Et rien n'est modifié
     */
    public function testControlesPrealables_Refus()
    {
        $avant = $this->etat($this->racine);
        mkdir($this->code . '/donnees', 02770);

        $this->assertSame(Gvv_storage_move::REFUS, $this->deplacement(array('root' => $this->code . '/donnees'))->executer());
        $this->assertStringContainsString('hors du code et de la racine web', implode("\n", $this->messages));

        $this->assertSame(Gvv_storage_move::REFUS, $this->deplacement(array('racines_web' => array($this->racine)))->executer());
        $this->assertStringContainsString('hors du code et de la racine web', implode("\n", $this->messages));

        $this->assertSame(Gvv_storage_move::REFUS, $this->deplacement(array('club' => 'Mon Club'))->executer());
        $this->assertStringContainsString('identifiant de club invalide', implode("\n", $this->messages));

        rmdir($this->code . '/donnees');
        $this->assertSame($avant, $this->etat($this->racine));
    }
}
