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
 * Réinitialisation de la base d'un club (conception multi-clubs §8 ; EF48) :
 * la base repart de l'état qu'elle avait juste après l'ajout du club, avec un
 * nouveau premier administrateur. Sur confirmation (saisie de l'identifiant
 * du club) :
 *   1. connexion avec les accès de la déclaration ;
 *   2. base vidée ;
 *   3. schéma initial chargé, niveau contrôlé, comptes du schéma initial
 *      retirés, premier administrateur créé.
 * La déclaration, la configuration, les clés et les fichiers du club ne
 * changent pas. Aucune sauvegarde n'est faite. Un échec laisse une base vide
 * ou incomplète ; la réinitialisation peut être relancée.
 *
 * Chargeable avant CodeIgniter : s'exécute dans le contexte plateforme,
 * la base du club est atteinte par mysqli.
 */
require_once __DIR__ . '/Registre_clubs.php';
require_once __DIR__ . '/Base_club.php';
require_once __DIR__ . '/Schema_initial.php';
require_once __DIR__ . '/Premier_administrateur.php';

class Reinitialisation_club {

    private $registre;
    private $schema;
    private $niveau_code;
    private $sel;

    /**
     * @param string $data_root racine des données de la plateforme
     * @param string $schema schéma initial (install/gvv_init.sql)
     * @param int $niveau_code niveau de migration attendu par le code
     * @param string $sel sel des mots de passe (DX_salt) de la configuration
     *        commune, comme à l'ajout
     */
    public function __construct($data_root, $schema, $niveau_code, $sel = '') {
        $this->registre = new Registre_clubs(rtrim($data_root, '/'));
        $this->schema = $schema;
        $this->niveau_code = (int) $niveau_code;
        $this->sel = (string) $sel;
    }

    /**
     * Erreurs de la saisie, contrôlées sans connexion ni écriture (liste
     * vide si elle est acceptable).
     *
     * @param string $confirmation identifiant du club ressaisi
     * @param array $a premier administrateur : identifiant, email,
     *        mot_de_passe
     * @return string[]
     */
    public function erreurs($club, $confirmation, array $a) {
        try {
            $this->registre->lire($club);
        } catch (RuntimeException $e) {
            return array($e->getMessage());
        }
        $e = array();
        if ((string) $confirmation !== (string) $club) {
            $e[] = "confirmation incorrecte : saisissez l'identifiant du club, $club";
        }
        $e = array_merge($e, Premier_administrateur::erreurs(
            isset($a['identifiant']) ? $a['identifiant'] : null,
            isset($a['email']) ? $a['email'] : null,
            isset($a['mot_de_passe']) ? $a['mot_de_passe'] : null));
        $niveau = Schema_initial::niveau_fichier($this->schema);
        if ($niveau !== $this->niveau_code) {
            $e[] = sprintf('le schéma initial %s est au niveau %s, le code attend le niveau %d : régénérez-le (php bin/gvv_schema_initial.php)',
                basename($this->schema), $niveau === null ? 'inconnu' : $niveau, $this->niveau_code);
        }
        return $e;
    }

    /**
     * Réinitialise la base du club.
     *
     * @return array accès à la base réinitialisée (déclaration), sans secret
     *         à afficher : hostname, database, username
     * @throws RuntimeException refus (rien n'est touché) ou échec (base
     *         vide ou incomplète, à relancer)
     */
    public function reinitialiser($club, $confirmation, array $a) {
        $erreurs = $this->erreurs($club, $confirmation, $a);
        if ($erreurs) {
            throw new RuntimeException(implode(' ; ', $erreurs));
        }
        $base = $this->registre->lire($club)['base'];
        $cnx = Base_club::connecter_club($base);
        try {
            Schema_initial::vider($cnx);
            $erreurs_sql = Schema_initial::charger($this->schema, $cnx);
            if ($erreurs_sql) {
                throw new RuntimeException('chargement du schéma initial : '
                    . implode(' ; ', array_slice($erreurs_sql, 0, 3)));
            }
            $this->verifier_niveau($cnx);
            Premier_administrateur::retirer_comptes($cnx);
            Premier_administrateur::creer($cnx, $a['identifiant'], $a['email'],
                $a['mot_de_passe'], $this->sel);
        } catch (Throwable $e) {
            throw new RuntimeException($e->getMessage()
                . " ; la base {$base['database']} est vide ou incomplète :"
                . ' relancez la réinitialisation', 0, $e);
        } finally {
            $cnx->close();
        }
        return array('hostname' => $base['hostname'],
            'database' => $base['database'], 'username' => $base['username']);
    }

    private function verifier_niveau(mysqli $cnx) {
        $res = $cnx->query('SELECT MAX(version) FROM migrations');
        $niveau = $res ? (int) $res->fetch_row()[0] : 0;
        if ($niveau !== $this->niveau_code) {
            throw new RuntimeException("la base chargée est au niveau $niveau,"
                . " le code attend le niveau {$this->niveau_code}");
        }
    }
}
