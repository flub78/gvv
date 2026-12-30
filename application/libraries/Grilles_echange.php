<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once __DIR__ . '/Grilles_vocabulaire.php';

/**
 * Échange d'une configuration de facturation par tableur, au format CSV.
 *
 * Le fichier ne contient que des éléments du vocabulaire. À la lecture il
 * est traduit vers le modèle, jamais exécuté ; ce qui n'est pas compris est
 * signalé avec son numéro de ligne, et rien n'est alors chargé.
 *
 * Les types de vol, catégories et tickets sont écrits par leur nom : leurs
 * numéros peuvent avoir un autre sens dans un autre club.
 */
class Grilles_echange {

    /** Première cellule du fichier */
    const FORMAT = 'gvv_grilles_tarifaires';

    const TAILLE_MAX = 1000000;

    /** Colonnes qui suivent la grille et ses critères */
    const FACTURATION = array(
        'avion' => array('produit_source', 'produit', 'produit_defaut',
            'quantite_fonction', 'quantite_parametre', 'libelle',
            'facture_a', 'ignorer_prix_nul'),
        'planeur' => array('produit_source', 'produit', 'produit_defaut',
            'quantite_fonction', 'quantite_parametre', 'quantite_seuil',
            'quantite_pas', 'quantite_quota', 'libelle', 'facture_a', 'paiement',
            'ticket_type', 'ignorer_prix_nul'),
    );

    const OUI_NON = array(1 => 'oui', 0 => 'non');

    /** Valeurs du vocabulaire, telles qu'écrites dans le fichier */
    const NOMS = array(
        'double_commande' => self::OUI_NON,
        'titre_prive' => self::OUI_NON,
        'moins_25ans' => self::OUI_NON,
        'lancement' => array(1 => 'treuil', 2 => 'autonome',
            3 => 'remorqué', 4 => 'extérieur'),
        'propriete' => array(0 => 'club', 1 => 'privé', 2 => 'extérieur'),
        'categorie' => array(0 => 'sans'),
    );

    /** Entre deux valeurs acceptées par un même critère */
    const SEPARATEUR = ' | ';

    const A_PROTEGER = "/^(\s*[=+\\-@']|[\t\r]|\d+\.\d+$)/";

    private $CI;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->lang->load('grilles');
    }

    /** Colonnes du fichier, dans l'ordre */
    public static function colonnes($domaine) {
        return array_merge(array('grille'),
            Grilles_vocabulaire::CRITERES[$domaine],
            self::FACTURATION[$domaine]);
    }

    /**
     * @param array $connus ce que le club connaît, voir
     *     Grilles_tarifaires_model::connus()
     * @param string $section nom de la section, pour information
     * @return array lignes du fichier, pour csv_file()
     */
    public function exporter($config, $connus, $section) {
        $lignes = array(
            array(self::FORMAT, $config['domaine']),
            array('section', $section),
            array('date_effet', $config['date_effet']),
            array('commentaire', (string) $config['commentaire']),
            array(''),
            self::colonnes($config['domaine']),
        );
        $noms = $this->noms($connus);
        foreach ($config['lignes'] as $ligne) {
            $lignes[] = $this->cellules($config['domaine'], $ligne, $noms);
        }
        return array_map(function ($cellules) {
            return array_map(array($this, 'proteger'), $cellules);
        }, $lignes);
    }

    /**
     * @return array config (domaine, date_effet, commentaire, lignes) et
     *     erreurs ; la configuration n'est utilisable que sans erreur
     */
    public function importer($contenu, $domaine, $connus) {
        if (strncmp($contenu, "\xEF\xBB\xBF", 3) === 0) {
            $contenu = substr($contenu, 3);
        } elseif (!mb_check_encoding($contenu, 'UTF-8')) {
            // Excel enregistre par défaut dans l'encodage de Windows
            $contenu = mb_convert_encoding($contenu, 'UTF-8',
                'Windows-1252');
        }
        $config = array('domaine' => $domaine, 'date_effet' => '',
            'commentaire' => '', 'lignes' => array());
        if (!preg_match('/^"?' . self::FORMAT . '"?([;,\t])"?(\w+)/',
            $contenu, $m)
            || !isset(Grilles_vocabulaire::COMPOSANTES[$m[2]])) {
            return array('config' => $config,
                'erreurs' => array($this->texte('format')));
        }
        if ($m[2] !== $domaine) {
            return array('config' => $config, 'erreurs' => array(
                $this->texte('domaine', $this->CI->lang->line(
                    'grilles_domaine_' . $m[2]))));
        }
        $attendues = self::colonnes($domaine);
        $noms = $this->noms($connus);

        $erreurs = array();
        $colonnes = NULL;
        foreach ($this->lire($contenu, $m[1]) as $numero => $cellules) {
            if (!$colonnes) {
                $cellules = array_map('trim', $cellules);
            }
            if (trim(implode('', $cellules)) === ''
                || $cellules[0] === self::FORMAT) {
                continue;
            }
            if ($colonnes) {
                $ligne = $this->lire_ligne($domaine, $colonnes, $cellules,
                    $noms);
                if ($ligne) {
                    $config['lignes'][] = $ligne;
                } else {
                    $erreurs[] = $this->texte('ligne', $numero);
                }
            } elseif ($cellules[0] === 'grille') {
                $colonnes = array_filter($cellules, 'strlen');
                $ecart = array_merge(
                    array_diff($attendues, $colonnes),
                    array_diff($colonnes, $attendues));
                if ($ecart || count($colonnes) > count($attendues)) {
                    $erreurs[] = $this->texte('colonnes',
                        implode(', ', $ecart ? $ecart : $colonnes));
                    break;
                }
            } elseif ($cellules[0] === 'date_effet') {
                $config['date_effet'] = $this->date($cellules);
            } elseif ($cellules[0] === 'commentaire') {
                $config['commentaire'] = mb_substr(
                    isset($cellules[1]) ? $cellules[1] : '', 0, 255,
                    'UTF-8');
            }
        }
        if (!$colonnes) {
            $erreurs[] = $this->texte('colonnes', 'grille');
        }
        if ($config['date_effet'] === '') {
            $erreurs[] = $this->texte('date');
        }
        if (count($config['lignes']) > Grilles_vocabulaire::MAX_LIGNES) {
            $erreurs[] = $this->texte('trop',
                Grilles_vocabulaire::MAX_LIGNES);
        }
        return array('config' => $config, 'erreurs' => $erreurs);
    }

    /**
     * Compare deux configurations, grille par grille et dans l'ordre des
     * lignes, qui compte pour la facturation
     *
     * @return array lignes : etat ('=', '-' ou '+') et cellules
     */
    public function differences($ancienne, $nouvelle, $connus) {
        $noms = $this->noms($connus);
        $resultat = array();
        $grilles = array_keys(
            Grilles_vocabulaire::COMPOSANTES[$nouvelle['domaine']]);
        foreach ($grilles as $grille) {
            $a = $this->lignes_de($ancienne, $grille, $noms);
            $b = $this->lignes_de($nouvelle, $grille, $noms);
            foreach ($this->comparer($a, $b) as $ligne) {
                $resultat[] = $ligne;
            }
        }
        return $resultat;
    }

    private function lignes_de($config, $grille, $noms) {
        $lignes = array();
        foreach ($config ? $config['lignes'] : array() as $ligne) {
            if ($ligne['composante'] === $grille) {
                $lignes[] = $this->cellules($config['domaine'], $ligne,
                    $noms);
            }
        }
        return $lignes;
    }

    /** Plus longue suite commune : le reste est retiré ou ajouté */
    private function comparer($a, $b) {
        $n = count($a);
        $m = count($b);
        $long = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $long[$i][$j] = $a[$i] === $b[$j]
                    ? $long[$i + 1][$j + 1] + 1
                    : max($long[$i + 1][$j], $long[$i][$j + 1]);
            }
        }
        $resultat = array();
        $i = $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                $resultat[] = array('etat' => '=', 'cellules' => $a[$i++]);
                $j++;
            } elseif ($j >= $m
                || ($i < $n && $long[$i + 1][$j] >= $long[$i][$j + 1])) {
                $resultat[] = array('etat' => '-', 'cellules' => $a[$i++]);
            } else {
                $resultat[] = array('etat' => '+', 'cellules' => $b[$j++]);
            }
        }
        return $resultat;
    }

    /** Noms écrits dans le fichier : colonne => (valeur => nom) */
    private function noms($connus) {
        $noms = self::NOMS;
        $noms['type_vol'] = $connus['types_vol'];
        if (isset($connus['categories'])) {
            $noms['categorie'] += $connus['categories'];
        }
        $noms['ticket_type'] = isset($connus['noms_tickets'])
            ? $connus['noms_tickets'] : array();
        return $noms;
    }

    /** Une ligne de grille, dans l'ordre des colonnes */
    private function cellules($domaine, $ligne, $noms) {
        $ligne += Grilles_vocabulaire::LIGNE;
        $cellules = array($ligne['composante']);
        foreach (Grilles_vocabulaire::CRITERES[$domaine] as $critere) {
            $valeurs = array();
            foreach (isset($ligne['criteres'][$critere])
                ? $ligne['criteres'][$critere] : array() as $valeur) {
                $valeurs[] = isset($noms[$critere])
                    ? $this->nom($valeur, $noms[$critere])
                    : (string) $valeur;
            }
            sort($valeurs);
            $cellules[] = implode(self::SEPARATEUR, $valeurs);
        }
        $ligne['quantite_parametre'] = str_replace('.', ',',
            (string) (float) $ligne['quantite_parametre']);
        $ligne['ignorer_prix_nul'] =
            self::OUI_NON[$ligne['ignorer_prix_nul'] ? 1 : 0];
        if ($ligne['ticket_type'] !== NULL) {
            $ligne['ticket_type'] = $this->nom($ligne['ticket_type'],
                $noms['ticket_type']);
        }
        foreach (self::FACTURATION[$domaine] as $colonne) {
            $cellules[] = (string) $ligne[$colonne];
        }
        return $cellules;
    }

    /** Nom d'une valeur, ou son numéro si le nom ne la désigne pas */
    private function nom($valeur, $noms) {
        $nom = isset($noms[$valeur]) ? trim($noms[$valeur]) : '';
        $sur = $nom !== '' && !is_numeric($nom)
            && strpos($nom, '|') === FALSE
            && $this->numero($nom, $noms) === (string) $valeur;
        return $sur ? $nom : (string) $valeur;
    }

    /**
     * Numéro d'une valeur citée par son nom. Un nom inconnu est gardé tel
     * quel : la validation le signale et empêche l'activation.
     */
    private function numero($nom, $noms) {
        $minuscules = mb_strtolower($nom, 'UTF-8');
        foreach ($noms as $numero => $connu) {
            if (mb_strtolower(trim($connu), 'UTF-8') === $minuscules) {
                return (string) $numero;
            }
        }
        return $nom;
    }

    private function lire($contenu, $separateur) {
        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);
        $lignes = array();
        for ($n = 1; ($c = fgetcsv($flux, 0, $separateur, '"', ''))
            !== FALSE; $n++) {
            $lignes[$n] = array_map(array($this, 'deproteger'), $c);
        }
        fclose($flux);
        return $lignes;
    }

    private function lire_ligne($domaine, $colonnes, $cellules, $noms) {
        $r = array();
        foreach ($colonnes as $i => $colonne) {
            $cellule = isset($cellules[$i]) ? $cellules[$i] : '';
            // Les espaces d'un libellé comptent
            $r[$colonne] = $colonne === 'libelle'
                ? $cellule : trim($cellule);
        }
        $criteres = array();
        foreach (Grilles_vocabulaire::CRITERES[$domaine] as $c) {
            $valeurs = array_filter(array_map('trim',
                explode('|', $r[$c])), 'strlen');
            foreach ($valeurs as $valeur) {
                if (isset($noms[$c])) {
                    $valeur = $this->numero($valeur, $noms[$c]);
                }
                if (isset(self::NOMS[$c]) && self::NOMS[$c]
                    === self::OUI_NON && !in_array($valeur,
                    array('0', '1'), TRUE)) {
                    return NULL;
                }
                $criteres[$c][] = $valeur;
            }
        }
        $nul = $this->oui_non($r['ignorer_prix_nul']);
        if ($nul === NULL) {
            return NULL;
        }
        if (!empty($r['ticket_type'])) {
            $r['ticket_type'] = $this->numero($r['ticket_type'],
                $noms['ticket_type']);
        }
        $lues = Grilles_vocabulaire::lire_lignes($domaine, array(array(
            'composante' => $r['grille'],
            'criteres' => $criteres,
            'ignorer_prix_nul' => $nul,
        ) + $r));
        return $lues ? $lues[0] : NULL;
    }

    private function oui_non($valeur) {
        $valeurs = array('oui' => 1, 'non' => 0, '1' => 1, '0' => 0);
        $valeur = mb_strtolower($valeur, 'UTF-8');
        return isset($valeurs[$valeur]) ? $valeurs[$valeur] : NULL;
    }

    /** Un tableur réécrit souvent les dates au format jj/mm/aaaa */
    private function date($cellules) {
        $valeur = isset($cellules[1]) ? $cellules[1] : '';
        foreach (array('Y-m-d', 'd/m/Y') as $format) {
            $date = DateTime::createFromFormat("!$format", $valeur);
            if ($date && $date->format($format) === $valeur) {
                return $date->format('Y-m-d');
            }
        }
        return '';
    }

    /**
     * Une apostrophe évite que le tableur exécute le texte comme formule,
     * ou réécrive comme un nombre un texte tel que « 1.50 »
     */
    private function proteger($cellule) {
        return preg_match(self::A_PROTEGER, $cellule)
            ? "'" . $cellule : $cellule;
    }

    private function deproteger($cellule) {
        $cellule = (string) $cellule;
        return $cellule !== '' && $cellule[0] === "'"
            && preg_match(self::A_PROTEGER, substr($cellule, 1))
            ? substr($cellule, 1) : $cellule;
    }

    private function texte($cle, $valeur = '') {
        return sprintf($this->CI->lang->line('grilles_echange_' . $cle),
            $valeur);
    }
}
