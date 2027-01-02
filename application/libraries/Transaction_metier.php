<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Exécute un traitement en entier, ou pas du tout.
 *
 * Avec CodeIgniter 2, trans_start() ne compte pas le premier niveau : une
 * transaction ouverte dans une autre valide tout ce qui la précède. Ici, le
 * niveau est tenu explicitement : seul le traitement le plus externe valide
 * ou annule. Les trans_start()/trans_complete() des modèles appelés ne font
 * alors que compter les niveaux.
 *
 * Une exception ou une erreur SQL, à n'importe quel niveau, annule
 * l'ensemble, même si le traitement englobant l'intercepte.
 *
 * Le traitement ne doit ni rediriger ni terminer le script : tout serait
 * annulé.
 */
class Transaction_metier
{
    /** Traitements en cours, emboîtés */
    private static $niveaux = 0;
    /** Actions en attente de la validation */
    private static $apres = array();

    /**
     * Exécute une action impossible à annuler, comme supprimer un fichier,
     * seulement quand tout est enregistré ; jamais si tout est annulé. Hors
     * d'un traitement, elle est exécutée aussitôt.
     */
    public static function apres_validation(callable $action)
    {
        if (self::$niveaux > 0) {
            self::$apres[] = $action;
        } else {
            $action();
        }
    }

    /**
     * @param object $db connexion CodeIgniter
     * @param callable $traitement
     * @return mixed ce que renvoie le traitement
     * @throws Transaction_annulee une erreur SQL a tout annulé
     * @throws Throwable l'exception du traitement, après annulation
     */
    public static function executer($db, callable $traitement)
    {
        $externe = ((int) $db->_trans_depth === 0);
        $db->trans_start();
        if ($externe) {
            // Une erreur antérieure au traitement ne le concerne pas
            $db->_trans_status = TRUE;
            $db->_trans_depth = 1;
        }
        $niveau = (int) $db->_trans_depth;
        self::$niveaux++;

        $erreur = NULL;
        $resultat = NULL;
        try {
            $resultat = $traitement();
        } catch (Throwable $e) {
            $erreur = $e;
            $db->_trans_status = FALSE;
        }

        $valide = ($db->_trans_status !== FALSE);
        // Un traitement interrompu peut laisser des niveaux ouverts
        $db->_trans_depth = $externe ? 0 : $niveau;
        if (!$externe) {
            $db->trans_complete();
        } elseif ($valide) {
            $db->trans_commit();
        } else {
            $db->trans_rollback();
            $db->_trans_status = TRUE;
        }

        self::$niveaux--;
        $actions = self::$apres;
        if (!$valide || self::$niveaux === 0) {
            self::$apres = array();
        }

        if ($erreur) {
            throw $erreur;
        }
        if (!$valide) {
            throw new Transaction_annulee(
                'Erreur SQL : aucune modification enregistrée');
        }
        if (self::$niveaux === 0) {
            foreach ($actions as $action) {
                $action();
            }
        }
        return $resultat;
    }
}

/** Une erreur SQL a fait annuler tout le traitement. */
class Transaction_annulee extends RuntimeException
{
}
