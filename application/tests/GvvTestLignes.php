<?php

/**
 * Relevé et remise de lignes existantes, pour les tests qui modifient des
 * lignes qu'ils n'ont pas créées dans la base du club testé : soldes des
 * comptes mis à jour par une écriture, réglage réécrit par le test...
 *
 * Les lignes sont remises colonne par colonne, par leur identifiant, et
 * seulement celles qui ont changé : leur date de modification reste celle
 * d'avant. Les valeurs sont écrites par une requête explicite : la base
 * simulée des tests écrirait NULL à la place d'une chaîne vide.
 */
class GvvTestLignes
{
    /**
     * Relève les lignes d'une table qui vérifient une condition SQL.
     * La table doit avoir une colonne id.
     */
    public static function relever($db, $table, $condition = '1 = 1')
    {
        $lignes = array();
        foreach ($db->query("SELECT * FROM `$table` WHERE $condition")
            ->result_array() as $ligne) {
            $lignes[$ligne['id']] = $ligne;
        }
        return array('table' => $table, 'condition' => $condition,
            'lignes' => $lignes);
    }

    /**
     * Remet les lignes relevées qui ont changé depuis. Avec
     * $supprimer_nouvelles, supprime aussi les lignes apparues depuis qui
     * vérifient la même condition (réglage créé par le test).
     */
    public static function remettre($db, $releve, $supprimer_nouvelles = false)
    {
        $table = $releve['table'];
        if ($supprimer_nouvelles) {
            $connus = array_map(array($db, 'escape'),
                array_map('strval', array_keys($releve['lignes'])));
            $db->query("DELETE FROM `$table` WHERE {$releve['condition']}"
                . ($connus ? ' AND id NOT IN (' . implode(', ', $connus) . ')' : ''));
        }
        foreach ($releve['lignes'] as $id => $ligne) {
            $actuelle = $db->query("SELECT * FROM `$table` WHERE id = "
                . $db->escape($id))->row_array();
            if (!$actuelle || $actuelle == $ligne) {
                continue;
            }
            $valeurs = array();
            foreach ($ligne as $colonne => $valeur) {
                $valeurs[] = "`$colonne` = "
                    . ($valeur === null ? 'NULL' : $db->escape($valeur));
            }
            $db->query("UPDATE `$table` SET " . implode(', ', $valeurs)
                . ' WHERE id = ' . $db->escape($id));
        }
    }
}
