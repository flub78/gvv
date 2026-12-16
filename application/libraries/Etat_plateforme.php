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
 * État des données et de la plateforme multi-clubs : mode des données,
 * racine, déclaration de la plateforme, décompte des clubs, état de l'index
 * des adresses. N'écrit rien, ne se connecte à aucune base, ne renvoie aucun
 * secret. Lu par « gvvctl info » (bin/gvv_info_plateforme.php) et par la
 * page d'informations de la console, qui chacun le présentent.
 *
 * Chargeable avant CodeIgniter.
 */
require_once __DIR__ . '/Registre_clubs.php';
require_once __DIR__ . '/Config_commune.php';

class Etat_plateforme {

    /**
     * @param array|null $paths pointeur application/config/paths.php lu
     *        (Gvv_storage::lire_paths()), null en mode historique
     * @return array
     *   mode : historique | instance | commun ; club_instance en instance ;
     *   racine, racine_existe, racine_droits (groupe et mode) ;
     *   plateforme : null hors hébergement commun, sinon fichier, etat
     *     (absent | invalide | ok), erreur, adresse_console, mot_de_passe_defini ;
     *   clubs : actifs, desactives, invalides (identifiants), total ;
     *   index : etat (a_jour | en_retard | erreurs | illisible), adresses, erreur ;
     *   journal : chemin du journal de la console ;
     *   config_commune : en hébergement commun, réglages propres à un club
     *     restés dans les fichiers communs (Config_commune), null sans
     *     répertoire de configuration à contrôler
     * @param string|null $config répertoire de configuration commun
     */
    public static function lire($paths, $config = null) {
        if ($paths === null) {
            return array('mode' => 'historique');
        }
        $racine = rtrim($paths['data_root'], '/');
        $etat = array(
            'mode' => isset($paths['club']) ? 'instance' : 'commun',
            'club_instance' => isset($paths['club']) ? $paths['club'] : null,
            'racine' => $racine,
            'racine_existe' => is_dir($racine),
            'racine_droits' => is_dir($racine) ? self::droits($racine) : null,
            'plateforme' => null,
        );
        if ($etat['mode'] === 'instance') {
            return $etat;
        }
        $etat['plateforme'] = self::plateforme($racine);
        $etat['clubs'] = self::clubs($racine);
        $etat['index'] = self::index($racine);
        $etat['journal'] = $racine . '/plateforme/logs/console.log';
        $etat['config_commune'] = $config === null ? null : Config_commune::reglages_de_club($config);
        return $etat;
    }

    /**
     * Vrai si l'état demande une intervention de l'opérateur.
     */
    public static function probleme(array $etat) {
        if ($etat['mode'] === 'historique') {
            return false;
        }
        if (!$etat['racine_existe']) {
            return true;
        }
        if ($etat['mode'] === 'instance') {
            return false;
        }
        return $etat['plateforme']['etat'] !== 'ok' || !$etat['plateforme']['mot_de_passe_defini']
            || $etat['clubs']['invalides'] || $etat['clubs']['total'] === 0
            || $etat['index']['etat'] !== 'a_jour' || !empty($etat['config_commune']);
    }

    private static function droits($chemin) {
        $groupe = function_exists('posix_getgrgid') ? posix_getgrgid(filegroup($chemin)) : false;
        return sprintf('groupe %s, %o', $groupe ? $groupe['name'] : filegroup($chemin), fileperms($chemin) & 07777);
    }

    private static function plateforme($racine) {
        $p = array('fichier' => Plateforme_clubs::fichier_plateforme($racine), 'etat' => 'ok', 'erreur' => null,
            'adresse_console' => null, 'mot_de_passe_defini' => false);
        try {
            $lu = Plateforme_clubs::lire_plateforme($racine);
            if ($lu === null) {
                $p['etat'] = 'absent';
            } else {
                $p['adresse_console'] = $lu['adresse_console'];
                $p['mot_de_passe_defini'] = $lu['mot_de_passe'] !== '';
            }
        } catch (RuntimeException $e) {
            $p['etat'] = 'invalide';
            $p['erreur'] = $e->getMessage();
        }
        return $p;
    }

    private static function clubs($racine) {
        $clubs = is_dir("$racine/clubs") ? (new Registre_clubs($racine))->clubs() : array();
        $c = array('actifs' => 0, 'desactives' => 0, 'invalides' => array(), 'total' => count($clubs));
        foreach ($clubs as $club) {
            if ($club['erreur'] !== null) {
                $c['invalides'][] = $club['club'];
            } elseif ($club['statut'] === 'actif') {
                $c['actifs']++;
            } else {
                $c['desactives']++;
            }
        }
        return $c;
    }

    private static function index($racine) {
        $i = array('etat' => 'a_jour', 'adresses' => 0, 'erreur' => null);
        $attendu = Plateforme_clubs::construire_index($racine);
        try {
            $index = Plateforme_clubs::lire_index($racine);
            $i['adresses'] = count($index);
            if ($attendu['erreurs']) {
                $i['etat'] = 'erreurs';
            } elseif ($index != $attendu['index']) {
                $i['etat'] = 'en_retard';
            }
        } catch (RuntimeException $e) {
            $i['etat'] = 'illisible';
            $i['erreur'] = $e->getMessage();
        }
        return $i;
    }
}
