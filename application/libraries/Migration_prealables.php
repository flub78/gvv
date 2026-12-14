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
 * Données à corriger avant de migrer la base, que les migrations ne savent
 * pas trancher seules (choix de l'administrateur). Utilisée par la page de
 * migration et par la migration en ligne de commande.
 *
 * Aujourd'hui : les adresses email partagées par plusieurs fiches de
 * membre, que la migration 107 (email unique) refuse.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Migration_prealables {

    /** Migration qui rend l'email des membres unique */
    const NIVEAU_EMAIL_UNIQUE = 107;

    private $CI;

    public function __construct() {
        $this->CI = &get_instance();
    }

    /**
     * Adresses email partagées par plusieurs fiches, quand la migration de
     * $niveau_base à $niveau_vise passe par la migration 107.
     *
     * @param int $niveau_base niveau actuel de la base
     * @param int $niveau_vise niveau demandé
     * @return array liste de groupes : email, fiches (mlogin, mnom, mprenom,
     *         actif), proposition (mlogin de la fiche qui garderait
     *         l'adresse : la première active, sinon la première)
     */
    public function doublons_email($niveau_base, $niveau_vise) {
        if (!($niveau_base < self::NIVEAU_EMAIL_UNIQUE
            && $niveau_vise >= self::NIVEAU_EMAIL_UNIQUE)) {
            return array();
        }
        $db = $this->CI->db;
        $fiches = $db->query(
            "SELECT m.mlogin, m.mnom, m.mprenom, m.memail, m.actif
             FROM membres m
             JOIN (SELECT memail FROM membres
                   WHERE memail IS NOT NULL AND memail <> ''
                   GROUP BY memail HAVING COUNT(*) > 1) d
               ON d.memail = m.memail
             ORDER BY m.memail, m.actif DESC, m.mlogin")->result_array();

        $groupes = array();
        foreach ($fiches as $fiche) {
            // Regroupement insensible à la casse, comme l'index unique
            $cle = mb_strtolower($fiche['memail']);
            if (!isset($groupes[$cle])) {
                $groupes[$cle] = array(
                    'email' => $fiche['memail'],
                    'fiches' => array(),
                    'proposition' => $fiche['mlogin'],
                );
            }
            $groupes[$cle]['fiches'][] = $fiche;
        }
        return array_values($groupes);
    }

    /**
     * Laisse l'adresse sur une seule fiche et l'efface des autres.
     *
     * @param string $email adresse partagée
     * @param string $mlogin fiche qui garde l'adresse
     * @return int nombre de fiches dont l'adresse a été effacée
     * @throws Exception si la fiche n'a pas cette adresse
     */
    public function garder_email($email, $mlogin) {
        $db = $this->CI->db;
        $porteuse = $db->query(
            'SELECT COUNT(*) AS n FROM membres WHERE mlogin = ? AND memail = ?',
            array($mlogin, $email))->row()->n;
        if ((int) $porteuse !== 1) {
            throw new Exception("La fiche $mlogin n'a pas l'adresse $email.");
        }
        $db->query(
            'UPDATE membres SET memail = NULL WHERE memail = ? AND mlogin <> ?',
            array($email, $mlogin));
        $effacees = $db->affected_rows();
        gvv_info("Migration : adresse $email gardée sur la fiche $mlogin,"
            . " effacée de $effacees autre(s) fiche(s)");
        return $effacees;
    }
}
