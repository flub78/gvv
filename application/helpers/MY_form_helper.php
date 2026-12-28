<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

if (!function_exists('form_dropdown')) {
    /**
     * Liste déroulante de CodeIgniter, avec les valeurs et les libellés
     * échappés : ils viennent souvent de la base (membres, comptes, machines).
     *
     * @param string $name
     * @param array $options valeur => libellé, ou groupe => options
     * @param mixed $selected valeur ou liste de valeurs choisies
     * @param string $extra attributs HTML, tels quels
     * @return string
     */
    function form_dropdown($name = '', $options = array(), $selected = array(), $extra = '') {
        if (!is_array($selected)) {
            $selected = array($selected);
        }
        if (count($selected) === 0 && isset($_POST[$name])) {
            $selected = array($_POST[$name]);
        }
        $extra = ($extra != '') ? ' ' . $extra : '';
        $multiple = (count($selected) > 1 && strpos($extra, 'multiple') === FALSE)
            ? ' multiple="multiple"' : '';

        $option = function ($valeur, $libelle) use ($selected) {
            $choisi = in_array($valeur, $selected) ? ' selected="selected"' : '';
            return '<option value="' . texte_html($valeur) . '"' . $choisi . '>'
                . texte_html($libelle) . "</option>\n";
        };

        $form = '<select name="' . $name . '"' . $extra . $multiple . ">\n";
        foreach ($options as $key => $val) {
            $key = (string) $key;
            if (is_array($val) && !empty($val)) {
                $form .= '<optgroup label="' . texte_html($key) . '">' . "\n";
                foreach ($val as $cle => $libelle) {
                    $form .= $option($cle, $libelle);
                }
                $form .= "</optgroup>\n";
            } else {
                $form .= $option($key, is_array($val) ? '' : $val);
            }
        }
        return $form . '</select>';
    }
}
