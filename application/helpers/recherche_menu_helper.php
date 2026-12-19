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
 * Recherche dans le menu : extraction des cibles des tableaux de bord.
 *
 * Les cartes d'un tableau de bord sont filtrées par les conditions de sa
 * vue. Plutôt que de dupliquer ces conditions, la recherche génère la vue
 * et en lit les liens : elle propose exactement ce que l'utilisateur
 * verrait en ouvrant le tableau de bord.
 *
 * @package helpers
 */

if (!function_exists('recherche_menu_xpath')) {
    /**
     * Charge un document HTML et retourne son DOMXPath.
     */
    function recherche_menu_xpath($html) {
        $doc = new DOMDocument();
        $avant = libxml_use_internal_errors(TRUE);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($avant);
        return new DOMXPath($doc);
    }
}

if (!function_exists('recherche_menu_texte')) {
    /**
     * Texte d'un nœud, espaces normalisés.
     */
    function recherche_menu_texte($noeud) {
        return trim(preg_replace('/\s+/u', ' ', $noeud->textContent));
    }
}

if (!function_exists('recherche_menu_classe')) {
    /**
     * Expression XPath : l'élément porte la classe CSS donnée.
     */
    function recherche_menu_classe($classe) {
        return "contains(concat(' ', normalize-space(@class), ' '), ' "
            . $classe . " ')";
    }
}

if (!function_exists('recherche_menu_lien_valide')) {
    /**
     * Un lien est une cible de recherche s'il mène à une page sans
     * confirmation préalable : la recherche ne doit pas contourner un
     * « êtes-vous sûr ? ».
     */
    function recherche_menu_lien_valide($lien) {
        $href = trim($lien->getAttribute('href'));
        if ($href === '' || $href[0] === '#'
            || stripos($href, 'javascript:') === 0) {
            return FALSE;
        }
        return !$lien->hasAttribute('onclick');
    }
}

if (!function_exists('recherche_menu_tuiles')) {
    /**
     * Tuiles du tableau de bord principal : une par tableau de bord
     * accessible.
     *
     * @param string $html page du tableau de bord principal
     * @return array liste de array('titre', 'url', 'nouvel_onglet')
     */
    function recherche_menu_tuiles($html) {
        $xpath = recherche_menu_xpath($html);
        $res = array();
        $requete = '//a[' . recherche_menu_classe('section-tile') . ']';
        foreach ($xpath->query($requete) as $lien) {
            if (!recherche_menu_lien_valide($lien)) {
                continue;
            }
            $titres = $xpath->query(
                './/*[' . recherche_menu_classe('tile-title') . ']', $lien);
            $titre = $titres->length
                ? recherche_menu_texte($titres->item(0))
                : recherche_menu_texte($lien);
            $res[] = array(
                'titre' => $titre,
                'url' => $lien->getAttribute('href'),
                'nouvel_onglet' => $lien->getAttribute('target') === '_blank',
            );
        }
        return $res;
    }
}

if (!function_exists('recherche_menu_cartes')) {
    /**
     * Cartes d'un sous-tableau de bord : titre de la carte et cible de
     * son premier lien.
     *
     * @param string $html page du sous-tableau de bord
     * @return array liste de array('titre', 'url', 'nouvel_onglet')
     */
    function recherche_menu_cartes($html) {
        $xpath = recherche_menu_xpath($html);
        $res = array();
        $requete = '//*[' . recherche_menu_classe('sub-card') . ']';
        foreach ($xpath->query($requete) as $carte) {
            $liens = $xpath->query('.//a[@href]', $carte);
            if (!$liens->length) {
                continue;
            }
            $lien = $liens->item(0);
            if (!recherche_menu_lien_valide($lien)) {
                continue;
            }
            $titres = $xpath->query(
                './/*[' . recherche_menu_classe('card-title') . ']', $carte);
            if (!$titres->length) {
                continue;
            }
            $titre = recherche_menu_texte($titres->item(0));
            if ($titre === '') {
                continue;
            }
            $res[] = array(
                'titre' => $titre,
                'url' => $lien->getAttribute('href'),
                'nouvel_onglet' => $lien->getAttribute('target') === '_blank',
            );
        }
        return $res;
    }
}
