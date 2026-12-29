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
 * Les types de vol sont écrits par leur nom : leurs numéros peuvent avoir
 * un autre sens dans un autre club.
 */
class Grilles_echange {

    /** Première cellule du fichier */
    const FORMAT = 'gvv_grilles_tarifaires';

    const TAILLE_MAX = 1000000;

    const COLONNES = array('grille', 'type_vol', 'double_commande',
        'machine', 'produit_source', 'produit', 'produit_defaut',
        'quantite_fonction', 'quantite_parametre', 'libelle', 'facture_a',
        'ignorer_prix_nul');

    /** Entre deux valeurs acceptées par un même critère */
    const SEPARATEUR = ' | ';

    const A_PROTEGER = "/^([=+\\-@\t\r']|\d+\.\d+$)/";

    private $CI;

    public function __construct() {
        $this->CI = &get_instance();
        $this->CI->lang->load('grilles');
    }

    /**
     * @param array $types types de vol du club (numéro => nom)
     * @param string $section nom de la section, pour information
     * @return array lignes du fichier, pour csv_file()
     */
    public function exporter($config, $types, $section) {
        $lignes = array(
            array(self::FORMAT, $config['domaine']),
            array('section', $section),
            array('date_effet', $config['date_effet']),
            array('commentaire', (string) $config['commentaire']),
            array(''),
            self::COLONNES,
        );
        foreach ($config['lignes'] as $ligne) {
            $lignes[] = $this->cellules($ligne, $types);
        }
        return array_map(function ($cellules) {
            return array_map(array($this, 'proteger'), $cellules);
        }, $lignes);
    }

    /**
     * @return array config (domaine, date_effet, commentaire, lignes) et
     *     erreurs ; la configuration n'est utilisable que sans erreur
     */
    public function importer($contenu, $domaine, $types) {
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
            $contenu, $m) || $m[2] !== $domaine) {
            return array('config' => $config,
                'erreurs' => array($this->texte('format')));
        }

        $erreurs = array();
        $colonnes = NULL;
        foreach ($this->lire($contenu, $m[1]) as $numero => $cellules) {
            if (implode('', $cellules) === ''
                || $cellules[0] === self::FORMAT) {
                continue;
            }
            if ($colonnes) {
                $ligne = $this->lire_ligne($domaine, $colonnes, $cellules,
                    $types);
                if ($ligne) {
                    $config['lignes'][] = $ligne;
                } else {
                    $erreurs[] = $this->texte('ligne', $numero);
                }
            } elseif ($cellules[0] === 'grille') {
                $colonnes = array_filter($cellules, 'strlen');
                $ecart = array_merge(
                    array_diff(self::COLONNES, $colonnes),
                    array_diff($colonnes, self::COLONNES));
                if ($ecart || count($colonnes) > count(self::COLONNES)) {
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
    public function differences($ancienne, $nouvelle, $types) {
        $resultat = array();
        $grilles = array_keys(
            Grilles_vocabulaire::COMPOSANTES[$nouvelle['domaine']]);
        foreach ($grilles as $grille) {
            $a = $this->lignes_de($ancienne, $grille, $types);
            $b = $this->lignes_de($nouvelle, $grille, $types);
            foreach ($this->comparer($a, $b) as $ligne) {
                $resultat[] = $ligne;
            }
        }
        return $resultat;
    }

    private function lignes_de($config, $grille, $types) {
        $lignes = array();
        foreach ($config ? $config['lignes'] : array() as $ligne) {
            if ($ligne['composante'] === $grille) {
                $lignes[] = $this->cellules($ligne, $types);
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

    /** Une ligne de grille, dans l'ordre des colonnes */
    private function cellules($ligne, $types) {
        $ligne += Grilles_vocabulaire::LIGNE;
        $criteres = $ligne['criteres'] + array('type_vol' => array(),
            'double_commande' => array(), 'machine' => array());
        $noms = array();
        foreach ($criteres['type_vol'] as $type) {
            $noms[] = $this->nom_type($type, $types);
        }
        sort($criteres['double_commande']);
        sort($criteres['machine']);
        sort($noms);
        $dc = array();
        foreach ($criteres['double_commande'] as $valeur) {
            $dc[] = $valeur ? 'oui' : 'non';
        }
        return array(
            $ligne['composante'],
            implode(self::SEPARATEUR, $noms),
            implode(self::SEPARATEUR, $dc),
            implode(self::SEPARATEUR, $criteres['machine']),
            $ligne['produit_source'],
            (string) $ligne['produit'],
            (string) $ligne['produit_defaut'],
            $ligne['quantite_fonction'],
            str_replace('.', ',', (string) (float)
                $ligne['quantite_parametre']),
            (string) $ligne['libelle'],
            $ligne['facture_a'],
            $ligne['ignorer_prix_nul'] ? 'oui' : 'non',
        );
    }

    /** Nom du type, ou son numéro si le nom ne permet pas de le retrouver */
    private function nom_type($type, $types) {
        $nom = isset($types[$type]) ? trim($types[$type]) : '';
        $sur = $nom !== '' && !is_numeric($nom)
            && strpos($nom, '|') === FALSE
            && $this->numero_type($nom, $types) === (string) $type;
        return $sur ? $nom : (string) $type;
    }

    /**
     * Numéro d'un type cité par son nom. Un nom inconnu est gardé tel
     * quel : la validation le signale et empêche l'activation.
     */
    private function numero_type($nom, $types) {
        $minuscules = mb_strtolower($nom, 'UTF-8');
        foreach ($types as $numero => $connu) {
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

    private function lire_ligne($domaine, $colonnes, $cellules, $types) {
        $r = array();
        foreach ($colonnes as $i => $colonne) {
            $r[$colonne] = isset($cellules[$i]) ? $cellules[$i] : '';
        }
        $criteres = array();
        foreach (array('type_vol', 'double_commande', 'machine') as $c) {
            $valeurs = array_filter(array_map('trim',
                explode('|', $r[$c])), 'strlen');
            foreach ($valeurs as $valeur) {
                if ($c === 'type_vol') {
                    $valeur = $this->numero_type($valeur, $types);
                } elseif ($c === 'double_commande') {
                    $valeur = $this->oui_non($valeur);
                    if ($valeur === NULL) {
                        return NULL;
                    }
                }
                $criteres[$c][] = $valeur;
            }
        }
        $nul = $this->oui_non($r['ignorer_prix_nul']);
        if ($nul === NULL) {
            return NULL;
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
        $cellule = trim((string) $cellule);
        return $cellule !== '' && $cellule[0] === "'"
            && preg_match(self::A_PROTEGER, substr($cellule, 1))
            ? substr($cellule, 1) : $cellule;
    }

    private function texte($cle, $valeur = '') {
        return sprintf($this->CI->lang->line('grilles_echange_' . $cle),
            $valeur);
    }
}
