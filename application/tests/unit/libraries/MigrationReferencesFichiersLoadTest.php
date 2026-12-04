<?php

use PHPUnit\Framework\TestCase;

/**
 * Chargement des migrations de références de fichiers (187, 188) tel que le
 * fait CodeIgniter : chaque fichier de migration est inclus par include, du
 * plus récent au plus ancien pour une descente. Le chargement a lieu dans un
 * processus PHP séparé, pour ne pas dépendre des classes déjà chargées par
 * les autres tests.
 *
 * @feature Sauvegarde et migrations
 */
class MigrationReferencesFichiersLoadTest extends TestCase
{
    /**
     * Scénario: Revenir plusieurs versions en arrière traverse les deux mises à jour des références de fichiers
     *   Étant donné une base au niveau de la dernière mise à jour des références de fichiers
     *   Quand l'administrateur la ramène à un niveau antérieur aux deux mises à jour
     *   Alors les deux mises à jour peuvent être défaites l'une après l'autre
     *   Et les remonter ensuite les charge de nouveau sans erreur
     */
    public function testMigrations187And188LoadOneAfterTheOtherLikeCodeIgniter()
    {
        $app = rtrim(APPPATH, '/') . '/';
        $script = '
            define("BASEPATH", ' . var_export(BASEPATH, true) . ');
            define("APPPATH", ' . var_export($app, true) . ');
            class CI_Migration {}
            foreach (array("188_references_fichiers_configuration", "187_references_fichiers_relatives") as $f) {
                include APPPATH . "migrations/" . $f . ".php";
            }
            foreach (array("187_references_fichiers_relatives", "188_references_fichiers_configuration") as $f) {
                if (!class_exists("Migration_" . ucfirst(substr($f, 4)))) { echo "absente: $f"; exit(1); }
            }
            echo "ok";';
        $command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1';
        exec($command, $output, $code);

        $this->assertSame(0, $code, implode("\n", $output));
        $this->assertSame('ok', implode("\n", $output));
    }
}
