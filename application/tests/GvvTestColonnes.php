<?php

/**
 * Relevé et remise de colonnes, pour les tests de migration qui annulent
 * une migration puis la réappliquent sur la base du club testé.
 *
 * Supprimer une colonne efface ce qu'elle contient, et la recréer la place
 * en fin de table. Relever avant l'annulation, puis remettre une fois la
 * migration réappliquée, rend la table telle que le test l'a trouvée :
 * même place et même définition des colonnes, mêmes valeurs ligne par
 * ligne (identifiées par la clé primaire).
 *
 * Les valeurs sont écrites par une requête explicite : la base simulée des
 * tests écrirait NULL à la place d'une chaîne vide.
 */
class GvvTestColonnes
{
    /**
     * Relève les colonnes d'une table qui existent encore. Renvoie null si
     * aucune n'existe, ou si la table n'existe pas ou n'a pas de clé
     * primaire.
     */
    public static function relever($db, $table, array $colonnes)
    {
        if (!$db->table_exists($table)) {
            return null;
        }
        $places = self::places($db, $table, $colonnes);
        $cles = array_column($db->query(
            "SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "
            . $db->escape($table) . " AND CONSTRAINT_NAME = 'PRIMARY'
              ORDER BY ORDINAL_POSITION")->result_array(), 'COLUMN_NAME');
        if (!$places || !$cles) {
            return null;
        }
        $liste = array_merge($cles, array_keys($places));
        $lignes = $db->query('SELECT `' . implode('`, `', $liste)
            . "` FROM `$table`")->result_array();
        return array('table' => $table, 'cles' => $cles,
            'places' => $places, 'lignes' => $lignes);
    }

    /**
     * Remet la place, la définition et les valeurs relevées. Les colonnes
     * doivent exister de nouveau (migration réappliquée).
     */
    public static function remettre($db, $releve)
    {
        if ($releve === null) {
            return;
        }
        $table = $releve['table'];
        foreach ($releve['places'] as $place) {
            $position = $place['apres'] === null
                ? 'FIRST' : "AFTER `{$place['apres']}`";
            $db->query("ALTER TABLE `$table` MODIFY COLUMN "
                . "{$place['definition']} $position");
        }
        foreach ($releve['lignes'] as $ligne) {
            $valeurs = array();
            $conditions = array();
            foreach ($ligne as $colonne => $valeur) {
                $sql = $valeur === null ? 'NULL' : $db->escape($valeur);
                if (in_array($colonne, $releve['cles'], true)) {
                    $conditions[] = "`$colonne` = $sql";
                } else {
                    $valeurs[] = "`$colonne` = $sql";
                }
            }
            $db->query("UPDATE `$table` SET " . implode(', ', $valeurs)
                . ' WHERE ' . implode(' AND ', $conditions));
        }
    }

    /**
     * Définition et colonne précédente de chaque colonne relevée, dans
     * l'ordre de la table : remises dans cet ordre, elles reprennent leur
     * place.
     */
    private static function places($db, $table, array $colonnes)
    {
        $create = array_values($db->query("SHOW CREATE TABLE `$table`")
            ->row_array())[1];
        $places = array();
        $precedente = null;
        foreach (explode("\n", $create) as $ligne) {
            if (!preg_match('/^\s*`([^`]+)`/', $ligne, $m)) {
                continue;
            }
            if (in_array($m[1], $colonnes, true)) {
                $places[$m[1]] = array(
                    'definition' => rtrim(trim($ligne), ','),
                    'apres' => $precedente);
            }
            $precedente = $m[1];
        }
        return $places;
    }
}
