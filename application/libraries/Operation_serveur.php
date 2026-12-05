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
 * Opération serveur (conception multi-clubs §14, PRD EF39 à EF43).
 *
 * Action sur le serveur qu'une version de GVV propose sans l'imposer. GVV ne
 * l'exécute jamais : il indique la commande à lancer, et constate sur le
 * serveur si elle a été faite. L'état n'est jamais enregistré en base, pour
 * qu'une restauration ou un transfert de base ne le fausse pas (EF42).
 *
 * Une opération est décrite par un fichier application/operations/NNN_nom.php
 * qui définit une sous-classe de celle-ci. Ses textes (titre, explication)
 * sont dans operations_lang.php, sous les clés operations_<nom>_titre et
 * operations_<nom>_explication.
 *
 * Le contexte passé aux méthodes décrit le serveur (Operations_serveur::contexte()) :
 *  - racine_code : chemin réel de la racine du code ;
 *  - racine_web  : chemin réel de la racine servie par le serveur web, null
 *                  en ligne de commande ;
 *  - pointeur    : contenu de paths.php (data_root, club), null sans paths.php ;
 *  - club        : identifiant de club proposé quand paths.php n'existe pas.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

abstract class Operation_serveur {

    const SECURITE = 'securite';
    const MAINTENANCE = 'maintenance';

    const INSTANCE = 'instance';
    const PLATEFORME = 'plateforme';

    /** @var int numéro, tiré du nom du fichier */
    private $numero;

    /** @var string nom, tiré du nom du fichier */
    private $nom;

    public function __construct($numero, $nom) {
        $this->numero = (int) $numero;
        $this->nom = (string) $nom;
    }

    public function numero() {
        return $this->numero;
    }

    public function nom() {
        return $this->nom;
    }

    /** Nature : SECURITE ou MAINTENANCE */
    abstract public function nature();

    /** Portée : INSTANCE ou PLATEFORME */
    abstract public function portee();

    /** Niveau de migration de la base à partir duquel l'opération est proposée */
    abstract public function niveau_migration();

    /**
     * Commande exacte, complétée avec les valeurs de l'instance.
     *
     * @param array $contexte
     * @return string
     */
    abstract public function commande(array $contexte);

    /**
     * Commande qui annule l'opération (EF43).
     *
     * @param array $contexte
     * @return string
     */
    abstract public function annulation(array $contexte);

    /**
     * Constate sur le serveur si l'opération est faite, quelle que soit la
     * façon dont elle l'a été (commande, à la main).
     *
     * @param array $contexte
     * @return bool
     */
    abstract public function faite(array $contexte);

    /** Documentation, chemin relatif à la racine du code */
    public function documentation() {
        return null;
    }

    public function securite() {
        return $this->nature() === self::SECURITE;
    }

    /**
     * Vrai si $chemin est $racine ou se trouve dessous (chemins réels).
     *
     * @param string      $chemin
     * @param string|null $racine
     * @return bool
     */
    protected static function sous($chemin, $racine) {
        if ($racine === null || $racine === '') {
            return false;
        }
        $racine = rtrim($racine, '/');
        return $chemin === $racine || strpos($chemin, $racine . '/') === 0;
    }
}
