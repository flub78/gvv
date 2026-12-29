<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once __DIR__ . '/Grilles_vocabulaire.php';

/**
 * Contrôle d'une configuration de facturation (EF8) : éléments inconnus,
 * cas oubliés, lignes contradictoires ou jamais utilisées.
 *
 * Ne lit pas la base : ce que le club connaît est passé en paramètre.
 */
class Grilles_validation {

    /** Machine dont aucune ligne ne parle */
    const AUTRE_MACHINE = '*';

    /** Au-delà, les cas oubliés sont seulement comptés */
    const MAX_CAS_AFFICHES = 5;

    private $CI;
    private $erreurs;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->lang->load('grilles');
    }

    /**
     * @param array $config configuration (voir Grilles_vocabulaire)
     * @param array $connus types_vol (id => nom), machines et produits
     *     (listes de références), sections (listes d'identifiants)
     * @return array messages d'erreur, vide si la configuration est valide
     */
    public function erreurs($config, $connus) {
        return array_column($this->details($config, $connus), 'message');
    }

    /**
     * Mêmes erreurs, avec de quoi les situer dans l'éditeur : composante et
     * rang de la ligne en cause (NULL si l'erreur n'est pas sur une ligne),
     * et criteres d'un cas oublié
     */
    public function details($config, $connus) {
        $this->erreurs = array();
        $domaine = $config['domaine'];
        if (!isset(Grilles_vocabulaire::COMPOSANTES[$domaine])) {
            $this->signaler($this->texte('domaine', $domaine));
            return $this->erreurs;
        }
        if (!$this->date_valide($config['date_effet'])) {
            $this->signaler($this->texte('date', $config['date_effet']));
        }
        if ($config['club'] !== NULL
            && !in_array((int) $config['club'], $connus['sections'])) {
            $this->signaler($this->texte('section', $config['club']));
        }

        $grilles = array_fill_keys(
            array_keys(Grilles_vocabulaire::COMPOSANTES[$domaine]), array());
        foreach ($config['lignes'] as $ligne) {
            if (!isset($grilles[$ligne['composante']])) {
                $this->signaler($this->texte('composante',
                    $ligne['composante']));
                continue;
            }
            $grille = &$grilles[$ligne['composante']];
            $grille[count($grille) + 1] =
                $ligne + Grilles_vocabulaire::LIGNE;
            unset($grille);
        }
        foreach ($grilles as $composante => $lignes) {
            foreach ($lignes as $rang => $ligne) {
                foreach ($this->controler($ligne, $domaine, $connus) as $m) {
                    $this->signaler($m, $composante, $rang);
                }
            }
        }
        // Les cas n'ont de sens que si chaque ligne en a un
        if (!$this->erreurs) {
            $this->controler_cas($grilles, $connus);
        }
        return $this->erreurs;
    }

    /** Erreurs d'une ligne prise isolément */
    private function controler($ligne, $domaine, $connus) {
        $erreurs = array();
        $valeurs = array(
            'type_vol' => array_keys($connus['types_vol']),
            'double_commande' => array(0, 1),
            'machine' => $connus['machines'],
        );
        foreach ($ligne['criteres'] as $critere => $acceptees) {
            if (!in_array($critere,
                Grilles_vocabulaire::CRITERES[$domaine], TRUE)) {
                $erreurs[] = $this->texte('critere', $critere);
                continue;
            }
            if (!$acceptees) {
                $erreurs[] = $this->texte('critere_vide', $critere);
            }
            $inconnues = array_diff(array_map('strval', $acceptees),
                array_map('strval', $valeurs[$critere]));
            foreach ($inconnues as $inconnue) {
                $erreurs[] = $this->texte('valeur', $inconnue, $critere);
            }
        }

        $source = $ligne['produit_source'];
        if (!in_array($source, Grilles_vocabulaire::sources($domaine,
            $ligne['composante']), TRUE)) {
            $erreurs[] = $this->texte('source', $source);
            return $erreurs;
        }
        if ($source === Grilles_vocabulaire::AUCUN) {
            return $erreurs;
        }
        if ($source === Grilles_vocabulaire::PRODUIT
            && (string) $ligne['produit'] === '') {
            $erreurs[] = $this->texte('produit_absent');
        }
        foreach (array('produit', 'produit_defaut') as $champ) {
            $produit = (string) $ligne[$champ];
            if ($produit !== ''
                && !in_array($produit, $connus['produits'], TRUE)) {
                $erreurs[] = $this->texte('produit', $produit);
            }
        }
        if (!in_array($ligne['quantite_fonction'],
            Grilles_vocabulaire::QUANTITES, TRUE)) {
            $erreurs[] = $this->texte('quantite',
                $ligne['quantite_fonction']);
        }
        if (!is_numeric($ligne['quantite_parametre'])
            || $ligne['quantite_parametre'] <= 0) {
            $erreurs[] = $this->texte('quantite',
                $ligne['quantite_parametre']);
        }
        if (!in_array($ligne['facture_a'],
            Grilles_vocabulaire::FACTURE_A, TRUE)) {
            $erreurs[] = $this->texte('facture_a', $ligne['facture_a']);
        }
        $fixe = str_replace(Grilles_vocabulaire::LIBELLES, '',
            $ligne['libelle']);
        if (trim($ligne['libelle']) === ''
            || strpbrk($fixe, '{}<>') !== FALSE
            || mb_strlen($ligne['libelle'], 'UTF-8') > 80) {
            $erreurs[] = $this->texte('libelle', $ligne['libelle'],
                implode(' ', Grilles_vocabulaire::LIBELLES));
        }
        return $erreurs;
    }

    /** Cas oubliés, contradictions et lignes jamais utilisées */
    private function controler_cas($grilles, $connus) {
        $cas = $this->cas($grilles, $connus['types_vol']);

        $exceptes = array();
        foreach ($this->couverture($grilles['exceptions'], $cas) as $c) {
            $exceptes += $c;
        }
        $this->controler_priorites('exceptions', $grilles['exceptions'],
            $cas);
        $restants = array_diff_key($cas, $exceptes);
        $this->controler_priorites('heures', $grilles['heures'], $restants);

        $oublies = $restants;
        foreach ($this->couverture($grilles['heures'], $restants) as $c) {
            $oublies = array_diff_key($oublies, $c);
        }
        if ($oublies) {
            $noms = array();
            foreach (array_slice($oublies, 0, self::MAX_CAS_AFFICHES) as $c) {
                $noms[] = $this->nommer($c, $connus['types_vol']);
            }
            $this->signaler($this->texte('cas_oublies', count($oublies),
                implode(' ; ', $noms)), 'heures', NULL,
                $this->criteres_du_cas(reset($oublies)));
        }

        // Les suppléments se cumulent : seul un doublon est une erreur
        foreach ($grilles['supplements'] as $rang => $ligne) {
            if (!$this->couverture(array($ligne), $restants)[0]) {
                $this->signaler($this->texte('inutile'), 'supplements',
                    $rang);
            }
            for ($autre = 1; $autre < $rang; $autre++) {
                $meme = $this->effet($ligne)
                    == $this->effet($grilles['supplements'][$autre]);
                if ($meme && array_intersect_key(
                    $this->couverture(array($ligne), $restants)[0],
                    $this->couverture(array($grilles['supplements'][$autre]),
                        $restants)[0])) {
                    $this->signaler($this->texte('doublon', $autre),
                        'supplements', $rang);
                }
            }
        }
    }

    /**
     * Grille où la première ligne qui correspond s'applique. Une ligne
     * précise placée avant une ligne générale est la façon normale de
     * décrire une exception ; deux lignes qui se recouvrent en partie sont
     * une contradiction, sauf si elles facturent la même chose.
     */
    private function controler_priorites($composante, $lignes, $cas) {
        $couverts = $this->couverture($lignes, $cas);
        $deja = array();
        foreach ($lignes as $rang => $ligne) {
            if (!array_diff_key($couverts[$rang], $deja)) {
                $this->signaler($this->texte('inutile'), $composante,
                    $rang);
                $deja += $couverts[$rang];
                continue;
            }
            for ($avant = 1; $avant < $rang; $avant++) {
                $communs = array_intersect_key($couverts[$avant],
                    $couverts[$rang]);
                if ($communs
                    && array_diff_key($couverts[$avant], $couverts[$rang])
                    && $this->effet($ligne)
                        != $this->effet($lignes[$avant])) {
                    $this->signaler($this->texte('contradiction', $avant),
                        $composante, $rang);
                }
            }
            $deja += $couverts[$rang];
        }
    }

    /** Ce que facture une ligne, sans ses critères */
    private function effet($ligne) {
        $effet = array_intersect_key($ligne, Grilles_vocabulaire::LIGNE);
        unset($effet['criteres']);
        $effet['quantite_parametre'] = (float) $effet['quantite_parametre'];
        return $effet;
    }

    /** Toutes les combinaisons de critères que la configuration distingue */
    private function cas($grilles, $types_vol) {
        $machines = array(self::AUTRE_MACHINE);
        foreach ($grilles as $lignes) {
            foreach ($lignes as $ligne) {
                if (isset($ligne['criteres']['machine'])) {
                    $machines = array_merge($machines,
                        $ligne['criteres']['machine']);
                }
            }
        }
        $cas = array();
        foreach (array_keys($types_vol) as $type) {
            foreach (array(0, 1) as $dc) {
                foreach (array_unique($machines) as $machine) {
                    $cas[] = array('type_vol' => $type,
                        'double_commande' => $dc, 'machine' => $machine);
                }
            }
        }
        return $cas;
    }

    /** Pour chaque ligne, les cas auxquels elle s'applique */
    private function couverture($lignes, $cas) {
        $resultat = array();
        foreach ($lignes as $rang => $ligne) {
            $resultat[$rang] = array_filter($cas,
                function ($c) use ($ligne) {
                    return Grilles_vocabulaire::correspond(
                        $ligne['criteres'], $c);
                });
        }
        return $resultat;
    }

    private function nommer($cas, $types_vol) {
        $nom = $types_vol[$cas['type_vol']];
        if ($cas['double_commande']) {
            $nom .= ', ' . $this->texte('nom_double_commande');
        }
        if ($cas['machine'] !== self::AUTRE_MACHINE) {
            $nom .= ', ' . $cas['machine'];
        }
        return $nom;
    }

    private function date_valide($date) {
        $lue = DateTime::createFromFormat('!Y-m-d', (string) $date);
        return $lue && $lue->format('Y-m-d') === $date;
    }

    private function signaler($message, $composante = NULL, $rang = NULL,
        $criteres = NULL) {
        $this->erreurs[] = array(
            'message' => $rang === NULL
                ? $message : $this->ou($composante, $rang) . $message,
            'composante' => $composante,
            'rang' => $rang,
            'criteres' => $criteres,
        );
    }

    /** Critères d'une ligne à ajouter pour un cas oublié */
    private function criteres_du_cas($cas) {
        $criteres = array('type_vol' => array($cas['type_vol']));
        if ($cas['machine'] !== self::AUTRE_MACHINE) {
            $criteres['machine'] = array($cas['machine']);
        }
        return $criteres;
    }

    private function ou($composante, $rang) {
        return sprintf($this->CI->lang->line('grilles_ou'),
            $this->CI->lang->line('grilles_composante_' . $composante),
            $rang) . ' ';
    }

    private function texte($cle, ...$valeurs) {
        return vsprintf($this->CI->lang->line('grilles_erreur_' . $cle),
            $valeurs);
    }
}
