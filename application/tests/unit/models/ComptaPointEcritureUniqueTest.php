<?php

use PHPUnit\Framework\TestCase;

/**
 * @feature Comptabilité
 *
 * Garde-fou du verrou des exercices clos : hors de leur modèle, aucun code
 * n'écrit dans la table des écritures ni dans celles des clôtures. Une écriture
 * directe échapperait à la date de gel ou à l'historique sans qu'aucun essai ne le montre, car il faudrait connaître
 * d'avance la fonction fautive.
 */
class ComptaPointEcritureUniqueTest extends TestCase
{
    /** table => seul fichier autorisé à y écrire, relatif à application/ */
    private const TABLES = array(
        'ecritures' => 'models/ecritures_model.php',
        'clotures' => 'models/clotures_model.php',
        'clotures_soldes' => 'models/clotures_model.php',
        'clotures_ecarts' => 'models/clotures_model.php',
        'clotures_historique' => 'models/clotures_model.php',
    );

    /** Historique des schémas, tests, journaux, bibliothèques externes */
    private const IGNORES = array('migrations', 'tests', 'logs',
        'third_party', 'cache');

    private function motifs($table)
    {
        return array(
            '/->\s*(update|insert|delete|replace|insert_batch|update_batch'
                . '|truncate|empty_table)\s*\(\s*[\'"]' . $table . '[\'"]/i',
            '/\b(UPDATE|INSERT\s+(IGNORE\s+)?INTO|DELETE\s+FROM'
                . '|REPLACE\s+INTO|TRUNCATE(\s+TABLE)?)\s+`?' . $table
                . '`?(?![\w])/i',
        );
    }

    private function directes($source, $table)
    {
        $lignes = array();
        foreach ($this->motifs($table) as $motif) {
            preg_match_all($motif, $source, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as $trouve) {
                $lignes[] = substr_count($source, "\n", 0, $trouve[1]) + 1;
            }
        }
        return $lignes;
    }

    /**
     * Scénario: Toute opération comptable passe par le verrou des exercices clos
     *   Étant donné toutes les fonctions de l'application
     *   Quand on cherche celles qui enregistrent ou suppriment des écritures ou des clôtures
     *   Alors toutes passent par le point qui contrôle la date de gel et tient l'historique
     */
    public function testEntriesAreWrittenInOnePlace()
    {
        $racine = realpath(APPPATH);
        $fichiers = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($racine,
                    FilesystemIterator::SKIP_DOTS),
                function ($f) {
                    return !($f->isDir() && in_array($f->getFilename(),
                        self::IGNORES, true));
                }));
        $trouves = array();
        foreach ($fichiers as $f) {
            if ($f->getExtension() !== 'php' || !is_readable($f)) {
                continue;
            }
            $chemin = substr($f->getPathname(), strlen($racine) + 1);
            $source = file_get_contents($f);
            foreach (self::TABLES as $table => $autorise) {
                if ($chemin !== $autorise) {
                    foreach ($this->directes($source, $table) as $ligne) {
                        $trouves[] = "$chemin:$ligne ($table)";
                    }
                }
            }
        }
        $this->assertSame(array(), $trouves, 'Passer par le modèle.');
    }

    /**
     * Scénario: Une opération qui contourne le verrou est repérée
     *   Étant donné une fonction qui enregistre une écriture sans contrôle
     *   Quand le garde-fou l'examine
     *   Alors il la signale
     *   Mais il ne signale pas une simple consultation
     */
    public function testDirectWritesAreDetected()
    {
        foreach (array(
            "\$this->db->insert('ecritures', \$d);",
            "\$this->db->where('id', 1)\n  ->delete('ecritures');",
            '$db->query("UPDATE ecritures SET montant = 1");',
            "DELETE FROM `ecritures` WHERE id = 1") as $source) {
            $this->assertNotEmpty(
                $this->directes($source, 'ecritures'), $source);
        }
        foreach (array("\$this->db->get('ecritures')",
            'SELECT * FROM ecritures') as $source) {
            $this->assertEmpty(
                $this->directes($source, 'ecritures'), $source);
        }
    }
}
