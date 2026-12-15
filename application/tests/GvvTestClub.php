<?php

/**
 * Ce que le club testé a ou n'a pas, pour les tests qui ne s'appliquent
 * qu'à certains clubs (pendant de playwright/tests/helpers/clubDonnees.js).
 *
 * Un tel test est sauté, avec un motif lisible, quand le club ne s'y prête
 * pas ; il reste exécuté sur les clubs qui s'y prêtent :
 *
 *   if ($motif = GvvTestClub::sans_sections($db, 'Planeur', 'Avion')) {
 *       $this->markTestSkipped($motif);
 *   }
 */
class GvvTestClub
{
    /** Noms des sections du club, sans la section « toutes sections » (id 0) */
    public static function sections($db)
    {
        return array_column($db->query(
            'SELECT nom FROM sections WHERE id <> 0 ORDER BY id')
            ->result_array(), 'nom');
    }

    /**
     * Identifiants des sections du club, dans l'ordre, sans la section
     * « toutes sections » (id 0), limités aux $n premiers si $n est donné.
     *
     * @return int[]
     */
    public static function sections_ids($db, $n = null)
    {
        $sql = 'SELECT id FROM sections WHERE id <> 0 ORDER BY id'
            . ($n === null ? '' : ' LIMIT ' . (int) $n);
        return array_map('intval',
            array_column($db->query($sql)->result_array(), 'id'));
    }

    /** Première section du club (id 0 exclu), ou null s'il n'en a pas */
    public static function premiere_section($db)
    {
        $ids = self::sections_ids($db, 1);
        return $ids ? $ids[0] : null;
    }

    /**
     * Section principale du club, la première dans l'ordre d'affichage : celle
     * où bin/create_test_users.sh donne leurs rôles aux comptes de test dans
     * un club qui a ses propres sections. Null s'il n'en a pas.
     */
    public static function section_principale($db)
    {
        $row = $db->query('SELECT id FROM sections WHERE id <> 0
            ORDER BY ordre_affichage IS NULL, ordre_affichage, id LIMIT 1')
            ->row_array();
        return $row ? (int) $row['id'] : null;
    }

    /**
     * Motif de saut si l'une des sections nommées manque, sinon null.
     * Les comptes de test (bin/create_test_users.sh) ne sont répartis entre
     * Planeur, ULM, Avion et Général que dans un club qui a ces sections.
     */
    public static function sans_sections($db, ...$noms)
    {
        $manquantes = array_diff($noms, self::sections($db));
        return $manquantes
            ? "le club n'a pas de section " . implode(', ', $manquantes)
            : null;
    }

    /** Motif de saut si le club a moins de deux sections, sinon null */
    public static function sans_plusieurs_sections($db)
    {
        $sections = self::sections($db);
        return count($sections) < 2
            ? "le club n'a qu'une section (" . (implode(', ', $sections) ?: 'aucune') . ')'
            : null;
    }
}
