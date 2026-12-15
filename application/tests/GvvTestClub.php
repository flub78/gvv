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
