<?php
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Critères de filtrage des listes, gardés en session et propres à chaque page.
 *
 * Une page est désignée par le nom de son contrôleur. Un filtre est actif
 * quand au moins un de ses critères restreint la liste : cet état se déduit
 * des critères, il n'est jamais enregistré à part.
 */

if (! function_exists('filtre_criteres')) {
    /**
     * Critères enregistrés pour une page, ou ceux par défaut tant que
     * l'utilisateur n'a ni filtré ni réinitialisé cette page.
     *
     * @param string $page
     * @return array critère => valeur
     */
    function filtre_criteres($page) {
        // Par défaut, seuls les membres et les machines actifs sont listés
        $defauts = array(
            'membre' => array('filter_membre_actif' => 2),
            'avion' => array('filter_machine_actif' => 2),
            'planeur' => array('filter_machine_actif' => 2)
        );

        $criteres = get_instance()->session->userdata('filtre_' . $page);
        if (is_array($criteres)) {
            return $criteres;
        }
        return isset($defauts[$page]) ? $defauts[$page] : array();
    }
}

if (! function_exists('filtre_critere')) {
    /**
     * Valeur d'un critère, FALSE s'il n'est pas renseigné
     */
    function filtre_critere($page, $critere) {
        $criteres = filtre_criteres($page);
        return isset($criteres[$critere]) ? $criteres[$critere] : FALSE;
    }
}

if (! function_exists('filtre_enregistrer')) {
    /**
     * Remplace tous les critères d'une page
     */
    function filtre_enregistrer($page, $criteres) {
        get_instance()->session->set_userdata('filtre_' . $page, $criteres);
    }
}

if (! function_exists('filtre_effacer')) {
    /**
     * Efface les critères d'une page, y compris ceux par défaut
     */
    function filtre_effacer($page) {
        filtre_enregistrer($page, array());
    }
}

if (! function_exists('filtre_nombre')) {
    /**
     * Nombre de critères qui restreignent la liste de cette page
     *
     * @param string $page
     * @param array $sans_effet critères qui n'agissent pas sur la vue affichée
     */
    function filtre_nombre($page, $sans_effet = array()) {
        $nombre = 0;
        foreach (filtre_criteres($page) as $critere => $valeur) {
            if (in_array($critere, $sans_effet, TRUE)) {
                continue;
            }
            // Les comptes masqués ne sont jamais listés sans le demander
            if ($page == 'comptes' && $critere == 'filter_masked' && $valeur == 1) {
                continue;
            }
            if (! empty($valeur) && $valeur !== 'all' && $valeur !== 'display_all') {
                $nombre++;
            }
        }
        return $nombre;
    }
}

if (! function_exists('filtre_actif')) {
    /**
     * Un critère au moins restreint-il la liste de cette page ?
     */
    function filtre_actif($page, $sans_effet = array()) {
        return filtre_nombre($page, $sans_effet) > 0;
    }
}

if (! function_exists('filtre_demande')) {
    /**
     * L'utilisateur a-t-il demandé à filtrer (et non à ne pas filtrer) ?
     * Le bouton est reconnu à son nom : son libellé dépend de la langue.
     */
    function filtre_demande() {
        return get_instance()->input->post('filtrer') !== FALSE;
    }
}

if (! function_exists('filtre_valeur_admise')) {
    /**
     * Une valeur reçue convient-elle au critère ?
     *
     * @param mixed $valeur
     * @param mixed $attendu 'texte', 'date' (aaaa-mm-jj), liste des valeurs
     *        possibles, ou NULL si la page accepte tout
     */
    function filtre_valeur_admise($valeur, $attendu) {
        if ($attendu === NULL) {
            return TRUE;
        }
        if (! is_string($valeur)) {
            return FALSE;
        }
        if (is_array($attendu)) {
            return in_array($valeur, $attendu, TRUE);
        }
        if ($attendu == 'date') {
            return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $valeur, $m)
                && checkdate($m[2], $m[3], $m[1]);
        }
        return TRUE;
    }
}

if (! function_exists('filtre_saisir')) {
    /**
     * Enregistre les critères du formulaire envoyé, ou les efface si
     * l'utilisateur a demandé à réinitialiser le filtre. Une valeur que le
     * formulaire ne permet pas de saisir est écartée.
     *
     * @param string $page
     * @param array $attendus critère => voir filtre_valeur_admise()
     */
    function filtre_saisir($page, $attendus) {
        $criteres = array();
        if (filtre_demande()) {
            foreach ($attendus as $nom => $attendu) {
                $valeur = get_instance()->input->post($nom);
                if (filtre_valeur_admise($valeur, $attendu)) {
                    $criteres[$nom] = $valeur;
                }
            }
        }
        filtre_enregistrer($page, $criteres);
    }
}

if (! function_exists('filtre_garder_choix')) {
    /**
     * Ajoute aux choix d'un critère sa valeur active quand elle n'est plus
     * proposée (autre section, élément désactivé) : un critère qui agit doit
     * rester visible.
     *
     * @param array $choix valeur => libellé
     * @param string $page
     * @param string $critere
     * @param callable $libelle libellé d'une valeur
     * @return array
     */
    function filtre_garder_choix($choix, $page, $critere, $libelle) {
        $valeur = filtre_critere($page, $critere);
        if ($valeur && ! isset($choix[$valeur])) {
            $choix[$valeur] = $libelle($valeur) ?: $valeur;
        }
        return $choix;
    }
}

if (! function_exists('filtre_carte_debut')) {
    /**
     * Début de la carte de filtre d'une liste : titre avec le nombre de
     * critères actifs, puis le formulaire. La carte est dépliée quand un
     * critère est actif. La vue place ensuite ses champs dans des colonnes
     * Bootstrap (<div class="col-…">) et termine par filtre_carte_fin().
     *
     * @param string $page
     * @param string $action adresse qui enregistre les critères
     * @param array $caches champs cachés, nom => valeur
     * @param array $sans_effet voir filtre_nombre()
     */
    function filtre_carte_debut($page, $action, $caches = array(), $sans_effet = array()) {
        $lang = get_instance()->lang;
        $nombre = filtre_nombre($page, $sans_effet);

        $badge = '';
        if ($nombre) {
            $texte = $nombre == 1 ? $lang->line('gvv_filtre_un_actif')
                : sprintf($lang->line('gvv_filtre_actifs'), $nombre);
            $badge = '<span class="badge bg-warning text-dark ms-2">'
                . $texte . '</span>';
        }

        return '<div class="card mb-3" id="filtre">'
            . '<button type="button" id="filtre_titre"'
            . ' class="accordion-button py-2' . ($nombre ? '' : ' collapsed') . '"'
            . ' data-bs-toggle="collapse" data-bs-target="#filtre_criteres"'
            . ' aria-expanded="' . ($nombre ? 'true' : 'false') . '"'
            . ' aria-controls="filtre_criteres"'
            . ' title="' . html_escape($lang->line('gvv_str_filter_tooltip')) . '">'
            . '<i class="fas fa-filter me-2" aria-hidden="true"></i>'
            . $lang->line('gvv_filtre_titre') . $badge
            . '</button>'
            . '<div id="filtre_criteres" class="collapse' . ($nombre ? ' show' : '') . '"'
            . ' aria-labelledby="filtre_titre">'
            . '<div class="card-body">'
            . form_open($action, array('method' => 'post',
                'class' => 'row g-2 align-items-end'), $caches);
    }
}

if (! function_exists('filtre_carte_fin')) {
    /**
     * Boutons « Filtrer » et « Réinitialiser », puis fin de la carte
     */
    function filtre_carte_fin() {
        $lang = get_instance()->lang;
        return '<div class="col-12">'
            . '<button type="submit" name="filtrer" value="1"'
            . ' class="btn btn-sm btn-primary me-2">'
            . '<i class="fas fa-search" aria-hidden="true"></i> '
            . $lang->line('gvv_filtre_appliquer') . '</button>'
            . '<button type="submit" name="ne_pas_filtrer" value="1"'
            . ' class="btn btn-sm btn-secondary">'
            . '<i class="fas fa-times" aria-hidden="true"></i> '
            . $lang->line('gvv_filtre_reinitialiser') . '</button>'
            . '</div></form></div></div></div>';
    }
}
