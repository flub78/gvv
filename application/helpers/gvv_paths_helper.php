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
