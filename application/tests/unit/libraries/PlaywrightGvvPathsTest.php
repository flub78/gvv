<?php

use PHPUnit\Framework\TestCase;

/**
 * Garde-fou des tests Playwright (plan multi-clubs, lot 2 étape 6).
 *
 * Les fichiers du club (déposés, sauvegardes, journaux, stockage interne)
 * sont dans le code ou dans la racine de données selon l'instance. Une spec
 * qui construit leur chemin à partir du code se trompe d'emplacement dès que
 * paths.php existe : sur gvv.net, forms-stamp-smoke a ainsi sauvegardé un
 * fichier absent, puis supprimé le vrai tampon du club sans le remettre.
 * Les specs passent par helpers/gvvPaths.js (clubPath, ou hostedClubPath
 * pour un autre club de la plateforme), seul fichier qui connaît les
 * emplacements.
 *
 * Le contrôle porte sur le texte des specs : il n'a pas d'équivalent par le
 * comportement, puisqu'une spec fautive passe quand les fichiers sont encore
 * dans le code.
 *
 * @feature Stockage des fichiers
 */
class PlaywrightGvvPathsTest extends TestCase
{
    /** Répertoires de playwright/ non contrôlés : dépendances et résultats */
    const EXCLUDED_DIRS = array('node_modules', 'test-results', 'playwright-report', 'blob-report', '.auth');

    /** Fichier qui définit les emplacements */
    const EXCLUDED_FILES = array('tests/helpers/gvvPaths.js');

    /**
     * Violations trouvées dans le source d'une spec : « ligne : extrait ».
     *
     * Est fautif un chemin disque qui désigne uploads/, backups/,
     * application/logs ou application/storage, construit par path.join ou
     * path.resolve, accolé à __dirname, GVV_ROOT ou process.cwd(), passé à
     * une fonction de fs, ou écrit en absolu. Les arguments de clubPath(),
     * hostedClubPath() et refPath(), les URL demandées au serveur et les références
     * enregistrées en base ne sont pas des chemins disque.
     *
     * @param string $source
     * @return string[]
     */
    public static function violations($source)
    {
        $lines = explode("\n", $source);
        foreach ($lines as $i => $line) {
            if (preg_match('#^\s*(\*|//|/\*)#', $line)) {
                $lines[$i] = '';
            }
        }
        $text = self::without_calls(implode("\n", $lines), 'clubPath');
        $text = self::without_calls($text, 'hostedClubPath');
        $text = self::without_calls($text, 'refPath');

        $found = array();
        // Appels path.join / path.resolve, éventuellement sur plusieurs lignes
        $offset = 0;
        while (preg_match('#\bpath\.(join|resolve)\s*\(#', $text, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $end = self::closing_paren($text, $start + strlen($m[0][0]) - 1);
            $arguments = substr($text, $start, $end - $start + 1);
            if (self::designates_club_files(self::literals($arguments))) {
                $found[substr_count($text, "\n", 0, $start) + 1] = true;
            }
            $offset = $start + strlen($m[0][0]);
        }
        // Concaténations, fonctions de fs et chemins absolus, ligne par ligne
        foreach (explode("\n", $text) as $i => $line) {
            $literals = self::literals($line);
            $anchored = preg_match('#__dirname|\bGVV_ROOT\b|process\.cwd\(\)|\bfs\.\w+\(#', $line)
                && self::designates_club_files($literals);
            $absolute = false;
            foreach ($literals as $literal) {
                if (preg_match('#^(/var/www|/home)/#', $literal) && self::designates_club_files(array($literal))) {
                    $absolute = true;
                }
            }
            if ($anchored || $absolute) {
                $found[$i + 1] = true;
            }
        }

        ksort($found);
        $source_lines = explode("\n", $source);
        $result = array();
        foreach (array_keys($found) as $number) {
            $result[] = $number . ' : ' . trim($source_lines[$number - 1]);
        }
        return $result;
    }

    /** Remplace les arguments des appels à $function par rien */
    private static function without_calls($text, $function)
    {
        $offset = 0;
        while (preg_match('#\b' . $function . '\s*\(#', $text, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $open = $m[0][1] + strlen($m[0][0]) - 1;
            $close = self::closing_paren($text, $open);
            // Les sauts de ligne sont gardés pour conserver les numéros de ligne
            $inside = preg_replace('#[^\n]#', ' ', substr($text, $open + 1, $close - $open - 1));
            $text = substr($text, 0, $open + 1) . $inside . substr($text, $close);
            $offset = $open + 1;
        }
        return $text;
    }

    /** Position de la parenthèse qui ferme celle ouverte en $open */
    private static function closing_paren($text, $open)
    {
        $depth = 0;
        $quote = null;
        for ($i = $open, $n = strlen($text); $i < $n; $i++) {
            $c = $text[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }
            } elseif ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')' && --$depth === 0) {
                return $i;
            }
        }
        return $n - 1;
    }

    /** Chaînes littérales d'un extrait de source */
    private static function literals($code)
    {
        preg_match_all('#([\'"`])((?:\\\\.|(?!\1).)*)\1#s', $code, $m);
        return $m[2];
    }

    /**
     * Les morceaux de chemin, mis bout à bout, passent par un répertoire de
     * fichiers du club.
     */
    private static function designates_club_files(array $literals)
    {
        $segments = array();
        foreach ($literals as $literal) {
            foreach (explode('/', $literal) as $segment) {
                if ($segment !== '' && $segment !== '.') {
                    $segments[] = $segment;
                }
            }
        }
        foreach ($segments as $i => $segment) {
            if ($segment === 'uploads' || $segment === 'backups') {
                return true;
            }
            if ($segment === 'application' && isset($segments[$i + 1])
                && in_array($segments[$i + 1], array('logs', 'storage'), true)) {
                return true;
            }
        }
        return false;
    }

    /** Fichiers JavaScript de playwright/, chemin relatif => source */
    private function specs()
    {
        $root = dirname(__DIR__, 4) . '/playwright/';
        $files = array();
        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            function ($file) {
                return !($file->isDir() && in_array($file->getFilename(), self::EXCLUDED_DIRS, true));
            }));
        foreach ($iterator as $file) {
            $relative = substr($file->getPathname(), strlen($root));
            if (substr($relative, -3) === '.js' && !in_array($relative, self::EXCLUDED_FILES, true)) {
                $files[$relative] = file_get_contents($file->getPathname());
            }
        }
        ksort($files);
        return $files;
    }

    /**
     * Scénario: Les tests de bout en bout trouvent les fichiers du club là où ils sont
     *   Étant donné les tests de bout en bout de l'application
     *   Quand l'un d'eux prépare, lit, sauvegarde ou supprime un fichier du club
     *   Alors il le cherche à l'emplacement du club, que les fichiers soient encore
     *     dans le code ou déjà dans la racine des données
     *   Et jamais à l'ancien emplacement écrit dans le test
     */
    public function testSpecsBuildClubPathsThroughGvvPaths()
    {
        $specs = $this->specs();
        $this->assertArrayHasKey('tests/forms-stamp-smoke.spec.js', $specs, 'les specs Playwright sont introuvables');
        $violations = array();
        foreach ($specs as $file => $source) {
            foreach (self::violations($source) as $violation) {
                $violations[] = "playwright/$file:$violation";
            }
        }
        $this->assertSame(array(), $violations,
            "Chemins vers les fichiers du club construits à partir du code (utiliser clubPath() de helpers/gvvPaths.js) :\n"
            . implode("\n", $violations));
    }

    /**
     * Scénario: Le contrôle reconnaît un test qui vise l'ancien emplacement
     *   Étant donné des tests qui désignent les fichiers déposés, les sauvegardes
     *     ou les journaux par leur emplacement dans le code
     *   Quand le contrôle les examine
     *   Alors chacun est signalé
     *   Mais un test qui demande un fichier au serveur par son adresse, enregistre
     *     une référence de fichier en base, lit une image livrée avec l'application
     *     ou passe par l'emplacement du club, le sien ou celui d'un autre club
     *     de la plateforme, n'est pas signalé
     */
    public function testViolationsDetection()
    {
        $fautifs = array(
            "const STAMP_DIR = path.join(GVV_ROOT, 'uploads', 'formulaires', '.tampons');",
            "const dir = path.resolve(__dirname, '../../uploads/motd');",
            "const dir = path.join(\n    __dirname, '..', '..',\n    'backups');",
            "const log = __dirname + '/../../application/logs/log.php';",
            "fs.unlinkSync('./uploads/photos/x.png');",
            "const uploads = path.join(T.dataRoot, 'clubs', CLUB, 'uploads');",
            "const LOGS = '/var/www/html/gvv.net/application/logs';",
            "const S = path.join(GVV_ROOT, 'application', 'storage');",
        );
        foreach ($fautifs as $source) {
            $this->assertNotEmpty(self::violations($source), "non signalé : $source");
        }

        $corrects = array(
            "const response = await request.get('/uploads/' + docRef);",
            "VALUES (?, 'fixture.pdf', ?, 'uploads/documents/test/fixture.pdf', 1)",
            "const FOND = path.resolve(__dirname, '../../assets/images/gvv_icon_64.png');",
            "const DIR = clubPath('uploads', 'reponses', String(id));",
            "fs.unlinkSync(path.join(clubPath('uploads', 'reponses'), f));",
            "fs.existsSync(clubPath('uploads',\n  'motd', name))",
            "const uploads = hostedClubPath(CLUB, 'uploads');",
            "fs.statSync(hostedClubPath('test-restau', 'backups'))",
            "fs.rmSync(refPath('uploads', piece.file), { force: true });",
            "const PDF = path.join(__dirname, '..', '..', 'application', 'tests', 'data', 'small.pdf');",
            "// ancien emplacement : path.join(GVV_ROOT, 'uploads')",
        );
        foreach ($corrects as $source) {
            $this->assertSame(array(), self::violations($source), "signalé à tort : $source");
        }
    }
}
