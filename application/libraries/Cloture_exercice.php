<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once APPPATH . 'libraries/Transaction_metier.php';
require_once APPPATH . 'libraries/Cloture_refusee.php';

/**
 * Clôture d'un exercice, réouverture et changement de date de gel d'une
 * section. Chaque opération est faite en entier, ou pas du tout, et inscrite
 * dans l'historique.
 *
 * Voir doc/design_notes/integrite_exercices_clos_design.md (§5)
 */
class Cloture_exercice
{
    private $CI;
    private $clotures;

    public function __construct()
    {
        $this->CI = &get_instance();
        foreach (array('clotures_model', 'ecritures_model', 'comptes_model')
            as $modele) {
            $this->CI->load->model($modele);
        }
        $this->CI->load->library('Controle_clotures');
        $this->CI->lang->load('clotures');
        $this->CI->lang->load('comptes');
        $this->clotures = $this->CI->clotures_model;
    }

    // Clôture

    /**
     * Ce qui empêche la clôture d'un exercice.
     *
     * @return Cloture_refusee[] vide si elle est possible
     */
    public function obstacles($section, $annee)
    {
        if (!$section) {
            return array(new Cloture_refusee('section'));
        }
        $fin = "$annee-12-31";
        $obstacles = array();
        $gel = $this->clotures->section_freeze_date($section);
        if ($gel && $gel >= $fin) {
            $obstacles[] = new Cloture_refusee('deja_close', $annee,
                date_db2ht($gel));
        } elseif ($fin >= date('Y-m-d')) {
            $obstacles[] = new Cloture_refusee('non_termine', $annee);
        } elseif (($ouvert = $this->premier_ouvert($section))
                && $annee > $ouvert) {
            $obstacles[] = new Cloture_refusee('precedent_ouvert', $annee,
                $ouvert);
        }
        foreach (array('120', '129') as $code) {
            if (!$this->compte($section, $code)) {
                $obstacles[] = new Cloture_refusee('compte_manquant', $code);
            }
        }
        if ($refus = $this->refus_controle($section)) {
            $obstacles[] = $refus;
        }
        return $obstacles;
    }

    /** Premier exercice ouvert, NULL si la section n'a jamais été close */
    public function premier_ouvert($section)
    {
        $gel = $this->clotures->section_freeze_date($section);
        if (!$gel) {
            return null;
        }
        return (int) substr($gel, 0, 4)
            + (substr($gel, 5) === '12-31' ? 1 : 0);
    }

    private function refus_controle($section)
    {
        $liste = $this->CI->controle_clotures->non_conformes($section);
        return $liste ? new Cloture_refusee('ecarts',
            implode(', ', array_map('date_db2ht',
                array_column($liste, 'date')))) : null;
    }

    /** Compte de la section ayant ce code, NULL s'il n'y en a pas */
    private function compte($section, $code)
    {
        $ligne = $this->CI->db->select('id')->where('club', (int) $section)
            ->where('codec', $code)
            ->order_by('nom DESC, id DESC')->limit(1)
            ->get('comptes')->row_array();
        return $ligne ? (int) $ligne['id'] : null;
    }

    /**
     * @param int $fonds compte de fonds associatif ou de capital (10x) qui
     *     reçoit le résultat précédent
     * @return int identifiant de la clôture
     * @throws Cloture_refusee
     */
    public function cloturer($section, $annee, $fonds)
    {
        return Transaction_metier::executer($this->CI->db,
            function () use ($section, $annee, $fonds) {
                $this->clotures->reserver_section($section);
                foreach ($this->obstacles($section, $annee) as $refus) {
                    throw $refus;
                }
                $compte = $this->CI->db->where('id', (int) $fonds)
                    ->where('club', (int) $section)->get('comptes')
                    ->row_array();
                if (!$compte || strncmp($compte['codec'], '10', 2) !== 0) {
                    throw new Cloture_refusee('fonds');
                }
                return $this->passer($section, $annee, (int) $fonds);
            });
    }

    private function passer($section, $annee, $fonds)
    {
        $fin = "$annee-12-31";
        $ancienne = $this->clotures->section_freeze_date($section);
        $nom = $this->CI->sections_model->get_by_id('id', $section)['nom'];
        $id = $this->clotures->preparer($section, $fin,
            "Clôture $annee - $nom");

        $ligne = array('annee_exercise' => $annee, 'date_creation' => $fin,
            'date_op' => $fin, 'num_cheque' => "Clôture exercice $annee",
            'saisie_par' => $this->CI->dx_auth->get_username(),
            'club' => $section, 'cloture_id' => $id);
        $deficit = $this->compte($section, '129');
        $excedent = $this->compte($section, '120');
        $texte = function ($cle) use ($annee) {
            return $this->CI->lang->line('comptes_cloture') . " $annee, "
                . $this->CI->lang->line($cle);
        };
        // Le résultat précédent va aux fonds, puis charges et produits
        // forment le nouveau résultat
        $this->solder('110', '130', $fonds, $fonds, $ligne + array(
            'description' => $texte('comptes_cloture_reintegration_resultat')
                . ' (' . ($annee - 1) . ')'));
        $this->solder('6', '7', $deficit, $excedent, $ligne + array(
            'description' => $texte('comptes_cloture_raz_charges')));
        $this->solder('7', '8', $deficit, $excedent, $ligne + array(
            'description' => $texte('comptes_cloture_raz_produits')));

        if ($this->soldes_non_nuls($section, $fin, '6', '8')) {
            throw new Cloture_refusee('non_soldes');
        }
        $this->entrer_en_vigueur($id, 'cloture', $ancienne);
        return $id;
    }

    /** Comptes de codes [$min, $max[ dont le solde n'est pas nul */
    private function soldes_non_nuls($section, $date, $min, $max)
    {
        return array_filter($this->clotures->soldes($section, $date),
            function ($c) use ($min, $max) {
                return strcmp($c['codec'], $min) >= 0
                    && strcmp($c['codec'], $max) < 0
                    && round($c['debit'] - $c['credit'], 2) != 0;
            });
    }

    /** Ramène à zéro les comptes de codes [$min, $max[ */
    private function solder($min, $max, $debiteur, $crediteur, array $ligne)
    {
        foreach ($this->soldes_non_nuls($ligne['club'], $ligne['date_op'],
            $min, $max) as $compte) {
            $solde = round($compte['debit'] - $compte['credit'], 2);
            $ligne['montant'] = abs($solde);
            $ligne['compte1'] = $solde > 0 ? $debiteur
                : $compte['compte_id'];
            $ligne['compte2'] = $solde > 0 ? $compte['compte_id']
                : $crediteur;
            if (!$this->CI->ecritures_model->create_ecriture($ligne)) {
                throw new Transaction_annulee('Écriture de clôture refusée');
            }
        }
    }

    private function entrer_en_vigueur($id, $action, $ancienne, $motif = '')
    {
        $this->clotures->mettre_en_vigueur($id);
        $cloture = $this->clotures->get_by_id('id', $id);
        $this->clotures->photographier($cloture);
        $this->clotures->historiser($action, $cloture['section'], $id,
            $ancienne, $cloture['date'], $motif);
    }

    // Réouverture

    /**
     * Écritures d'une clôture ; celles des anciennes clôtures ne se
     * reconnaissent qu'à leur libellé.
     */
    public function ecritures(array $cloture)
    {
        $rattachees = $this->CI->db->where('cloture_id', $cloture['id'])
            ->order_by('id')->get('ecritures')->result_array();
        if ($rattachees) {
            return $rattachees;
        }
        $libelle = 'Clôture exercice ' . substr($cloture['date'], 0, 4);
        return $this->CI->db->query('SELECT * FROM ecritures WHERE'
            . ' cloture_id IS NULL AND annule_id IS NULL'
            . ' AND club = ' . (int) $cloture['section']
            . ' AND date_op = ' . $this->CI->db->escape($cloture['date'])
            . ' AND num_cheque = ' . $this->CI->db->escape($libelle)
            . ' ORDER BY id')->result_array();
    }

    /**
     * @param int $cloture_id dernière clôture de la section
     * @param array $ids écritures montrées à l'utilisateur, qui seront
     *     supprimées
     * @throws Cloture_refusee|Ecritures_refusees
     */
    public function rouvrir($section, $cloture_id, array $ids, $motif)
    {
        $motif = Cloture_refusee::exiger_motif($motif);
        Transaction_metier::executer($this->CI->db,
            function () use ($section, $cloture_id, $ids, $motif) {
                $this->clotures->reserver_section($section);
                $cloture = $this->derniere($section, $cloture_id);
                $actuels = array_map('intval', array_column(
                    $this->ecritures($cloture), 'id'));
                $ids = array_map('intval', $ids);
                sort($ids);
                sort($actuels);
                if ($ids !== $actuels) {
                    throw new Cloture_refusee('ecritures_changees');
                }
                $this->clotures->retirer($cloture['id']);
                // Le pointage ne protège pas une écriture de clôture
                foreach ($ids as $id) {
                    $this->CI->ecritures_model->switch_line($id, 0);
                }
                $this->CI->ecritures_model->supprimer_ecritures($ids);
                $this->gel_precedent($cloture, 'reouverture', $motif);
            });
    }

    /** La clôture désignée, si elle est toujours la dernière */
    private function derniere($section, $cloture_id)
    {
        $cloture = $this->clotures->derniere($section);
        if (!$cloture || $cloture['id'] != $cloture_id) {
            throw new Cloture_refusee('pas_la_derniere');
        }
        return $cloture;
    }

    /** Après le retrait d'une clôture, la précédente fait de nouveau foi */
    private function gel_precedent(array $retiree, $action, $motif)
    {
        $precedente = $this->clotures->derniere($retiree['section']);
        if ($precedente
                && !$this->clotures->photographie($precedente['id'])) {
            $this->clotures->photographier($precedente, true);
        }
        $this->clotures->historiser($action, $retiree['section'],
            $retiree['id'], $retiree['date'],
            $precedente ? $precedente['date'] : null, $motif);
    }

    // Dates de gel

    /**
     * Ajoute une date de gel, sans écriture de clôture.
     *
     * @param string $date AAAA-MM-JJ, postérieure à la date de gel actuelle
     * @return int identifiant
     */
    public function ajouter_gel($section, $date, $description, $motif)
    {
        $motif = Cloture_refusee::exiger_motif($motif);
        return Transaction_metier::executer($this->CI->db,
            function () use ($section, $date, $description, $motif) {
                $this->clotures->reserver_section($section);
                $this->exiger_conforme($section);
                return $this->nouveau_gel($section, $date, $description,
                    $motif, $this->clotures->section_freeze_date($section));
            });
    }

    /** Remplace la dernière date de gel, si elle n'a pas d'écritures */
    public function changer_gel($section, $id, $date, $description, $motif)
    {
        $motif = Cloture_refusee::exiger_motif($motif);
        return Transaction_metier::executer($this->CI->db,
            function () use ($section, $id, $date, $description, $motif) {
                $this->clotures->reserver_section($section);
                $gel = $this->gel_sans_ecriture($section, $id);
                $this->exiger_conforme($section);
                $this->clotures->retirer($id);
                return $this->nouveau_gel($section, $date, $description,
                    $motif, $gel['date']);
            });
    }

    /** Supprime la dernière date de gel, si elle n'a pas d'écritures */
    public function supprimer_gel($section, $id, $motif)
    {
        $motif = Cloture_refusee::exiger_motif($motif);
        Transaction_metier::executer($this->CI->db,
            function () use ($section, $id, $motif) {
                $this->clotures->reserver_section($section);
                $gel = $this->gel_sans_ecriture($section, $id);
                $this->clotures->retirer($id);
                $this->gel_precedent($gel, 'date_gel', $motif);
            });
    }

    private function exiger_conforme($section)
    {
        if ($refus = $this->refus_controle($section)) {
            throw $refus;
        }
    }

    private function gel_sans_ecriture($section, $id)
    {
        $gel = $this->derniere($section, $id);
        if ($this->ecritures($gel)) {
            throw new Cloture_refusee('avec_ecritures');
        }
        return $gel;
    }

    private function nouveau_gel($section, $date, $description, $motif,
        $ancienne)
    {
        $date = Clotures_model::db_date($date);
        if (!$section || !$date
                || !checkdate(substr($date, 5, 2), substr($date, 8, 2),
                    substr($date, 0, 4))) {
            throw new Cloture_refusee('date');
        }
        $gel = $this->clotures->section_freeze_date($section);
        if ($gel && $date <= $gel) {
            throw new Cloture_refusee('date_anterieure', date_db2ht($gel));
        }
        $id = $this->clotures->preparer($section, $date, $description);
        $this->entrer_en_vigueur($id, 'date_gel', $ancienne, $motif);
        return $id;
    }
}
