<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Registre des clubs de l'hébergement commun (conception multi-clubs §2,
 * §3) : seul chemin, avec la saisie à la main, par lequel les déclarations
 * des clubs (club_plateforme.php) sont écrites. Utilisé par la console et
 * par les commandes de la plateforme.
 *
 * Chaque écriture se fait sous un verrou commun à tout le registre
 * (plateforme/registre.lock) : l'index des adresses est calculé avec la
 * nouvelle déclaration avant toute écriture, puis la déclaration et l'index
 * sont remplacés de façon atomique. Une déclaration invalide, un identifiant
 * invalide ou réservé, ou une adresse déjà prise sont refusés sans rien
 * écrire ; l'index reste toujours cohérent avec les déclarations.
 *
 * Chargeable avant CodeIgniter.
 */
require_once __DIR__ . '/Plateforme_clubs.php';

class Registre_clubs {

    /** Ordre des clés d'une déclaration écrite par le registre */
    const CLES = array('statut', 'adresse_principale', 'adresses_secondaires', 'base', 'cle_session');

    private $data_root;

    /**
     * @param string $data_root racine de données de la plateforme
     */
    public function __construct($data_root) {
        $this->data_root = rtrim($data_root, '/');
    }

    /**
     * Clubs déclarés, par identifiant. Une déclaration illisible figure dans
     * la liste avec son erreur, sans ses autres valeurs.
     *
     * @return array[] club, statut, adresse_principale, adresses (normalisées,
     *         principale comprise), erreur (null si la déclaration est valide)
     */
    public function clubs() {
        $liste = array();
        $fichiers = glob($this->data_root . '/clubs/*/club_plateforme.php') ?: array();
        sort($fichiers);
        foreach ($fichiers as $fichier) {
            $club = basename(dirname($fichier));
            $entree = array('club' => $club, 'statut' => null, 'adresse_principale' => null,
                'adresses' => array(), 'erreur' => null);
            try {
                $d = Plateforme_clubs::lire_declaration($this->data_root, $club);
                $entree['statut'] = $d['statut'];
                $entree['adresse_principale'] = $d['adresse_principale'];
                $entree['adresses'] = $d['adresses'];
            } catch (RuntimeException $e) {
                $entree['erreur'] = $e->getMessage();
            }
            $liste[] = $entree;
        }
        return $liste;
    }

    /**
     * Déclaration validée d'un club.
     *
     * @throws RuntimeException club non déclaré, identifiant ou déclaration invalide
     */
    public function lire($club) {
        return Plateforme_clubs::lire_declaration($this->data_root, $club);
    }

    /**
     * Écrit la déclaration d'un club, nouveau ou déjà déclaré, et régénère
     * l'index des adresses dans la même opération.
     *
     * @param array $declaration statut, adresse_principale, adresses_secondaires
     *        (facultatif), base, cle_session
     * @throws RuntimeException refus (rien n'est écrit) ou écriture impossible
     */
    public function ecrire($club, array $declaration) {
        $this->sous_verrou(function () use ($club, $declaration) {
            $this->ecrire_sans_verrou($club, $declaration);
        });
    }

    /**
     * Change les adresses d'un club. L'adresse principale est une adresse
     * complète terminée par /, ou un simple nom d'hôte : elle garde alors le
     * protocole de l'adresse principale actuelle. Les adresses secondaires
     * sont des noms d'hôte ; celles qui répètent la principale sont ignorées.
     *
     * @param string[] $secondaires
     * @throws RuntimeException refus (rien n'est écrit) ou écriture impossible
     */
    public function changer_adresses($club, $principale, array $secondaires = array()) {
        $this->sous_verrou(function () use ($club, $principale, $secondaires) {
            $d = $this->lire_brut($club);
            if (is_string($principale) && strpos($principale, '://') === false
                && Plateforme_clubs::normaliser_hote($principale) !== null) {
                $protocole = parse_url((string) $d['adresse_principale'], PHP_URL_SCHEME) ?: 'https';
                $principale = $protocole . '://' . Plateforme_clubs::normaliser_hote($principale) . '/';
            }
            $d['adresse_principale'] = $principale;
            $hote = Plateforme_clubs::hote_de_l_adresse($principale);
            $liste = array();
            foreach ($secondaires as $a) {
                $n = Plateforme_clubs::normaliser_hote($a);
                if ($n === null) {
                    $liste[] = $a; // refusée par la validation, avec son nom
                } elseif ($n !== $hote && !in_array($n, $liste, true)) {
                    $liste[] = $n;
                }
            }
            $d['adresses_secondaires'] = $liste;
            $this->ecrire_sans_verrou($club, $d);
        });
    }

    /**
     * Désactive un club : son adresse affiche une page d'indisponibilité ;
     * les commandes restent possibles pour l'opérateur.
     *
     * @return bool faux si le club était déjà désactivé
     * @throws RuntimeException club non déclaré ou écriture impossible
     */
    public function desactiver($club) {
        return $this->changer_statut($club, 'desactive');
    }

    /**
     * Réactive un club désactivé.
     *
     * @return bool faux si le club était déjà actif
     * @throws RuntimeException club non déclaré ou écriture impossible
     */
    public function activer($club) {
        return $this->changer_statut($club, 'actif');
    }

    /**
     * Régénère l'index des adresses à partir des déclarations, par exemple
     * après une déclaration écrite à la main.
     *
     * @return array index écrit (adresse => club)
     * @throws RuntimeException déclaration invalide, adresse revendiquée deux
     *         fois ou écriture impossible : l'index précédent reste en place
     */
    public function regenerer_index() {
        return $this->sous_verrou(function () {
            $r = Plateforme_clubs::construire_index($this->data_root);
            if ($r['erreurs']) {
                throw new RuntimeException(implode(' ; ', $r['erreurs']));
            }
            Plateforme_clubs::ecrire_index($this->data_root, $r['index']);
            return $r['index'];
        });
    }

    /**
     * Retire la déclaration d'un club désactivé, puis exécute la suppression
     * de ses fichiers, le verrou étant tenu. L'index est réécrit sans le club
     * avant toute suppression : s'il ne peut pas l'être, la déclaration est
     * remise en place et rien n'est supprimé.
     *
     * @param callable $supprimer suppression du répertoire du club, appelée
     *        une fois le club retiré de l'index
     * @return array déclaration retirée
     * @throws RuntimeException club non déclaré ou encore actif, index
     *         impossible à écrire (rien n'a changé), ou échec de $supprimer
     *         (le club n'est plus déclaré)
     */
    public function retirer($club, callable $supprimer) {
        return $this->sous_verrou(function () use ($club, $supprimer) {
            $d = $this->lire_brut($club);
            if (!isset($d['statut']) || $d['statut'] !== 'desactive') {
                throw new RuntimeException("le club $club doit être désactivé avant d'être retiré");
            }
            $fichier = Plateforme_clubs::fichier_declaration($this->data_root, $club);
            $mise_de_cote = $fichier . '.retrait';
            if (!@rename($fichier, $mise_de_cote)) {
                throw new RuntimeException("impossible de retirer la déclaration $fichier");
            }
            try {
                $r = Plateforme_clubs::construire_index($this->data_root);
                if ($r['erreurs']) {
                    throw new RuntimeException(implode(' ; ', $r['erreurs']));
                }
                Plateforme_clubs::ecrire_index($this->data_root, $r['index']);
            } catch (RuntimeException $e) {
                @rename($mise_de_cote, $fichier);
                throw $e;
            }
            $supprimer();
            return $d;
        });
    }

    private function changer_statut($club, $statut) {
        return $this->sous_verrou(function () use ($club, $statut) {
            $d = $this->lire_brut($club);
            if (isset($d['statut']) && $d['statut'] === $statut) {
                return false;
            }
            $d['statut'] = $statut;
            $this->ecrire_sans_verrou($club, $d);
            return true;
        });
    }

    /**
     * Déclaration telle qu'elle est écrite dans le fichier.
     */
    private function lire_brut($club) {
        if (!Plateforme_clubs::club_declare($this->data_root, $club)) {
            throw new RuntimeException(Plateforme_clubs::identifiant_valide($club)
                ? "club $club non déclaré" : 'identifiant de club invalide ou réservé');
        }
        $d = include Plateforme_clubs::fichier_declaration($this->data_root, $club);
        if (!is_array($d)) {
            throw new RuntimeException("déclaration du club $club illisible");
        }
        return $d;
    }

    /**
     * Écriture d'une déclaration et de l'index, le verrou étant tenu.
     */
    private function ecrire_sans_verrou($club, array $declaration) {
        if (!Plateforme_clubs::identifiant_valide($club)) {
            throw new RuntimeException('identifiant de club invalide ou réservé');
        }
        $erreurs = Plateforme_clubs::erreurs_declaration($declaration);
        if ($erreurs) {
            throw new RuntimeException("$club : " . implode(' ; ', $erreurs));
        }
        $r = Plateforme_clubs::construire_index($this->data_root, array($club => $declaration));
        if ($r['erreurs']) {
            throw new RuntimeException(implode(' ; ', $r['erreurs']));
        }

        $fichier = Plateforme_clubs::fichier_declaration($this->data_root, $club);
        $dir = dirname($fichier);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 02770, true) && !is_dir($dir)) {
                throw new RuntimeException("impossible de créer $dir");
            }
            @chmod($dir, 02770);
        }
        $avant = is_file($fichier) ? file_get_contents($fichier) : null;
        Plateforme_clubs::ecrire_atomique($fichier, $this->contenu($declaration));
        try {
            Plateforme_clubs::ecrire_index($this->data_root, $r['index']);
        } catch (RuntimeException $e) {
            // L'index n'a pas changé : la déclaration reprend son état précédent
            if ($avant === null) {
                @unlink($fichier);
            } else {
                Plateforme_clubs::ecrire_atomique($fichier, $avant);
            }
            throw $e;
        }
    }

    private function contenu(array $declaration) {
        $ordonnee = array();
        foreach (self::CLES as $cle) {
            if (array_key_exists($cle, $declaration)) {
                $ordonnee[$cle] = $declaration[$cle];
            }
        }
        $ordonnee += $declaration;
        return "<?php\n// Déclaration du club, écrite par le registre de la plateforme : modèle\n"
            . "// commenté dans application/config/club_plateforme.example.php.\n"
            . 'return ' . var_export($ordonnee, true) . ";\n";
    }

    /**
     * Exécute une opération sous le verrou exclusif du registre.
     */
    private function sous_verrou(callable $operation) {
        $dir = $this->data_root . '/plateforme';
        if (!is_dir($dir) && !@mkdir($dir, 02770, true) && !is_dir($dir)) {
            throw new RuntimeException("impossible de créer $dir");
        }
        $fichier = $dir . '/registre.lock';
        $nouveau = !is_file($fichier);
        $verrou = @fopen($fichier, 'c');
        if ($nouveau && $verrou !== false) {
            @chmod($fichier, 0660);
        }
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new RuntimeException("impossible de verrouiller le registre ($dir/registre.lock)");
        }
        try {
            return $operation();
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }
}
