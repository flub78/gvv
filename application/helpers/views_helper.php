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
 *    Mécanisme pour afficher des vues spécifiques par club
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

if (!function_exists('load_club_view')) {

    /**
     * Affiche une vue spéciale pour chaque club si elle existe
     *
     * @param unknown_type $view
     * @param unknown_type $data
     * @param unknown_type $nodisplay
     */
    function load_club_view($view, $data, $nodisplay) {
        $CI = &get_instance();
        $club = $CI->config->item('club');
        $filename = "./application/views/" . $view . "_" . $club . ".php";
        if (file_exists($filename)) {
            $view .= "_$club";
        }
        return $CI->load->view($view, $data, $nodisplay);
    }
}

if (!function_exists('load_bs_view')) {

    /**
     * Affiche une vue spéciale avec Bootstrap si elle existe
     *
     * @param unknown_type $view
     * @param string $data
     * @param unknown_type $nodisplay
     */
    function load_bs_view(string $view, $data, $nodisplay) {
        $CI = &get_instance();
        $legacy_gui = $CI->session->userdata('legacy_gui');
        // echo "legacy_gui = $legacy_gui"; exit;

        $path_array = explode('/', $view);
        $path_array[count($path_array) - 1] = 'bs_' . $path_array[count($path_array) - 1];
        $bs_view = implode('/', $path_array);

        $filename = "./application/views/" . $bs_view . ".php";
        if (file_exists($filename)  && !$legacy_gui) {
            $view = $bs_view;
        }

        return $CI->load->view($view, $data, $nodisplay);
    }
}

if (!function_exists('load_last_view')) {
    /**
     * Affiche la dernière vue et le pied de page.
     *
     * Le header est affiché par le constructeur. Il est possible après de charger
     * toutes les vues que l'on veut et l'on finit avec cette fonction.
     *
     * @param unknown_type $view
     * @param unknown_type $data
     * @param unknown_type $nodisplay
     */
    function load_last_view() {
        $args = func_get_args(); // récupère les arguments
        $view = array_shift($args); // retire et retourne le premier argument
        $data = array_shift($args); // retire et retourne le second argument
        $nodisplay = array_shift($args); // retire et retourne le premier

        $res = load_bs_view($view, $data, $nodisplay); // $CI->load->view($view, $data, $nodisplay);
        load_bs_view('footer', null, $nodisplay);
        return $res;
    }
}

/**
 * Ensemble de fonction booléenes utilisées pour configurer les vues
 * 
 * Syntaxe recommendée:
 * 
 * <?php if (has_role('ca')) : ?>
 * <?php if (is_logged_in()) : ?>
 *    ... HTML to include
 * <?php endif; ?>
 *  
 */

if (!function_exists('is_logged_in')) {
    function is_logged_in() {
        $CI = &get_instance();
        return $CI->dx_auth->is_logged_in();
    }
}

if (!function_exists('is_admin')) {
    function is_admin() {
        $CI = &get_instance();
        return $CI->dx_auth->is_admin();
    }
}

if (!function_exists('alarm_category_style')) {
    /**
     * Présentation d'une catégorie d'alarmes : icône Font Awesome et couleur
     * Bootstrap (bordure, badge, texte)
     *
     * @param string $category Alarm_definitions_model::CATEGORY_*
     * @return array ['icon' => string, 'color' => string]
     */
    function alarm_category_style($category) {
        $styles = array(
            'documents'  => array('icon' => 'fa-file-alt', 'color' => 'primary'),
            'adhesion'   => array('icon' => 'fa-id-card', 'color' => 'success'),
            'comptes'    => array('icon' => 'fa-euro-sign', 'color' => 'warning'),
            'experience' => array('icon' => 'fa-plane', 'color' => 'info'),
        );
        return isset($styles[$category]) ? $styles[$category] : array('icon' => 'fa-bell', 'color' => 'secondary');
    }
}

if (!function_exists('alarm_category_mark')) {
    /**
     * Attribut style d'une cellule marquée par la couleur de sa catégorie
     * (barre à gauche, sans toucher aux bordures du tableau)
     *
     * @param string $category
     * @return string
     */
    function alarm_category_mark($category) {
        $style = alarm_category_style($category);
        return 'style="box-shadow: inset 4px 0 0 var(--bs-' . $style['color'] . '); padding-left: .75rem;"';
    }
}

if (!function_exists('alarm_category_badge')) {
    /**
     * Badge d'une catégorie d'alarmes (icône et libellé traduit)
     *
     * @param string $category
     * @return string HTML
     */
    function alarm_category_badge($category) {
        $CI = &get_instance();
        $style = alarm_category_style($category);
        $text = in_array($style['color'], array('warning', 'info'), true) ? ' text-dark' : '';
        return '<span class="badge bg-' . $style['color'] . $text . ' alarm-category" data-category="' . htmlspecialchars($category) . '">'
            . '<i class="fas ' . $style['icon'] . ' me-1" aria-hidden="true"></i>'
            . htmlspecialchars($CI->lang->line('alarm_category_' . $category)) . '</span>';
    }
}

if (!function_exists('alarm_item_title')) {
    /**
     * Libellé complet d'une occurrence d'alarme : « libellé — détail »
     *
     * @param array $item AlarmItem
     * @return string
     */
    function alarm_item_title($item) {
        $detail = isset($item['detail']) ? trim((string) $item['detail']) : '';
        return $item['label'] . ($detail !== '' ? ' — ' . $detail : '');
    }
}

if (!function_exists('has_role')) {
    function has_role($role) {
        $CI = &get_instance();

        // L'administrateur du club (club-admin dans une section) a tous les rôles.
        if ($CI->dx_auth->is_logged_in() && $CI->dx_auth->is_admin()) {
            return true;
        }

        if (method_exists($CI, 'user_has_role')) {
            // Keep club-admin as a global super-role for menu visibility checks.
            if ($role !== 'club-admin' && $CI->user_has_role('club-admin')) {
                return true;
            }
            return $CI->user_has_role($role);
        }

        // unreachable (user_has_role is always available via Gvv_Controller)
        return false;
    }
}

if (!function_exists('accept_pieces_jointes')) {
    /**
     * Attribut accept d'un champ de pièce jointe : les formats que le serveur
     * accepte (config/attachments.php).
     */
    function accept_pieces_jointes() {
        $CI = &get_instance();
        $CI->config->load('attachments', TRUE);
        return '.' . str_replace('|', ',.',
            $CI->config->item('allowed_file_types', 'attachments'));
    }
}

if (!function_exists('texte_html')) {
    /**
     * Texte à afficher dans une page, contenu ou attribut entre guillemets.
     *
     * Les entités déjà présentes (&nbsp;, texte filtré à la saisie) ne sont
     * pas échappées une seconde fois.
     *
     * @param mixed $texte
     * @return string
     */
    function texte_html($texte) {
        return htmlspecialchars((string) $texte, ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8', FALSE);
    }
}

if (!function_exists('lignes_texte')) {
    /**
     * Lignes d'un tableau dont les cellules sont échappées pour une page.
     *
     * @param array $lignes
     * @param array $colonnes_html rangs des colonnes contenant du HTML
     *        construit par l'application, laissées telles quelles
     * @return array
     */
    function lignes_texte($lignes, $colonnes_html = array()) {
        foreach ($lignes as $n => $ligne) {
            $rang = 0;
            foreach ($ligne as $cle => $cellule) {
                if (!in_array($rang++, $colonnes_html, TRUE)) {
                    $lignes[$n][$cle] = texte_html($cellule);
                }
            }
        }
        return $lignes;
    }
}

if (!function_exists('js_str')) {
    /**
     * Littéral de chaîne JavaScript, délimiteurs compris, pour insérer un texte
     * (souvent traduit) dans du code JavaScript : confirm(<?= js_str($msg) ?>).
     * Les caractères ' " < > & sont codés en \u00XX : le résultat est sûr aussi
     * bien dans un attribut HTML (onclick, onsubmit) que dans un bloc <script>,
     * quelle que soit la traduction.
     */
    function js_str($text) {
        $json = json_encode((string) $text,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        // Délimiteurs ' au lieu de " : l'attribut HTML qui contient l'appel est
        // entre guillemets doubles. Le texte ne contient plus ni ' ni " (codés).
        return "'" . substr($json, 1, -1) . "'";
    }
}

if (!function_exists('rgb_to_hex')) {
    /**
     * Couleur [r, g, b] (mise en page des cartes de membre et des bons de
     * vol de découverte) en notation CSS #rrggbb, pour un champ de couleur.
     * Une valeur mal formée donne du noir.
     */
    function rgb_to_hex($color) {
        if (!is_array($color) || count($color) < 3) {
            return '#000000';
        }
        $c = array_values($color);
        return sprintf('#%02x%02x%02x', (int) $c[0] & 255, (int) $c[1] & 255,
            (int) $c[2] & 255);
    }
}

if (!function_exists('peut_corriger_donnees_club')) {
    /**
     * TRUE si l'utilisateur connecté peut corriger les données du club :
     * fusion et renommage de membres, réouverture d'exercice, dates de gel,
     * suppression d'un briefing passager. Réservé à l'administrateur du club,
     * en instance comme en hébergement commun (EF16).
     */
    function peut_corriger_donnees_club() {
        return has_global_role('club-admin');
    }
}

if (!function_exists('outils_installation_accessibles')) {
    /**
     * TRUE si l'utilisateur connecté peut utiliser les outils qui agissent
     * hors de la base du club (génération de la base de test dans le code,
     * anonymisation, opérations one-shot, couverture des tests…) :
     * administrateur du club d'une instance indépendante. Ces outils sont
     * absents d'un club hébergé, dont le code et le serveur sont communs à
     * tous les clubs (EF16).
     */
    function outils_installation_accessibles() {
        require_once APPPATH . 'libraries/Contexte_club.php';
        return !Contexte_club::actuel()->est_heberge() && has_global_role('club-admin');
    }
}

if (!function_exists('parametres_accessible')) {
    /**
     * TRUE si l'utilisateur connecté peut voir au moins un onglet de la page Configuration.
     */
    function parametres_accessible() {
        $CI = &get_instance();
        if (!$CI->dx_auth->is_logged_in()) {
            return false;
        }
        $CI->load->library('Parametres_store');
        return count($CI->parametres_store->visible_tabs()) > 0;
    }
}

if (!function_exists('has_global_role')) {
    /**
     * Check if the current user has a role in ANY section (global check).
     * Used for menu/dashboard visibility: a tresorier in section 3 should
     * still see the accounting menu regardless of the currently selected section.
     */
    function has_global_role($role) {
        $CI = &get_instance();

        if (!$CI->dx_auth->is_logged_in()) {
            return false;
        }
        $CI->load->library('Gvv_Authorization');
        $user_id = $CI->dx_auth->get_user_id();
        if ($role !== 'club-admin' && $CI->gvv_authorization->has_role($user_id, 'club-admin', NULL)) {
            return true;
        }
        return $CI->gvv_authorization->has_role($user_id, $role, NULL);
    }
}

if (!function_exists('has_vd_role')) {
    /**
     * Returns true if the current user has any role granting access to the
     * discovery flight (VD) module: 'ca', 'gestion_vd', or 'pilote_vd'.
     *
     * Centralises the role implication so that menu, dashboard and any future
     * view all use a single point of truth instead of duplicating the check.
     */
    function has_vd_role() {
        return has_role('ca') || has_role('gestion_vd') || has_role('pilote_vd');
    }
}

if (!function_exists('has_briefing_admin_role')) {
    /**
     * Returns true if the current user can manage passenger briefings.
     * Allowed roles: instructeur, pilote_vd, club-admin.
     */
    function has_briefing_admin_role() {
        return has_role('instructeur') || has_role('pilote_vd') || has_role('club-admin');
    }
}
