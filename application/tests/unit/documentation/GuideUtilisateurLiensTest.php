<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Documentation utilisateur
 *
 * Contrôle un livrable : les pages du guide utilisateur, telles que GitHub les
 * affiche. Les ancres suivent la règle de GitHub : titre en minuscules, sans
 * ponctuation, espaces remplacés par des tirets.
 */
class GuideUtilisateurLiensTest extends TestCase
{
    private $racine;
    private $ancres = array();

    protected function setUp(): void
    {
        $this->racine = realpath(__DIR__ . '/../../../../doc/users');
    }

    /** Lignes d'une page, sans les blocs de code */
    private function lignes($page)
    {
        $lignes = array();
        $code = false;
        foreach (file($page, FILE_IGNORE_NEW_LINES) as $n => $ligne) {
            if (preg_match('/^\s*```/', $ligne)) {
                $code = !$code;
            } elseif (!$code) {
                $lignes[$n + 1] = $ligne;
            }
        }
        return $lignes;
    }

    private function ancres($page)
    {
        if (!isset($this->ancres[$page])) {
            $vues = array();
            $ancres = array();
            foreach ($this->lignes($page) as $ligne) {
                if (!preg_match('/^#{1,6}\s+(.*?)\s*#*\s*$/u', $ligne, $m)) {
                    continue;
                }
                $titre = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $m[1]);
                $titre = mb_strtolower(str_replace('*', '', $titre));
                $ancre = str_replace(' ', '-',
                    preg_replace('/[^\p{L}\p{M}\p{N}_\- ]/u', '', $titre));
                $rang = $vues[$ancre] ?? 0;
                $vues[$ancre] = $rang + 1;
                $ancres[] = $rang ? "$ancre-$rang" : $ancre;
            }
            $this->ancres[$page] = $ancres;
        }
        return $this->ancres[$page];
    }

    /** Liens internes du guide : array(origine, image ?, fichier, ancre) */
    private function liens()
    {
        $liens = array();
        $fichiers = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->racine,
                FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            if ($fichier->getExtension() !== 'md') {
                continue;
            }
            $page = $fichier->getPathname();
            foreach ($this->lignes($page) as $n => $ligne) {
                $ligne = preg_replace('/`[^`]*`/', '', $ligne);
                preg_match_all('/(!?)\[[^\]]*\]\(([^)\s]+)[^)]*\)/u',
                    $ligne, $trouves, PREG_SET_ORDER);
                foreach ($trouves as $t) {
                    if (preg_match('/^[a-z]+:/i', $t[2])) {
                        continue;
                    }
                    $cible = explode('#', rawurldecode($t[2]), 2);
                    $liens[] = array(
                        substr($page, strlen($this->racine) + 1)
                            . ":$n " . $t[2],
                        $t[1] === '!',
                        $cible[0] === '' ? $page
                            : dirname($page) . '/' . $cible[0],
                        $cible[1] ?? '');
                }
            }
        }
        return $liens;
    }

    /**
     * Scénario: Toutes les images du guide s'affichent
     *   Étant donné le guide utilisateur
     *   Quand un membre en lit les pages
     *   Alors aucune photo d'écran ni aucun schéma ne manque
     */
    public function testImagesOfTheGuideExist()
    {
        $images = array_filter($this->liens(), function ($l) {
            return $l[1];
        });
        $this->assertNotEmpty($images);
        $manquantes = array();
        foreach ($images as $l) {
            if (!is_file($l[2]) || !getimagesize($l[2])) {
                $manquantes[] = $l[0];
            }
        }
        $this->assertSame(array(), $manquantes, 'images manquantes');
    }

    /**
     * Scénario: Les liens et les tables des matières du guide mènent au bon endroit
     *   Étant donné le guide utilisateur
     *   Quand un membre clique sur un lien vers une page ou une partie du guide
     *   Alors cette page existe
     *   Et cette partie aussi
     */
    public function testLinksOfTheGuideLeadSomewhere()
    {
        $liens = array_filter($this->liens(), function ($l) {
            return !$l[1];
        });
        $this->assertNotEmpty($liens);
        $casses = array();
        foreach ($liens as $l) {
            if (!file_exists($l[2]) || ($l[3] !== ''
                && substr($l[2], -3) === '.md'
                && !in_array($l[3], $this->ancres(realpath($l[2])), true))) {
                $casses[] = $l[0];
            }
        }
        $this->assertSame(array(), $casses, 'liens cassés');
    }
}
