<?php

/**
 * Retrait des réservations créées par un test.
 *
 * Enregistrer une réservation laisse aussi des lignes dans la file de
 * l'agenda Google et dans le journal des rappels : elles sont retirées avec
 * elle, même si le test a déjà supprimé la réservation.
 */
trait NettoyageReservations
{
    private function retirer_reservations($db, array $ids)
    {
        foreach ($ids as $id) {
            foreach (array('reservation_reminder_log' => 'reservation_id',
                'agenda_google_file' => 'reservation_id',
                'reservations' => 'id') as $table => $champ) {
                $db->where($champ, $id)->delete($table);
            }
        }
    }
}
