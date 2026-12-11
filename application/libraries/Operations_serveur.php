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
 * Registre des opérations serveur (conception multi-clubs §14).
 *
 * Parallèle aux migrations : les opérations sont décrites dans
 * application/operations/, numérotées comme les migrations, et leur état est
 * constaté sur le serveur à chaque consultation, jamais enregistré.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once __DIR__ . '/Operation_serveur.php';
require_once __DIR__ . '/Gvv_storage.php';

class Operations_serveur {

    /** Racine proposée pour les données quand paths.php n'existe pas */
    const RACINE_PROPOSEE = '/var/lib/gvv';

    /** @var string répertoire des descriptions d'opérations */
    private $repertoire;

    /** @var array|null contexte imposé (tests) */
    private $contexte;

    /**
     * @param array $params repertoire : répertoire des opérations (tests) ;
     *                      contexte : contexte imposé (tests)
     */
    public function __construct($params = array()) {
        $this->repertoire = !empty($params['repertoire'])
            ? rtrim($params['repertoire'], '/')
            : dirname(__DIR__) . '/operations';
        $this->contexte = isset($params['contexte']) ? $params['contexte'] : null;
    }

    /**
     * Toutes les opérations, par numéro croissant.
     *
     * @return Operation_serveur[]
     */
    public function toutes() {
        $operations = array();
        foreach (glob($this->repertoire . '/[0-9][0-9][0-9]_*.php') ?: array() as $fichier) {
            if (!preg_match('/^(\d{3})_([a-z0-9_]+)\.php$/', basename($fichier), $m)) {
                continue;
            }
            $classe = 'Operation_' . $m[2];
            require_once $fichier;
            if (!class_exists($classe, false) || !is_subclass_of($classe, 'Operation_serveur')) {
                throw new RuntimeException("Opération serveur $fichier : classe $classe attendue");
            }
            $operations[(int) $m[1]] = new $classe((int) $m[1], $m[2]);
        }
        ksort($operations);
        return array_values($operations);
    }

    /**
     * Opérations proposées au niveau de migration de la base et pas encore faites.
     *
     * @param int $niveau_base niveau de migration de la base
     * @return Operation_serveur[]
     */
    public function a_faire($niveau_base) {
        $contexte = $this->contexte();
        $a_faire = array();
        foreach ($this->toutes() as $operation) {
            if ((int) $niveau_base >= $operation->niveau_migration() && !$operation->faite($contexte)) {
                $a_faire[] = $operation;
            }
        }
        return $a_faire;
    }

    /**
     * Opérations à signaler dans les pages de GVV : celles à faire, sauf pour
     * un club hébergé sur une installation commune, dont le serveur est
     * l'affaire de l'opérateur de la plateforme (console, lot 4).
     *
     * @param int $niveau_base niveau de migration de la base
     * @return Operation_serveur[]
     */
    public function a_signaler($niveau_base) {
        return self::club_heberge() ? array() : $this->a_faire($niveau_base);
    }

    private static function club_heberge() {
        require_once __DIR__ . '/Contexte_club.php';
        return Contexte_club::actuel()->est_heberge();
    }

    /**
     * Opérations à faire sur ce serveur, pour l'affichage : une erreur du
     * registre est journalisée et n'empêche pas la page de s'afficher.
     *
     * @return Operation_serveur[]
     */
    public function a_faire_sur_ce_serveur() {
        // Testé avant a_signaler() pour ne pas interroger la base d'un club
        // hébergé, à qui rien n'est signalé
        if (self::club_heberge()) {
            return array();
        }
        try {
            return $this->a_signaler($this->niveau_base());
        } catch (Throwable $e) {
            if (function_exists('gvv_error')) {
                gvv_error('Opérations serveur : ' . $e->getMessage());
            }
            return array();
        }
    }

    /**
     * Niveau de migration de la base (0 si la table des migrations manque).
     *
     * @return int
     */
    public function niveau_base() {
        $CI =& get_instance();
        $CI->load->database();
        if (!$CI->db->table_exists('migrations')) {
            return 0;
        }
        $ligne = $CI->db->select('version')->get('migrations')->row();
        return $ligne ? (int) $ligne->version : 0;
    }

    /**
     * Vrai si une des opérations est de sécurité.
     *
     * @param Operation_serveur[] $operations
     * @return bool
     */
    public static function contient_securite(array $operations) {
        foreach ($operations as $operation) {
            if ($operation->securite()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Description du serveur passée aux opérations (voir Operation_serveur).
     *
     * @return array
     */
    public function contexte() {
        if ($this->contexte !== null) {
            return $this->contexte;
        }
        $racine_code = Gvv_storage::racine_code();
        $racine_web = !empty($_SERVER['DOCUMENT_ROOT']) && php_sapi_name() !== 'cli'
            ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        return array(
            'racine_code' => realpath($racine_code) ?: $racine_code,
            'racine_web'  => $racine_web ?: null,
            'pointeur'    => Gvv_storage::pointeur(),
            'club'        => self::club_propose(),
        );
    }

    /**
     * Identifiant de club proposé : sigle du club ramené au format attendu.
     *
     * @return string
     */
    private static function club_propose() {
        $sigle = '';
        if (function_exists('get_instance')) {
            $CI =& get_instance();
            if ($CI && isset($CI->config)) {
                $sigle = (string) $CI->config->item('sigle_club');
            }
        }
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $sigle);
            if ($ascii !== false) {
                $sigle = $ascii;
            }
        }
        $club = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($sigle)), '-');
        $club = substr($club, 0, 32);
        return preg_match(Gvv_storage::CLUB_PATTERN, $club) ? $club : 'club';
    }
}
