<?php

/**
 * Documents des membres créés par un test, pour les tests d'alarmes.
 *
 * Un club peut exiger un document de tous ses pilotes (type obligatoire) :
 * chaque membre créé par un test y reçoit alors une alarme « document
 * manquant » qui n'a rien à voir avec ce que le test vérifie. Donner à ces
 * membres un document valide de chaque type obligatoire du club les rend
 * indépendants des réglages du club, sans les modifier.
 *
 * Les documents disparaissent avec les membres (suppression en cascade).
 */
class GvvTestDocuments
{
    /**
     * Ajoute à chaque membre un document approuvé, sans date d'expiration,
     * de chaque type de document obligatoire pour les pilotes.
     */
    public static function couvrir_obligatoires($db, array $logins)
    {
        $types = $db->query(
            "SELECT id FROM document_types
              WHERE active = 1 AND scope = 'pilot' AND required = 1")
            ->result_array();
        foreach ($logins as $login) {
            foreach ($types as $type) {
                $db->insert('archived_documents', array(
                    'document_type_id' => $type['id'],
                    'pilot_login' => $login,
                    'file_path' => 'test/document_obligatoire.pdf',
                    'original_filename' => 'document_obligatoire.pdf',
                    'uploaded_by' => 'test',
                    'uploaded_at' => date('Y-m-d H:i:s'),
                    'is_current_version' => 1,
                    'validation_status' => 'approved',
                ));
            }
        }
    }
}
