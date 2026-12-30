<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Compare les achats de deux méthodes de facturation pour un même vol
 * (EF18a, EF19). Rien n'est écrit : chaque méthode est simulée.
 */
class Comparateur_facturation {

    const IDENTIQUE = 'identique';
    const ECART = 'ecart';
    /** Les deux méthodes refusent le vol : rien n'est prouvé */
    const REFUSE = 'refuse';

    /** Ce qui doit être identique ; type est celui d'un ticket */
    const CHAMPS = array('date', 'produit', 'quantite', 'prix',
        'description', 'pilote', 'machine', 'club', 'format', 'type');

    /**
     * @param callable $ancienne renvoie les achats de la méthode de
     *     référence, suivis des mouvements de tickets, ou lève une exception si elle refuse le vol
     * @param callable $nouvelle idem pour la méthode à vérifier
     * @return array resultat (constante), ancien et nouveau : achats, ou
     *     message du refus
     */
    public function comparer($ancienne, $nouvelle) {
        $ancien = $this->executer($ancienne);
        $nouveau = $this->executer($nouvelle);
        if (is_string($ancien) && is_string($nouveau)) {
            $resultat = self::REFUSE;
        } elseif (is_string($ancien) || is_string($nouveau)) {
            $resultat = self::ECART;
        } else {
            $resultat = $this->normaliser($ancien)
                === $this->normaliser($nouveau)
                ? self::IDENTIQUE : self::ECART;
        }
        return array('resultat' => $resultat, 'ancien' => $ancien,
            'nouveau' => $nouveau);
    }

    private function executer($methode) {
        try {
            return $methode();
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    /** L'ordre des achats compte : c'est celui de la facture */
    private function normaliser($achats) {
        return array_map(function ($achat) {
            $retenus = array();
            foreach (self::CHAMPS as $champ) {
                $valeur = isset($achat[$champ]) ? $achat[$champ] : '';
                $retenus[$champ] = in_array($champ, array('quantite', 'prix'))
                    ? sprintf('%.6F', $valeur) : (string) $valeur;
            }
            return $retenus;
        }, $achats);
    }
}
