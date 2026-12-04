<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Migration_references_fichiers.php';

/**
 * Migration 187 : références de fichiers enregistrées en forme canonique
 *
 * Les chemins de fichiers enregistrés en base deviennent relatifs à la racine
 * de leur type (uploads ou storage) : « ./uploads/documents/x.pdf » devient
 * « documents/x.pdf ». Le code les résout par Gvv_storage, qui accepte aussi,
 * de façon permanente, les formes historiques (sauvegardes anciennes).
 *
 * Mécanisme (valeurs d'origine conservées dans migration_187_references pour
 * la descente) : Migration_references_fichiers.
 *
 * @see doc/plans/multitenant_plan.md §3.4.3
 * @see doc/design_notes/multitenant_detailed_design.md §1.4, §1.6 phase 3
 */
class Migration_References_fichiers_relatives extends Migration_references_fichiers {

    const BACKUP_TABLE = 'migration_187_references';
    /** Numéro affiché dans le journal */
    const NUMBER = 187;

    /**
     * table => [clé primaire, [colonne => [type, préfixe historique, condition SQL facultative]]]
     * Le préfixe sert à la descente des valeurs écrites après la montée ; la
     * condition limite les lignes traitées (colonne générique).
     */
    public static function columns() {
        return array(
            'attachments'           => array('id', array(
                'file'        => array('uploads', './uploads/'),
                'file_backup' => array('uploads', './uploads/'),
            )),
            'archived_documents'    => array('id', array(
                'file_path'   => array('uploads', './uploads/'),
            )),
            'newsletters'           => array('id', array(
                'pdf_path'    => array('uploads', './uploads/'),
                'draft_path'  => array('storage', null),
            )),
            'form_submission_files' => array('id', array(
                'storage_path' => array('uploads', 'uploads/'),
            )),
            'vols_decouverte_looks' => array('id', array(
                'fond_recto_path' => array('uploads', 'uploads/'),
                'fond_verso_path' => array('uploads', 'uploads/'),
            )),
            'membres'               => array('mlogin', array(
                'signature_path' => array('uploads', 'uploads/'),
            )),
            'acceptance_items'      => array('id', array(
                'pdf_path'    => array('uploads', 'uploads/'),
            )),
        );
    }
}
