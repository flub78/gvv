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
 * Schéma initial d'une base neuve (install/gvv_init.sql), commun à
 * l'assistant d'installation et à l'ajout d'un club hébergé (conception
 * multi-clubs §8). Le fichier est tenu au niveau des migrations du code par
 * un test et par bin/gvv_schema_initial.php.
 *
 * Chargeable sans CodeIgniter : connexions mysqli.
 */
class Schema_initial {

    /**
     * Niveau de migration écrit dans un schéma (table migrations).
     *
     * @return int|null null si le fichier n'en donne pas
     */
    public static function niveau_fichier($fichier) {
        $contenu = @file_get_contents($fichier);
        if ($contenu === false) {
            return null;
        }
        if (!preg_match('/^INSERT INTO `migrations` VALUES \((\d+)\);/m', $contenu, $m)) {
            return null;
        }
        return (int) $m[1];
    }

    /**
     * Charge un fichier SQL, instruction par instruction (une instruction se
     * termine par ; en fin de ligne).
     *
     * @return string[] erreurs SQL rencontrées
     */
    public static function charger($fichier, mysqli $cnx) {
        $erreurs = array();
        $lignes = @file($fichier);
        if ($lignes === false) {
            return array("lecture impossible : $fichier");
        }
        $requete = '';
        foreach ($lignes as $ligne) {
            $t = trim($ligne);
            if ($t === '' || strncmp($t, '--', 2) === 0) {
                continue;
            }
            $requete .= $ligne;
            if (substr(rtrim($requete), -1) === ';') {
                if (!$cnx->query($requete)) {
                    $erreurs[] = $cnx->error;
                }
                $requete = '';
            }
        }
        return $erreurs;
    }

    /**
     * Retire toutes les tables et vues d'une base.
     *
     * @throws RuntimeException suppression impossible
     */
    public static function vider(mysqli $cnx) {
        $cnx->query('SET FOREIGN_KEY_CHECKS=0');
        try {
            $res = $cnx->query('SHOW FULL TABLES');
            while ($res && ($ligne = $res->fetch_row())) {
                $sorte = (isset($ligne[1]) && $ligne[1] === 'VIEW') ? 'VIEW' : 'TABLE';
                if (!$cnx->query("DROP $sorte IF EXISTS `" . str_replace('`', '``', $ligne[0]) . '`')) {
                    throw new RuntimeException('impossible de vider la base : ' . $cnx->error);
                }
            }
        } finally {
            $cnx->query('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
