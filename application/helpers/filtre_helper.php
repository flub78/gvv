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
            'planeur' => array('filter_machine_actif' => 2),
            'licences' => array('membres' => 'active')
        );
        // et les documents et les alarmes de la section active
        $sections = array('archived_documents' => 'section_id',
            'mes_alarmes' => 'section');
        if (isset($sections[$page])) {
            $CI = &get_instance();
            $CI->load->model('sections_model');
            $section = $CI->sections_model->section();
            if (! empty($section)) {
                $defauts[$page] = array($sections[$page] => $section['id']);
            }
        }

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
     * @param mixed $attendu 'texte', 'date' (aaaa-mm-jj), 'nombre', liste
     *        des valeurs possibles, ou NULL si la page accepte tout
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
        if ($attendu == 'nombre') {
            return is_numeric($valeur);
        }
        return TRUE;
    }
}

if (! function_exists('filtre_proposes')) {
    /**
     * Valeurs possibles d'un critère choisi dans une liste, pour
     * filtre_valeur_admise()
     *
     * @param array $choix valeur => libellé
     */
    function filtre_proposes($choix) {
        return array_map('strval', array_keys($choix));
    }
}

if (! function_exists('filtre_sans_zero')) {
    /**
     * Choix dont le premier, « Tous », est numéroté 0 : lui donne la valeur
     * vide des listes de la carte de filtre
     *
     * @param array $choix valeur => libellé
     */
    function filtre_sans_zero($choix) {
        return array('' => $choix[0]) + array_diff_key($choix, array(0));
    }
}

if (! function_exists('filtre_decaler')) {
    /**
     * Choix numérotés à partir de 0, décalés de un : 0 ne se distinguerait
     * pas d'un critère non renseigné
     *
     * @param array $choix numéro => libellé
     * @return array numéro + 1 => libellé
     */
    function filtre_decaler($choix) {
        $res = array();
        foreach ($choix as $numero => $libelle) {
            $res[$numero + 1] = $libelle;
        }
        return $res;
    }
}

if (! function_exists('filtre_trier')) {
    /**
     * Critères à enregistrer parmi les valeurs reçues. Sont écartées celles
     * que le formulaire ne permet pas de saisir, et celles qui s'appliquent
     * de toute façon sans choix de l'utilisateur.
     *
     * @param callable $lire donne la valeur reçue pour un critère
     * @param array $attendus critère => voir filtre_valeur_admise()
     * @param array $implicites critère => valeur appliquée sans choix
     * @return array critère => valeur
     */
    function filtre_trier($lire, $attendus, $implicites) {
        $criteres = array();
        foreach ($attendus as $nom => $attendu) {
            $valeur = $lire($nom);
            if (filtre_valeur_admise($valeur, $attendu)
                    && (! isset($implicites[$nom]) || $valeur !== $implicites[$nom])) {
                $criteres[$nom] = $valeur;
            }
        }
        return $criteres;
    }
}

if (! function_exists('filtre_saisir')) {
    /**
     * Enregistre les critères du formulaire envoyé, ou les efface si
     * l'utilisateur a demandé à réinitialiser le filtre
     *
     * @param string $page
     * @param array $attendus voir filtre_trier()
     * @param array $implicites voir filtre_trier()
     */
    function filtre_saisir($page, $attendus, $implicites = array()) {
        $lire = array(get_instance()->input, 'post');
        filtre_enregistrer($page, filtre_demande()
            ? filtre_trier($lire, $attendus, $implicites) : array());
    }
}

if (! function_exists('filtre_ordonner_periode')) {
    /**
     * Retire des critères enregistrés une période dont la fin précède le
     * début, et prépare le message qui l'explique (voir render_flash())
     *
     * @param string $page
     * @param string $debut critère de la date de début
     * @param string $fin critère de la date de fin
     */
    function filtre_ordonner_periode($page, $debut, $fin) {
        $criteres = filtre_criteres($page);
        if (! empty($criteres[$debut]) && ! empty($criteres[$fin])
                && $criteres[$debut] > $criteres[$fin]) {
            unset($criteres[$debut], $criteres[$fin]);
            filtre_enregistrer($page, $criteres);
            $CI = &get_instance();
            $CI->session->set_flashdata('error',
                $CI->lang->line('gvv_filtre_periode_inversee'));
        }
    }
}

if (! function_exists('filtre_lire')) {
    /**
     * Valeur de chaque critère : celle enregistrée, sinon celle appliquée
     * sans choix de l'utilisateur, sinon une chaîne vide
     */
    function filtre_lire($page, $attendus, $implicites = array()) {
        $valeurs = array();
        foreach (array_keys($attendus) as $nom) {
            $valeurs[$nom] = filtre_critere($page, $nom)
                ?: (isset($implicites[$nom]) ? $implicites[$nom] : '');
        }
        return $valeurs;
    }
}

if (! function_exists('filtre_recevoir')) {
    /**
     * Pour une liste qui reçoit elle-même son formulaire de filtre :
     * enregistre les critères envoyés, puis donne ceux à appliquer.
     *
     * Des critères présents dans l'adresse (lien, favori) remplacent ceux
     * enregistrés.
     *
     * @param string $page
     * @param array $attendus voir filtre_trier()
     * @param array $implicites voir filtre_trier()
     * @return array voir filtre_lire()
     */
    function filtre_recevoir($page, $attendus, $implicites = array()) {
        $input = get_instance()->input;
        if (filtre_demande() || $input->post('ne_pas_filtrer') !== FALSE) {
            filtre_saisir($page, $attendus, $implicites);
            redirect(uri_string());
        }
        if (array_intersect_key($_GET, $attendus)) {
            filtre_enregistrer($page, filtre_trier(
                array($input, 'get'), $attendus, $implicites));
        }
        return filtre_lire($page, $attendus, $implicites);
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
     * @param array $options
     *        'caches' : champs cachés, nom => valeur
     *        'sans_effet' : voir filtre_nombre()
     *        'ouverte' : TRUE pour déplier la carte même sans critère
     *        'de_passage' : nombre de critères appliqués à ce seul affichage,
     *        sans être enregistrés
     */
    function filtre_carte_debut($page, $action, $options = array()) {
        $options += array('caches' => array(), 'sans_effet' => array(),
            'ouverte' => FALSE, 'de_passage' => 0);
        $lang = get_instance()->lang;
        $nombre = filtre_nombre($page, $options['sans_effet'])
            + $options['de_passage'];
        $ouverte = $nombre || $options['ouverte'];

        $badge = '';
        if ($nombre) {
            $texte = $nombre == 1 ? $lang->line('gvv_filtre_un_actif')
                : sprintf($lang->line('gvv_filtre_actifs'), $nombre);
            $badge = '<span class="badge bg-warning text-dark ms-2">'
                . $texte . '</span>';
        }

        return '<div class="card mb-3" id="filtre">'
            . '<button type="button" id="filtre_titre"'
            . ' class="accordion-button py-2' . ($ouverte ? '' : ' collapsed') . '"'
            . ' data-bs-toggle="collapse" data-bs-target="#filtre_criteres"'
            . ' aria-expanded="' . ($ouverte ? 'true' : 'false') . '"'
            . ' aria-controls="filtre_criteres"'
            . ' title="' . html_escape($lang->line('gvv_str_filter_tooltip')) . '">'
            . '<i class="fas fa-filter me-2" aria-hidden="true"></i>'
            . $lang->line('gvv_filtre_titre') . $badge
            . '</button>'
            . '<div id="filtre_criteres" class="collapse' . ($ouverte ? ' show' : '') . '"'
            . ' aria-labelledby="filtre_titre">'
            . '<div class="card-body">'
            . form_open($action, array('method' => 'post',
                'class' => 'row g-2 align-items-end'), $options['caches']);
    }
}

if (! function_exists('filtre_choix')) {
    /**
     * Champ de la carte de filtre : liste de choix. Sans choix vide fourni,
     * le premier est « Tous ».
     *
     * @param string $nom
     * @param string $libelle
     * @param array $choix valeur => libellé
     * @param string $valeur
     * @param boolean $recherche liste longue, avec recherche au clavier
     */
    function filtre_choix($nom, $libelle, $choix, $valeur, $recherche = FALSE) {
        if (empty($choix[''])) {
            unset($choix['']);
            $choix = array('' => get_instance()->lang->line('gvv_tous')) + $choix;
        }
        $res = '<div class="' . ($recherche ? 'col-auto' : 'col-md-2') . '">'
            . '<label for="' . $nom . '" class="form-label form-label-sm d-block">'
            . $libelle . '</label>'
            . '<select class="form-select form-select-sm'
            . ($recherche ? ' big_select' : '') . '" id="' . $nom . '" name="'
            . $nom . '">';
        foreach ($choix as $cle => $texte) {
            $res .= '<option value="' . html_escape($cle) . '"'
                . ((string) $cle === (string) $valeur ? ' selected' : '') . '>'
                . html_escape($texte) . '</option>';
        }
        return $res . '</select></div>';
    }
}

if (! function_exists('filtre_date')) {
    /**
     * Champ de la carte de filtre : date
     */
    function filtre_date($nom, $libelle, $valeur) {
        return '<div class="col-md-2">'
            . '<label for="' . $nom . '" class="form-label form-label-sm d-block">'
            . $libelle . '</label>'
            . '<input type="date" class="form-control form-control-sm" id="'
            . $nom . '" name="' . $nom . '" value="' . html_escape($valeur)
            . '"></div>';
    }
}

if (! function_exists('filtre_nombre_saisi')) {
    /**
     * Champ de la carte de filtre : montant ou autre nombre
     */
    function filtre_nombre_saisi($nom, $libelle, $valeur) {
        return '<div class="col-md-2">'
            . '<label for="' . $nom . '" class="form-label form-label-sm d-block">'
            . $libelle . '</label>'
            . '<input type="number" step="any"'
            . ' class="form-control form-control-sm" id="' . $nom
            . '" name="' . $nom . '" value="' . html_escape($valeur)
            . '"></div>';
    }
}

if (! function_exists('filtre_exports')) {
    /**
     * Boutons d'export d'une liste. Un export ne contient que les données
     * filtrées : quand le filtre est actif, une confirmation le rappelle
     * (voir bs_footer.php).
     *
     * @param boolean $actif le filtre de la liste est-il actif ?
     * @param string $boutons HTML des boutons
     */
    function filtre_exports($actif, $boutons) {
        if (! $actif) {
            return $boutons;
        }
        // L'enveloppe ne change rien à la disposition des boutons
        return '<div style="display: contents" data-export-filtre="' . html_escape(
            get_instance()->lang->line('gvv_filtre_export_confirmer'))
            . '">' . $boutons . '</div>';
    }
}

if (! function_exists('filtre_carte_fin')) {
    /**
     * Boutons « Filtrer » et « Réinitialiser », puis fin de la carte
     *
     * @param array $periode critères du début et de la fin de la période,
     *        pour ajouter le bouton « Toutes les dates » aux listes limitées
     *        d'office à une année
     */
    function filtre_carte_fin($periode = array()) {
        $lang = get_instance()->lang;
        $toutes = '';
        if ($periode) {
            $toutes = '<button type="submit" name="filtrer" value="1"'
                . ' class="btn btn-sm btn-outline-secondary ms-2" onclick="'
                . "this.form.elements['" . $periode[0] . "'].value='2000-01-01';"
                . "this.form.elements['" . $periode[1] . "'].value='2099-12-31';"
                . '"><i class="fas fa-calendar" aria-hidden="true"></i> '
                . $lang->line('gvv_str_all_dates') . '</button>';
        }
        return '<div class="col-12">'
            . '<button type="submit" name="filtrer" value="1"'
            . ' class="btn btn-sm btn-primary me-2">'
            . '<i class="fas fa-search" aria-hidden="true"></i> '
            . $lang->line('gvv_filtre_appliquer') . '</button>'
            . '<button type="submit" name="ne_pas_filtrer" value="1"'
            . ' formnovalidate class="btn btn-sm btn-secondary">'
            . '<i class="fas fa-times" aria-hidden="true"></i> '
            . $lang->line('gvv_filtre_reinitialiser') . '</button>' . $toutes
            . '</div></form></div></div></div>';
    }
}
