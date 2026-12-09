<?php

use PHPUnit\Framework\TestCase;

if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
require_once APPPATH . 'libraries/Gvv_storage.php';

/**
 * @feature Stockage des fichiers
 *
 * Emplacements des fichiers du club donnés aux scripts de production, en
 * ligne de commande sur l'instance (avec ou sans racine de données) : les
 * réponses sont comparées à celles de l'application elle-même.
 */
class PathsCommandTest extends TestCase
{
    private function commande($args, array $env = array())
    {
        $prefixe = '';
        foreach ($env as $nom => $valeur) {
            $prefixe .= $nom . '=' . escapeshellarg($valeur) . ' ';
        }
        exec('cd ' . escapeshellarg(realpath(APPPATH . '..')) . ' && ' . $prefixe . $args . ' 2>&1', $sortie, $code);
        return array($code, implode("\n", $sortie));
    }

    /**
     * Scénario: Un script de production demande où sont les fichiers du club
     *   Étant donné une instance de GVV
     *   Quand un script demande l'emplacement des fichiers déposés, des sauvegardes ou des journaux
     *   Alors il reçoit le répertoire que l'application utilise elle-même
     *   Mais un type de fichiers inconnu est refusé avec la liste des types possibles
     */
    public function testPaths_DonneLesRepertoiresDeLApplication()
    {
        Gvv_storage::configurer(false);
        foreach (array('uploads', 'backups', 'logs', 'public') as $type) {
            list($code, $sortie) = $this->commande(escapeshellarg(PHP_BINARY) . " index.php paths $type");
            $this->assertSame(0, $code, $sortie);
            $this->assertSame(Gvv_storage::racine($type), $sortie, $type);
        }

        list($code, $sortie) = $this->commande(escapeshellarg(PHP_BINARY) . ' index.php paths inconnu');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('uploads, backups', $sortie);
    }

    /**
     * Scénario: Les scripts de sauvegarde trouvent les fichiers du club, sauf choix explicite
     *   Étant donné une instance de GVV
     *   Quand un script de sauvegarde cherche le répertoire des sauvegardes
     *   Alors il utilise celui de l'application
     *   Mais un répertoire indiqué explicitement par l'exploitant reste prioritaire
     *   Et si l'application ne peut pas répondre, le script s'arrête au lieu d'écrire ailleurs
     */
    public function testScriptsPython_DemandentLesRepertoiresAGVV()
    {
        Gvv_storage::configurer(false);
        $python = 'python3 -c ' . escapeshellarg('import sys; sys.path.insert(0, "tools"); '
            . 'from gvv_paths import gvv_path; print(gvv_path("backups", "BACKUP_DIR"))');

        list($code, $sortie) = $this->commande($python, array('GVV_PHP' => PHP_BINARY));
        $this->assertSame(0, $code, $sortie);
        $this->assertSame(Gvv_storage::racine('backups'), $sortie);

        list($code, $sortie) = $this->commande($python, array('GVV_PHP' => PHP_BINARY, 'BACKUP_DIR' => '/srv/sauvegardes/'));
        $this->assertSame(0, $code, $sortie);
        $this->assertSame('/srv/sauvegardes', $sortie);

        list($code, $sortie) = $this->commande($python, array('GVV_PHP' => '/bin/false'));
        $this->assertSame(1, $code);
        $this->assertStringContainsString("Emplacement des fichiers 'backups' inconnu", $sortie);
    }
}
