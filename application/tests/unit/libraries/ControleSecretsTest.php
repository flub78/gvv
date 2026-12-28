<?php

use PHPUnit\Framework\TestCase;

/**
 * Contrôle avant commit, essayé dans un dépôt jetable. Les faux secrets sont
 * composés à l'exécution : écrits d'un bloc, ils seraient refusés ici aussi.
 *
 * @feature Socle technique
 */
class ControleSecretsTest extends TestCase
{
    private $depot;

    protected function setUp(): void
    {
        $this->depot = sys_get_temp_dir() . '/gvv_secrets_' . uniqid();
        mkdir($this->depot, 0700);
        $this->git('init -q');
        $this->deposer('lisez-moi.txt', "Bonjour\n");
        $this->git('commit -q -m depart');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->depot));
    }

    private function git($arguments)
    {
        exec('cd ' . escapeshellarg($this->depot) . ' && git'
            . ' -c user.name=Essai -c user.email=essai@example.org'
            . ' -c core.hooksPath=/dev/null -c commit.gpgsign=false '
            . $arguments . ' 2>&1', $sortie, $code);
        $this->assertSame(0, $code, implode("\n", $sortie));
        return implode("\n", $sortie);
    }

    private function deposer($chemin, $contenu)
    {
        @mkdir(dirname("$this->depot/$chemin"), 0700, true);
        file_put_contents("$this->depot/$chemin", $contenu);
        $this->git('add ' . escapeshellarg($chemin));
    }

    /** @return array code de retour et sortie */
    private function controler($arguments = '--index')
    {
        exec('cd ' . escapeshellarg($this->depot) . ' && '
            . escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(dirname(__DIR__, 4)
                . '/bin/controle_secrets.php')
            . " $arguments 2>&1", $sortie, $code);
        return array($code, implode("\n", $sortie));
    }

    private function faux_secret()
    {
        return 'q7Rz' . '2LmX9' . 'vTb4Kw8';
    }

    /**
     * Scénario: Un secret écrit dans un fichier empêche le commit
     *   Étant donné un fichier contenant un mot de passe, une clé privée ou une clé d'accès à un service
     *   Quand le développeur veut l'enregistrer dans le dépôt
     *   Alors l'enregistrement est refusé, avec le fichier et la ligne en cause
     *   Et le secret n'est pas répété dans le message
     */
    public function testSecretsAreRefused()
    {
        $secret = $this->faux_secret();
        foreach (array(
            "\$config['client_secret'] = '$secret';",
            "const DB = { password: \"$secret\" };",
            '-----BEGIN RSA ' . 'PRIVATE KEY-----',
            'cle = AIza' . str_repeat('aB3', 11) . 'xy',
            'mysql' . '://' . "gvv:$secret" . '@' . 'exemple.org/base',
        ) as $ligne) {
            $this->deposer('reglage.php', "<?php\n\n$ligne\n");
            list($code, $sortie) = $this->controler();
            $this->assertSame(1, $code, $sortie);
            $this->assertStringContainsString('reglage.php:3', $sortie);
            $this->assertStringNotContainsString($secret, $sortie);
        }
    }

    /**
     * Scénario: Une base de données, une liste de mots de passe ou un document privé en clair empêche le commit
     *   Étant donné une sauvegarde de base, même compressée, une liste de mots de passe ou un document d'audit non chiffré
     *   Quand le développeur veut l'enregistrer dans le dépôt
     *   Alors l'enregistrement est refusé
     *   Mais le schéma initial de l'installation est accepté
     */
    public function testDatabasesAndPrivateDocumentsAreRefused()
    {
        foreach (array('gvv.sql', 'copie/gvv.sql.gz', 'backup_2026.zip',
            'htpasswords.txt', 'acces/.htpasswd',
            'doc/audit-securite/constat.md') as $fichier) {
            $this->deposer($fichier, "Contenu\n");
            list($code, $sortie) = $this->controler();
            $this->assertSame(1, $code, $fichier);
            $this->assertStringContainsString($fichier, $sortie);
            $this->git('rm -q --cached ' . escapeshellarg($fichier));
        }
        $this->deposer('install/gvv_init.sql', "-- MySQL dump\n");
        $this->deposer('doc/audit-securite/constat.md',
            "\0GITCRYPT\0" . "abc\n");
        $this->assertSame(0, $this->controler()[0]);
    }

    /**
     * Scénario: Le travail courant n'est pas gêné
     *   Étant donné un texte qui parle de mots de passe, une valeur d'exemple déclarée sans danger et un secret déjà présent dans le dépôt
     *   Quand le développeur enregistre une modification
     *   Alors elle est acceptée
     */
    public function testOrdinaryChangesAreAccepted()
    {
        $secret = $this->faux_secret();
        $this->deposer('ancien.php', "\$token = '$secret';\n");
        $this->git('commit -q -m ancien');
        $this->deposer('ancien.php', "\$token = '$secret';\n\$n = 1;\n");
        $this->deposer('page.php', "\$lang['password'] = 'Mot de passe';\n"
            . "\$password = \$_POST['password'];\n"
            . "\$token = 'https://exemple.org/oauth2/v4/token';\n"
            . "\$token = '$secret'; // secret-autorise\n");
        list($code, $sortie) = $this->controler();
        $this->assertSame(0, $code, $sortie);
    }

    /**
     * Scénario: Un secret retiré ensuite est quand même signalé
     *   Étant donné une branche où un secret a été enregistré puis retiré
     *   Quand la branche est contrôlée avant sa fusion
     *   Alors le secret est signalé, car l'historique le garde
     */
    public function testEveryCommitOfABranchIsChecked()
    {
        $depart = $this->git('rev-parse HEAD');
        $this->deposer('a.php', "\$token = '" . $this->faux_secret() . "';\n");
        $this->git('commit -q -m ajout');
        $this->deposer('a.php', "\$token = lire();\n");
        $this->git('commit -q -m retrait');
        $this->assertSame(1, $this->controler("--commits $depart..HEAD")[0]);
        $this->assertSame(0, $this->controler('--commits HEAD~1..HEAD')[0]);
    }
}
