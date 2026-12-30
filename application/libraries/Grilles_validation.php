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

    /** Machine, terrain ou catégorie dont aucune ligne ne parle */
    const AUTRE = '*';

    /** Au-delà, les cas oubliés sont seulement comptés */
    const MAX_CAS_AFFICHES = 5;

    /** Au-delà, les critères d'une grille se combinent trop pour être lus */
    const MAX_CAS = 20000;

    const LANCEMENTS = array(1, 2, 3, 4);

    private $CI;
    private $erreurs;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->lang->load('grilles');
    }

    /**
     * @param array $config configuration (voir Grilles_vocabulaire)
     * @param array $connus types_vol (id => nom), machines et produits
     *     (listes de références), sections (listes d'identifiants) ; pour
     *     un planeur, aussi terrains, categories (id => nom) et tickets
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
            $this->controler_cas($domaine, $grilles, $connus);
        }
        return $this->erreurs;
    }

    /** Erreurs d'une ligne prise isolément */
    private function controler($ligne, $domaine, $connus) {
        $erreurs = array();
        $valeurs = $this->valeurs($connus);
        foreach ($ligne['criteres'] as $critere => $acceptees) {
            if (!in_array($critere,
                Grilles_vocabulaire::CRITERES[$domaine], TRUE)) {
                $erreurs[] = $this->texte('critere', $critere);
                continue;
            }
            if (!$acceptees) {
                $erreurs[] = $this->texte('critere_vide', $critere);
            }
            $inconnues = $critere === 'hauteur'
                ? array_filter($acceptees, function ($texte) {
                    return !Grilles_vocabulaire::intervalle($texte);
                })
                : array_diff(array_map('strval', $acceptees),
                    array_map('strval', $valeurs[$critere]));
            foreach ($inconnues as $inconnue) {
                $erreurs[] = $this->texte('valeur', $inconnue, $critere);
            }
        }

        $erreurs = array_merge($erreurs,
            $this->controler_libelle($ligne, $domaine));
        $source = $ligne['produit_source'];
        if (!in_array($source, Grilles_vocabulaire::sources($domaine,
            $ligne['composante']), TRUE)) {
            $erreurs[] = $this->texte('source', $source);
            return $erreurs;
        }
        if ($source === Grilles_vocabulaire::AUCUN) {
            return $erreurs;
        }
        if ($source === Grilles_vocabulaire::CREDIT) {
            return array_merge($erreurs,
                $this->controler_ticket($ligne, $connus),
                $ligne['quantite_fonction'] === 'fixe'
                    && $ligne['quantite_parametre'] > 0 ? array()
                    : array($this->texte('credit')));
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
            Grilles_vocabulaire::QUANTITES[$domaine], TRUE)) {
            $erreurs[] = $this->texte('quantite',
                $ligne['quantite_fonction']);
        }
        if (!is_numeric($ligne['quantite_parametre'])
            || $ligne['quantite_parametre'] <= 0) {
            $erreurs[] = $this->texte('quantite',
                $ligne['quantite_parametre']);
        }
        if (!in_array($ligne['facture_a'],
            Grilles_vocabulaire::FACTURE_A[$domaine], TRUE)) {
            $erreurs[] = $this->texte('facture_a', $ligne['facture_a']);
        }
        if ($ligne['quantite_fonction'] === 'tranches'
            && ((string) $ligne['quantite_seuil'] === ''
                || $ligne['quantite_seuil'] < 0
                || $ligne['quantite_pas'] < 1)) {
            $erreurs[] = $this->texte('tranches');
        }
        if ((string) $ligne['quantite_quota'] !== ''
            && ($ligne['quantite_quota'] < 1
                || $ligne['ignorer_prix_nul']
                || $ligne['composante'] !== 'heures'
                || !in_array($ligne['quantite_fonction'],
                    Grilles_vocabulaire::DUREES, TRUE))) {
            $erreurs[] = $this->texte('quota');
        }
        return array_merge($erreurs,
            $this->controler_paiement($ligne, $domaine, $connus));
    }

    private function controler_libelle($ligne, $domaine) {
        if ($ligne['produit_source'] === Grilles_vocabulaire::AUCUN) {
            return array();
        }
        $elements = Grilles_vocabulaire::LIBELLES[$domaine];
        $fixe = str_replace($elements, '',
            $ligne['libelle']);
        if (trim($ligne['libelle']) === ''
            || strpbrk($fixe, '{}<>') !== FALSE
            || mb_strlen($ligne['libelle'], 'UTF-8')
                > Grilles_vocabulaire::MAX_LIBELLE) {
            return array($this->texte('libelle', $ligne['libelle'],
                Grilles_vocabulaire::MAX_LIBELLE,
                implode(' ', $elements)));
        }
        return array();
    }

    /** Valeurs possibles des critères qui en ont une liste */
    private function valeurs($connus) {
        $connus += array('terrains' => array(), 'categories' => array());
        return array(
            'type_vol' => array_keys($connus['types_vol']),
            'double_commande' => array(0, 1),
            'machine' => $connus['machines'],
            'lancement' => self::LANCEMENTS,
            'terrain' => $connus['terrains'],
            'propriete' => Grilles_vocabulaire::PROPRIETES,
            'titre_prive' => array(0, 1),
            'moins_25ans' => array(0, 1),
            // 0 : membre sans catégorie
            'categorie' => array_merge(array(0),
                array_keys($connus['categories'])),
            'forfait' => $connus['produits'],
            'forfait_en_cours' => $connus['produits'],
        );
    }

    /** Un ticket paie une unité, pour celui qui aurait payé */
    private function controler_paiement($ligne, $domaine, $connus) {
        if ($ligne['paiement'] === Grilles_vocabulaire::TARIF) {
            return array();
        }
        if ($ligne['paiement'] !== Grilles_vocabulaire::TICKET
            || $domaine !== 'planeur') {
            return array($this->texte('paiement', $ligne['paiement']));
        }
        $erreurs = $this->controler_ticket($ligne, $connus);
        if ($ligne['quantite_fonction'] !== 'fixe'
            || (float) $ligne['quantite_parametre'] !== 1.0
            || $ligne['facture_a'] !== 'payeur') {
            $erreurs[] = $this->texte('ticket_unite');
        }
        return $erreurs;
    }

    private function controler_ticket($ligne, $connus) {
        return in_array((string) $ligne['ticket_type'],
            array_map('strval', $connus['tickets']), TRUE) ? array()
            : array($this->texte('ticket', $ligne['ticket_type']));
    }

    /** Cas oubliés, contradictions et lignes jamais utilisées */
    private function controler_cas($domaine, $grilles, $connus) {
        $exceptions = $grilles['exceptions'];
        foreach (Grilles_vocabulaire::COMPOSANTES[$domaine]
            as $composante => $politique) {
            $lignes = $grilles[$composante];
            // Une exception écarte aussi des cas des grilles suivantes
            $avant = in_array($composante, array('exceptions', 'credits'),
                TRUE) ? array() : $exceptions;
            $cas = $this->cas($domaine, array_merge($avant, $lignes),
                $connus);
            if ($cas === NULL) {
                $this->signaler($this->texte('trop_de_cas',
                    $this->nom_grille($composante)), $composante);
                continue;
            }
            if ($composante === 'exceptions') {
                $this->controler_priorites($composante, $lignes, $cas,
                    $connus);
                continue;
            }
            foreach ($this->couverture($avant, $cas) as $c) {
                $cas = array_diff_key($cas, $c);
            }
            if ($politique === Grilles_vocabulaire::TOUTES) {
                $this->controler_cumul($composante, $lignes, $cas);
            } else {
                $this->controler_priorites($composante, $lignes, $cas,
                    $connus);
                $this->controler_oublis($composante, $lignes, $cas,
                    $connus);
            }
        }
    }

    private function controler_oublis($composante, $lignes, $cas, $connus) {
        // Un quota s'épuise : une autre ligne doit prévoir la suite
        $lignes = array_filter($lignes, function ($ligne) {
            return !$this->a_quota($ligne);
        });
        foreach ($this->couverture($lignes, $cas) as $c) {
            $cas = array_diff_key($cas, $c);
        }
        if ($cas) {
            $noms = array();
            foreach (array_slice($cas, 0, self::MAX_CAS_AFFICHES) as $c) {
                $noms[] = $this->nommer($c, $connus);
            }
            $this->signaler($this->texte('cas_oublies',
                $this->nom_grille($composante), count($cas),
                implode(' ; ', $noms)), $composante, NULL,
                $this->criteres_du_cas(reset($cas)));
        }
    }

    /** Lignes qui se cumulent : seul un doublon est une erreur */
    private function controler_cumul($composante, $lignes, $cas) {
        $couverts = $this->couverture($lignes, $cas);
        foreach ($lignes as $rang => $ligne) {
            if (!$couverts[$rang]) {
                $this->signaler($this->texte('inutile'), $composante,
                    $rang);
            }
            for ($autre = 1; $autre < $rang; $autre++) {
                if ($this->effet($ligne) == $this->effet($lignes[$autre])
                    && array_intersect_key($couverts[$rang],
                        $couverts[$autre])) {
                    $this->signaler($this->texte('doublon', $autre),
                        $composante, $rang);
                }
            }
        }
    }

    /**
     * Grille où la première ligne qui correspond s'applique. Une ligne
     * précise placée avant une ligne générale est la façon normale de
     * décrire une exception ; deux lignes qui se recouvrent en partie sont
     * une contradiction, sauf si elles facturent la même chose. Les cas
     * déjà pris par une ligne antérieure aux deux ne comptent pas. Une ligne
     * à quota laisse ses cas aux suivantes, sauf aux autres lignes à quota.
     */
    private function controler_priorites($composante, $lignes, $cas,
        $connus) {
        $couverts = $this->couverture($lignes, $cas);
        $deja = array();
        $quotas = array();
        $pris = array();
        foreach ($lignes as $rang => $ligne) {
            $pris[$rang] = array_diff_key($couverts[$rang], $deja,
                $this->a_quota($ligne) ? $quotas : array());
            if (!$pris[$rang]) {
                $this->signaler($this->texte('inutile'), $composante,
                    $rang);
                continue;
            }
            for ($avant = 1; $avant < $rang; $avant++) {
                $communs = array_intersect_key($pris[$avant],
                    $couverts[$rang]);
                if ($communs
                    && array_diff_key($pris[$avant], $couverts[$rang])
                    && $this->effet($ligne)
                        != $this->effet($lignes[$avant])) {
                    $this->signaler($this->texte('contradiction', $avant,
                        $this->nommer(reset($communs), $connus)),
                        $composante, $rang);
                }
            }
            if ($this->a_quota($ligne)) {
                $quotas += $couverts[$rang];
            } else {
                $deja += $couverts[$rang];
            }
        }
    }

    private function a_quota($ligne) {
        return (string) $ligne['quantite_quota'] !== '';
    }

    /** Ce que facture une ligne, sans ses critères */
    private function effet($ligne) {
        $effet = array_intersect_key($ligne, Grilles_vocabulaire::LIGNE);
        unset($effet['criteres']);
        $effet['quantite_parametre'] = (float) $effet['quantite_parametre'];
        return $effet;
    }

    /**
     * Toutes les combinaisons de critères que ces lignes distinguent
     *
     * @return array|null NULL s'il y en a trop
     */
    private function cas($domaine, $lignes, $connus) {
        $cas = array(array());
        foreach (Grilles_vocabulaire::CRITERES[$domaine] as $critere) {
            $citees = Grilles_vocabulaire::valeurs_citees($lignes, $critere);
            $toujours = $domaine === 'avion'
                ? array('type_vol', 'double_commande')
                : array('type_vol', 'lancement');
            if (!$citees && !in_array($critere, $toujours, TRUE)) {
                continue;
            }
            $valeurs = $this->a_distinguer($critere, $citees, $connus);
            if (count($cas) * count($valeurs) > self::MAX_CAS) {
                return NULL;
            }
            $suite = array();
            foreach ($cas as $c) {
                foreach ($valeurs as $valeur) {
                    $suite[] = $c + array($critere => $valeur);
                }
            }
            $cas = $suite;
        }
        return $cas;
    }

    /** Une valeur du critère par situation que les lignes distinguent */
    private function a_distinguer($critere, $citees, $connus) {
        if ($critere === 'hauteur') {
            $limites = array(0);
            foreach ($citees as $texte) {
                list($min, $max) = Grilles_vocabulaire::intervalle($texte);
                array_push($limites, $min, max(0, $min - 1));
                if ($max !== NULL) {
                    array_push($limites, $max, $max + 1);
                }
            }
            return array_values(array_unique($limites));
        }
        if (in_array($critere, Grilles_vocabulaire::FORFAITS, TRUE)) {
            // Avec plusieurs forfaits, l'ordre des lignes décide : ce n'est
            // pas une contradiction
            $cas = array(array());
            foreach ($citees as $produit) {
                $cas[] = array($produit);
            }
            return $cas;
        }
        if (in_array($critere, array('machine', 'terrain', 'categorie'),
            TRUE)) {
            return array_merge(array(self::AUTRE), $citees);
        }
        return $this->valeurs($connus)[$critere];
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

    private function nommer($cas, $connus) {
        $noms = array($connus['types_vol'][$cas['type_vol']]);
        unset($cas['type_vol']);
        foreach ($cas as $critere => $valeur) {
            if ($critere === 'double_commande' && $valeur) {
                $noms[] = $this->texte('nom_double_commande');
            } elseif ($critere === 'lancement') {
                $noms[] = $this->texte('nom_lancement_' . $valeur);
            } elseif ($critere === 'hauteur') {
                $noms[] = $valeur . ' m';
            } elseif ($critere === 'propriete') {
                $noms[] = $this->texte('nom_propriete_' . $valeur);
            } elseif (in_array($critere, array('moins_25ans',
                'titre_prive'), TRUE) && $valeur) {
                $noms[] = $this->texte('nom_' . $critere);
            } elseif (is_array($valeur)) {
                $noms[] = implode(' + ', $valeur);
            } elseif ($critere === 'categorie' && $valeur !== self::AUTRE) {
                $noms[] = $valeur ? $connus['categories'][$valeur]
                    : $this->texte('nom_sans_categorie');
            } elseif (in_array($critere, array('machine', 'terrain'), TRUE)
                && $valeur !== self::AUTRE) {
                $noms[] = $valeur;
            }
        }
        return implode(', ', array_filter($noms, 'strlen'));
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
        $criteres = array();
        foreach (array('type_vol', 'lancement', 'terrain', 'machine')
            as $critere) {
            if (isset($cas[$critere]) && $cas[$critere] !== self::AUTRE) {
                $criteres[$critere] = array($cas[$critere]);
            }
        }
        return $criteres;
    }

    private function ou($composante, $rang) {
        return sprintf($this->CI->lang->line('grilles_ou'),
            $this->nom_grille($composante), $rang) . ' ';
    }

    private function nom_grille($composante) {
        return $this->CI->lang->line('grilles_composante_' . $composante);
    }

    private function texte($cle, ...$valeurs) {
        return vsprintf($this->CI->lang->line('grilles_erreur_' . $cle),
            $valeurs);
    }
}
