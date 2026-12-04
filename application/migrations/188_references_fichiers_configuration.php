<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Migration_references_fichiers.php';

/**
 * Migration 188 : références de fichiers oubliées par la migration 187
 *
 * Même mécanisme que la migration 187 (Migration_references_fichiers) (forme canonique relative au type
 * « uploads », valeurs d'origine conservées pour la descente), pour :
 * - configuration.file : fichiers déposés depuis la page Configuration ;
 * - configuration.valeur des fonds et mises en page de cartes de membre
 *   (clés carte_recto_<année>, carte_verso_<année>, carte_layout_<année>) ;
 * - vols_decouverte.pdf_path : bons de vol de découverte générés.
 *
 * @see doc/plans/multitenant_plan.md §3.6 étape 7
 */
class Migration_References_fichiers_configuration extends Migration_references_fichiers {

    const BACKUP_TABLE = 'migration_188_references';
    const NUMBER = 188;

    public static function columns() {
        return array(
            'configuration'   => array('id', array(
                'file'   => array('uploads', './uploads/'),
                // Colonne générique : seules les clés des cartes de membre
                // portent une référence de fichier
                'valeur' => array('uploads', 'uploads/',
                    "cle LIKE 'carte\\_recto\\_%' OR cle LIKE 'carte\\_verso\\_%' OR cle LIKE 'carte\\_layout\\_%'"),
            )),
            'vols_decouverte' => array('id', array(
                'pdf_path' => array('uploads', 'uploads/'),
            )),
        );
    }
}
