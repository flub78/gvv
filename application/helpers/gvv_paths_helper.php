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
 * Chemins des fichiers de travail du club.
 *
 * Le code applicatif n'écrit aucun chemin en dur : il passe par ces helpers,
 * qui délèguent à Gvv_storage. Chaque helper renvoie un chemin absolu ; un
 * relatif terminé par / désigne un répertoire, créé s'il manque.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Gvv_storage.php';

if (!function_exists('gvv_upload_path')) {
    /** Fichiers déposés (ex-uploads/) */
    function gvv_upload_path($relatif = '') {
        return Gvv_storage::chemin('uploads', $relatif);
    }
}

if (!function_exists('gvv_backup_path')) {
    /** Sauvegardes (ex-backups/) */
    function gvv_backup_path($relatif = '') {
        return Gvv_storage::chemin('backups', $relatif);
    }
}

if (!function_exists('gvv_storage_path')) {
    /** Fichiers de travail des modules (ex-application/storage/) */
    function gvv_storage_path($relatif = '') {
        return Gvv_storage::chemin('storage', $relatif);
    }
}

if (!function_exists('gvv_public_path')) {
    /** Images publiques propres au club (ex-assets/images/) */
    function gvv_public_path($relatif = '') {
        return Gvv_storage::chemin('public', $relatif);
    }
}

if (!function_exists('gvv_tmp_path')) {
    /** Fichiers temporaires du club (ex-tmp/, /tmp) */
    function gvv_tmp_path($relatif = '') {
        return Gvv_storage::chemin('tmp', $relatif);
    }
}

if (!function_exists('gvv_log_path')) {
    /** Journaux (ex-application/logs/) */
    function gvv_log_path($relatif = '') {
        return Gvv_storage::chemin('logs', $relatif);
    }
}

if (!function_exists('gvv_file_ref')) {
    /**
     * Référence à enregistrer en base pour un fichier : chemin relatif à la
     * racine de son type. Accepte un chemin absolu ou une forme historique.
     *
     * @param string $type uploads, storage...
     * @param string $chemin
     * @return string
     */
    function gvv_file_ref($type, $chemin) {
        return Gvv_storage::canonique($type, $chemin);
    }
}

if (!function_exists('gvv_file_path')) {
    /**
     * Chemin absolu du fichier désigné par une référence lue en base
     * (forme canonique ou historique).
     *
     * @param string $type
     * @param string|null $reference
     * @return string|null null si la référence est vide, invalide, ou si le
     *         fichier n'existe pas
     */
    function gvv_file_path($type, $reference) {
        if ($reference === null || $reference === '' || $reference === '0') {
            return null;
        }
        try {
            return Gvv_storage::resoudre($type, $reference);
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }
}

if (!function_exists('gvv_public_url')) {
    /**
     * URL d'une image publique du club (type « public »), servie sans
     * authentification par le contrôleur public_files.
     *
     * @param string $relatif chemin relatif à la racine du type
     * @return string
     */
    function gvv_public_url($relatif) {
        $segments = array_map('rawurlencode', explode('/', ltrim((string) $relatif, '/')));
        return site_url('public_files/' . implode('/', $segments));
    }
}
