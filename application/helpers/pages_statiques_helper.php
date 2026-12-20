<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Pages statiques dans la barre de menu.
 *
 * Appelé à la fin de chaque menu qui peut recevoir des pages
 * (doc/design_notes/pages_statiques_design.md §4.1).
 */
if (!function_exists('pages_menu_entrees')) {
    /**
     * Entrées de menu des pages placées sous ce menu et que l'utilisateur
     * peut lire, précédées d'un séparateur ; rien s'il n'y en a pas.
     *
     * @param string $menu clé du menu (Pages_statiques::MENUS)
     * @param string $classe_separateur classe du <li> du séparateur (menu
     *                                  sur deux colonnes)
     * @return string HTML des <li>
     */
    function pages_menu_entrees($menu, $classe_separateur = '') {
        $CI = &get_instance();
        if (!isset($CI->pages_statiques)) {
            $CI->load->library('pages_statiques');
        }
        $entrees = $CI->pages_statiques->entrees_menu($menu);
        if (!$entrees) {
            return '';
        }
        $e = function ($s) {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        };
        $classe = $classe_separateur !== ''
            ? ' class="' . $e($classe_separateur) . '"' : '';
        $html = '<li' . $classe . '><hr class="dropdown-divider"></li>' . "\n";
        foreach ($entrees as $p) {
            $html .= '<li><a class="dropdown-item page-statique-menu"'
                . ' href="' . $e($p['url']) . '"><i class="fas '
                . $e($p['icone']) . ' ' . $e($p['couleur']) . '"></i> '
                . $e($p['libelle']) . '</a></li>' . "\n";
        }
        return $html;
    }
}
