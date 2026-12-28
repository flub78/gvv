<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Actions qui modifient des données : un lien suivi par un utilisateur
 * connecté ne les déclenche pas. Requêtes HTTP réelles, sur des
 * enregistrements qui n'existent pas.
 *
 * @feature Authentification et autorisations
 */
class ActionsParLienTest extends TestCase
{
    use ComptesDeTest;

    /**
     * Scénario: Un lien piégé ne supprime ni ne modifie rien
     *   Étant donné un administrateur du club connecté
     *   Quand il suit un lien qui demande une suppression ou un changement d'état
     *   Alors la demande est refusée parce qu'elle ne vient pas d'un bouton de l'application
     */
    public function testLinksCannotTriggerActions()
    {
        $cookie = $this->connecter_role('club-admin');
        $id = 999999999;
        foreach (array('admin/delete_backup/inexistant.zip',
                'admin/restore_from_backup/inexistant.zip',
                'admin/restore_media_from_backup/inexistant.zip',
                "authorization/delete_role/$id", "calendar/delete/$id/json",
                "formation_inscriptions/reactiver/$id",
                "formation_seances/delete/$id",
                "formation_seances_theoriques/delete/$id",
                "formation_seances_theoriques/ajax_delete_attachment/$id",
                "forms_admin/delete/$id", "forms_admin/config_delete/$id",
                "licences/set/{$this->prefixe}/1990/0",
                "licences/switch_it/{$this->prefixe}/1990/0",
                "maintenance_dossiers/suspend/$id",
                "maintenance_dossiers/reactivate/$id",
                "maintenance_dossiers/close/$id",
                "maintenance_dossiers/abandon/$id",
                "maintenance_equipements/deactivate/$id",
                "maintenance_equipements/reactivate/$id",
                "maintenance_programmes/deactivate/$id",
                "maintenance_programmes/reactivate/$id",
                "shortcuts_admin/delete/$id", "shortcuts_admin/toggle/$id",
                "vols_decouverte_looks/delete/$id",
                "vols_decouverte_looks/set_default/$id") as $lien) {
            $this->assertSame(405,
                $this->ouvrir($lien, $cookie)['status'], $lien);
        }
    }
}
