<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Sauvegarde et migrations
 *
 * Préparation de la base de travail où est construit le schéma initial d'une
 * installation neuve (bin/preparer_base_schema.sh), essayée en simulation :
 * ni MySQL ni fichier ne sont touchés.
 */
class PreparerBaseSchemaTest extends TestCase
{
    private function lancer(array $options)
    {
        $script = dirname(__DIR__, 4) . '/bin/preparer_base_schema.sh';
        $cmd = escapeshellarg($script);
        foreach ($options as $o) {
            $cmd .= ' ' . escapeshellarg($o);
        }
        exec($cmd . ' 2>&1', $sortie, $code);
        return array($code, implode("\n", $sortie));
    }

    /**
     * Scénario: La base de travail est réservée au schéma, avec son propre compte
     *   Étant donné un poste de développement
     *   Quand le développeur simule la préparation de la base de travail
     *   Alors une base dédiée est créée avec un compte qui n'a de droits que sur elle
     *   Et le mot de passe de ce compte n'est jamais affiché
     *   Et rien n'est modifié sur le poste
     */
    public function testDryRun_CreatesDedicatedDatabaseAndAccountWithoutShowingPassword()
    {
        $fichier = APPPATH . 'config/schema_db.php';
        $existait = is_file($fichier);
        $avant = $existait ? file_get_contents($fichier) : null;

        list($code, $sortie) = $this->lancer(array('--dry-run', '--database=gvv_schema_essai', '--user=gvv_schema_essai'));

        $this->assertSame(0, $code, $sortie);
        $this->assertStringContainsString('CREATE DATABASE IF NOT EXISTS `gvv_schema_essai`', $sortie);
        $this->assertStringContainsString("GRANT ALL PRIVILEGES ON `gvv_schema_essai`.* TO 'gvv_schema_essai'@'localhost'", $sortie);
        $this->assertSame(1, substr_count($sortie, 'GRANT'), 'aucun droit sur une autre base');
        $this->assertStringContainsString("IDENTIFIED BY '********'", $sortie);
        if ($existait) {
            $c = include $fichier;
            if (!empty($c['password'])) {
                $this->assertStringNotContainsString($c['password'], $sortie);
            }
        }
        $this->assertSame($existait, is_file($fichier));
        $this->assertSame($avant, $existait ? file_get_contents($fichier) : null);
    }

    /**
     * Scénario: La base de développement ne peut pas servir de base de travail
     *   Étant donné la base utilisée par le poste de développement
     *   Quand le développeur demande de la préparer comme base de travail du schéma
     *   Alors la préparation est refusée, car la génération du schéma vide la base de travail
     */
    public function testDevelopmentDatabase_IsRefused()
    {
        $config = APPPATH . 'config/database.php';
        if (!is_file($config)) {
            $this->markTestSkipped('pas de base de développement configurée');
        }
        $db = array();
        $active_group = 'default';
        include $config;
        list($code, $sortie) = $this->lancer(array('--dry-run', '--database=' . $db['default']['database']));

        $this->assertSame(1, $code, $sortie);
        $this->assertStringContainsString('base de développement', $sortie);
        $this->assertStringNotContainsString('CREATE', $sortie);
    }

    /**
     * Scénario: Un nom de base ou de compte invalide est refusé
     *   Étant donné un nom qui contient des caractères interdits
     *   Quand le développeur l'utilise pour préparer la base de travail
     *   Alors la préparation est refusée sans rien envoyer au serveur de base de données
     */
    public function testInvalidName_IsRefused()
    {
        list($code, $sortie) = $this->lancer(array('--dry-run', "--user=x';drop"));

        $this->assertSame(2, $code, $sortie);
        $this->assertStringContainsString('nom invalide', $sortie);
        $this->assertStringNotContainsString('CREATE', $sortie);
    }
}
