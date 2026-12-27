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
 * Ajout d'un club à l'hébergement commun (conception multi-clubs §8, PRD
 * EF19), depuis la console ou la ligne de commande.
 *
 * L'opérateur fournit l'identifiant du club, ses adresses, son identité
 * (sigle, nom), l'accès à la base qu'il a créée pour lui, et le premier
 * administrateur. La séquence :
 *  1. contrôles sans rien écrire : saisie, identifiant libre, adresses
 *     libres, schéma initial au niveau du code, base fournie accessible, vide
 *     et réservée au club ;
 *  2. répertoire du club et sa configuration propre : identité, titre,
 *     clés de données et secrets générés ;
 *  3. schéma initial chargé, comptes de test retirés, premier administrateur ;
 *  4. déclaration du club, active, et index des adresses, en dernier.
 * Un échec à l'étape 2 ou 3 défait ce qui a été fait : la base redevient
 * vide, le répertoire du club est supprimé, rien n'est déclaré ; l'opérateur
 * peut recommencer avec la même base.
 *
 * S'exécute dans le contexte plateforme : aucune base de club n'y est
 * chargée, la base du nouveau club est atteinte par mysqli.
 */
require_once __DIR__ . '/Plateforme_clubs.php';
require_once __DIR__ . '/Registre_clubs.php';
require_once __DIR__ . '/Base_club.php';
require_once __DIR__ . '/Schema_initial.php';
require_once __DIR__ . '/Premier_administrateur.php';
require_once __DIR__ . '/Secret_box.php';
require_once __DIR__ . '/Config_commune.php';

class Ajout_club {

    /** Longueur maximale du sigle et du nom du club */
    const SIGLE_MAX = 32;
    const NOM_MAX = 100;

    private $data_root;
    private $schema;
    private $niveau_code;
    private $sel;
    private $config_commune;

    /**
     * @param string $data_root racine de données de la plateforme
     * @param string $schema schéma initial (install/gvv_init.sql)
     * @param int $niveau_code niveau de migration attendu par le code
     * @param string $sel sel des mots de passe (DX_salt) de la configuration
     *        commune : un club qui vient d'être ajouté n'en a pas de propre
     * @param string|null $config_commune répertoire de configuration commun,
     *        à contrôler avant l'ajout (Config_commune) ; null : pas de contrôle
     */
    public function __construct($data_root, $schema, $niveau_code, $sel = '', $config_commune = null) {
        $this->data_root = rtrim($data_root, '/');
        $this->schema = $schema;
        $this->niveau_code = (int) $niveau_code;
        $this->sel = (string) $sel;
        $this->config_commune = $config_commune;
    }

    /**
     * Erreurs de la saisie, contrôlées sans connexion ni écriture (liste
     * vide si elle est acceptable).
     *
     * @param array $d adresse_principale, adresses_secondaires, sigle, nom,
     *        base (hostname, username, password, database), administrateur
     *        (identifiant, email, mot_de_passe)
     * @return string[]
     */
    public function erreurs($club, array $d) {
        if (!Plateforme_clubs::identifiant_valide($club)) {
            return array('identifiant de club invalide ou réservé : minuscules, chiffres et tirets, 32 caractères au plus');
        }
        $e = array();
        if (Plateforme_clubs::club_declare($this->data_root, $club)) {
            $e[] = "le club $club est déjà déclaré";
        } elseif (file_exists($this->repertoire($club))) {
            $e[] = "le répertoire {$this->repertoire($club)} existe déjà : il appartient à un club en cours de création ou mal retiré";
        }
        foreach (array('sigle' => self::SIGLE_MAX, 'nom' => self::NOM_MAX) as $cle => $max) {
            $v = isset($d[$cle]) && is_string($d[$cle]) ? trim($d[$cle]) : '';
            if ($v === '' || mb_strlen($v) > $max) {
                $e[] = "le $cle du club est requis, $max caractères au plus";
            }
        }
        $base = isset($d['base']) && is_array($d['base']) ? $d['base'] : array();
        $e = array_merge($e, Base_club::erreurs_acces($base));
        $declaration = $this->declaration($d, $base);
        // L'accès à la base est déjà contrôlé par Base_club
        $erreurs_declaration = array_values(array_filter(Plateforme_clubs::erreurs_declaration($declaration),
            function ($erreur) { return strpos($erreur, 'base') !== 0; }));
        if ($erreurs_declaration) {
            $e = array_merge($e, $erreurs_declaration);
        } elseif (!$e) {
            $index = Plateforme_clubs::construire_index($this->data_root, array($club => $declaration));
            $e = array_merge($e, $index['erreurs']);
        }
        $a = isset($d['administrateur']) && is_array($d['administrateur']) ? $d['administrateur'] : array();
        $e = array_merge($e, Premier_administrateur::erreurs(
            isset($a['identifiant']) ? $a['identifiant'] : null,
            isset($a['email']) ? $a['email'] : null,
            isset($a['mot_de_passe']) ? $a['mot_de_passe'] : null));
        $niveau = Schema_initial::niveau_fichier($this->schema);
        if ($niveau !== $this->niveau_code) {
            $e[] = sprintf('le schéma initial %s est au niveau %s, le code attend le niveau %d : régénérez-le (php bin/gvv_schema_initial.php)',
                basename($this->schema), $niveau === null ? 'inconnu' : $niveau, $this->niveau_code);
        }
        return array_merge($e, $this->erreurs_config_commune());
    }

    /**
     * Refus qui ne dépend pas de la saisie, à annoncer avant de la demander :
     * réglages propres à un club restés dans les fichiers communs.
     *
     * @return string[]
     */
    public function erreurs_config_commune() {
        if ($this->config_commune === null) {
            return array();
        }
        $restes = Config_commune::reglages_de_club($this->config_commune);
        if (!$restes) {
            return array();
        }
        return array('les fichiers communs de ' . rtrim($this->config_commune, '/')
            . ' contiennent des réglages propres à un club, dont le nouveau club hériterait : '
            . Config_commune::resume($restes) . '. Rangez-les dans le club qui les possède :'
            . ' gvvctl fichiers-communs <club>, sur le serveur'
            . ' (doc/devops/hebergement_multi_clubs.md, « Réglages de club dans les fichiers communs »)');
    }

    /**
     * Ajoute un club.
     *
     * @return array la déclaration écrite
     * @throws RuntimeException refus, ou échec après lequel tout est défait
     */
    public function ajouter($club, array $d) {
        $erreurs = $this->erreurs($club, $d);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        Base_club::verifier_nouvelle($d['base']);

        $repertoire = $this->repertoire($club);
        $cnx = null;
        try {
            // Premier club d'une plateforme neuve : clubs/ n'existe pas
            // encore. Il reste en place si l'ajout est défait.
            $this->creer_repertoire($this->data_root . '/clubs/');
            $this->creer_repertoire($repertoire);
            $this->creer_repertoire($repertoire . 'config');
            $this->ecrire_configuration($repertoire . 'config/', $d);

            $cnx = $this->connecter($d['base']);
            $erreurs_sql = Schema_initial::charger($this->schema, $cnx);
            if ($erreurs_sql) {
                throw new RuntimeException('chargement du schéma initial : ' . implode(' ; ', array_slice($erreurs_sql, 0, 3)));
            }
            $this->verifier_niveau($cnx);
            Premier_administrateur::retirer_comptes($cnx);
            $a = $d['administrateur'];
            Premier_administrateur::creer($cnx, $a['identifiant'], $a['email'], $a['mot_de_passe'], $this->sel);

            $declaration = $this->declaration($d, $d['base']);
            (new Registre_clubs($this->data_root))->ecrire($club, $declaration);
        } catch (Throwable $e) {
            $this->defaire($cnx, $repertoire);
            throw new RuntimeException($e->getMessage() . ' ; rien n\'a été déclaré, la base fournie a été vidée', 0, $e);
        } finally {
            if ($cnx) {
                $cnx->close();
            }
        }
        return $declaration;
    }

    private function repertoire($club) {
        return $this->data_root . '/clubs/' . $club . '/';
    }

    private function declaration(array $d, array $base) {
        return array(
            'statut' => 'actif',
            'adresse_principale' => isset($d['adresse_principale']) ? $d['adresse_principale'] : '',
            'adresses_secondaires' => isset($d['adresses_secondaires']) && is_array($d['adresses_secondaires'])
                ? array_values($d['adresses_secondaires']) : array(),
            'base' => $base,
            'cle_session' => bin2hex(random_bytes(32)),
        );
    }

    /**
     * Configuration propre au club : son identité, son titre, ses clés de
     * données et ses secrets, générés. Le reste vient des fichiers communs
     * (conception §5 et §8).
     */
    private function ecrire_configuration($config, array $d) {
        $entete = "<?php if (!defined('BASEPATH')) exit('No direct script access allowed');\n";
        $this->ecrire($config . 'club.php', $entete
            . "// Identité du club, écrite à son ajout par la plateforme. Les autres réglages\n"
            . "// viennent du fichier commun application/config/club.php.\n"
            . '$config[\'sigle_club\'] = ' . var_export(trim($d['sigle']), true) . ";\n"
            . '$config[\'nom_club\'] = ' . var_export(trim($d['nom']), true) . ";\n", 0660);
        $this->ecrire($config . 'program.php', $entete
            . "// Titre et secrets du club, écrits à son ajout par la plateforme. Les autres\n"
            . "// réglages viennent du fichier commun application/config/program.php.\n"
            . '$config[\'program_title\'] = ' . var_export(trim($d['nom']), true) . ";\n"
            . "// Phrase de chiffrement des fichiers du club : la changer rend illisibles\n"
            . "// les fichiers déjà chiffrés.\n"
            . '$config[\'passphrase\'] = \'' . bin2hex(random_bytes(24)) . "';\n"
            . "// Secrets de déclenchement des tâches planifiées par une adresse web\n"
            . '$config[\'reservation_scheduler_secret\'] = \'' . bin2hex(random_bytes(24)) . "';\n"
            . '$config[\'alarm_scheduler_secret\'] = \'' . bin2hex(random_bytes(24)) . "';\n", 0660);
        $this->ecrire($config . 'helloasso_crypto.php', $entete
            . "// Clé de chiffrement des secrets HelloAsso du club, générée à son ajout.\n"
            . "// Ne pas la modifier ni la publier : sans elle, les secrets enregistrés sont perdus.\n"
            . '$config[\'helloasso_crypto_key\'] = \'' . bin2hex(random_bytes(32)) . "';\n", 0640);
        $this->ecrire($config . 'agenda_google.php', Secret_box::contenu_fichier_cle(), 0640);
    }

    private function ecrire($fichier, $contenu, $mode) {
        if (@file_put_contents($fichier, $contenu, LOCK_EX) === false || !@chmod($fichier, $mode)) {
            throw new RuntimeException("impossible d'écrire $fichier");
        }
    }

    private function creer_repertoire($repertoire) {
        if (!is_dir($repertoire) && !@mkdir($repertoire, 02770) && !is_dir($repertoire)) {
            throw new RuntimeException("impossible de créer $repertoire");
        }
        // Le umask a pu retirer des droits à la création
        if ((fileperms($repertoire) & 07777) !== 02770) {
            @chmod($repertoire, 02770);
        }
    }

    private function connecter(array $base) {
        mysqli_report(MYSQLI_REPORT_OFF);
        $cnx = mysqli_init();
        if (!@$cnx->real_connect($base['hostname'], $base['username'], $base['password'], $base['database'])) {
            throw new RuntimeException("connexion impossible à la base {$base['database']} : " . mysqli_connect_error());
        }
        $cnx->set_charset('utf8mb4');
        return $cnx;
    }

    private function verifier_niveau(mysqli $cnx) {
        $res = $cnx->query('SELECT MAX(version) FROM migrations');
        $niveau = $res ? (int) $res->fetch_row()[0] : 0;
        if ($niveau !== $this->niveau_code) {
            throw new RuntimeException("la base chargée est au niveau $niveau, le code attend le niveau {$this->niveau_code}");
        }
    }

    /**
     * Défait un ajout interrompu : base vidée, répertoire du club supprimé.
     */
    private function defaire($cnx, $repertoire) {
        if ($cnx) {
            try {
                Schema_initial::vider($cnx);
            } catch (RuntimeException $e) {
                // L'erreur d'origine reste celle qui est signalée
            }
        }
        $this->supprimer($repertoire);
    }

    private function supprimer($chemin) {
        $chemin = rtrim($chemin, '/');
        if (is_link($chemin) || is_file($chemin)) {
            @unlink($chemin);
        } elseif (is_dir($chemin)) {
            foreach (scandir($chemin) as $entree) {
                if ($entree !== '.' && $entree !== '..') {
                    $this->supprimer($chemin . '/' . $entree);
                }
            }
            @rmdir($chemin);
        }
    }
}
