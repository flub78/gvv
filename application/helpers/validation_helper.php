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
 */
if (! defined('BASEPATH'))
    exit('No direct script access allowed');

function date_db2ht($datedb) // retourne une date depuis MySQL au format aaaa-mm-dd vers le format d'affichage dd/mm/aaaa
{
    $str = $datedb;

    // echo "date_db2ht = $str" . br();

    if ($datedb == '')
        return '';

    $pattern = '%((19|20)[0-9]{2})\-(0[1-9]|1[012])\-(0[1-9]|[12][0-9]|3[01])%';

    if (preg_match($pattern, $datedb, $matches)) {
        $day = $matches[4];
        $month = $matches[3];
        $year = $matches[1];
        $str = $day . "/" . $month . "/" . $year;
        return $str;
        echo "match $str" . br();
    }

    if ($str == "0000-00-00") {
        return "";
    }
    return $str;
}

/**
 * Traduit une date au format "JJ/MM/AAAA" au format "AAAA-MM-JJ"
 *
 * @param unknown $datedb
 * @return string
 */
function date_ht2db($datedb) // retourne une date depuis le format d'affichage dd/mm/aaaa vers le format aaaa-mm-jj
{
    if ($datedb == "")
        return "";

    // to match french dates with day and month on one or two digits
    $date_regexp = '%([0-9]|0[1-9]|[12][0-9]|3[01])[\/]([0-9]|0[1-9]|1[012])[\/]((19|20)[0-9]{2})%';

    if (preg_match($date_regexp, $datedb, $matches)) {
        $day = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
        $month = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
        $year = $matches[3];
        return $year . "-" . $month . "-" . $day;
    } else {
        return $datedb;
    }
}

if (! function_exists('french_date_compare')) {
    /**
     *
     *
     * Enter description here ...
     *
     * @param unknown_type $date1
     * @param unknown_type $date2
     * @param unknown_type $operator
     */
    function french_date_compare($date1, $date2, $operator = '<') {
        $date_regexp = '%(0[1-9]|[12][0-9]|3[01])[\/](0[1-9]|1[012])[\/]((19|20)[0-9]{2})%';

        if (preg_match($date_regexp, $date1, $matches)) {
            $year1 = substr($date1, 6, 4);
            $month1 = substr($date1, 3, 2);
            $day1 = substr($date1, 0, 2);
        } else {
            throw new Exception("Format de date incorrect: $date1, format attendu JJ/MM/AAAA");
        }

        if (preg_match($date_regexp, $date2, $matches)) {
            $year2 = substr($date2, 6, 4);
            $month2 = substr($date2, 3, 2);
            $day2 = substr($date2, 0, 2);
        } else {
            throw new Exception("Format de date incorrect: $date2, format attendu JJ/MM/AAAA");
        }
        $time1 = mktime(0, 0, 0, $month1, $day1, $year1);
        $time2 = mktime(0, 0, 0, $month2, $day2, $year2);

        if ($operator == '<') {
            return ($time1 < $time2);
        } elseif ($operator == '<=') {
            return ($time1 <= $time2);
        } elseif ($operator == '>') {
            return ($time1 > $time2);
        } elseif ($operator == '>=') {
            return ($time1 >= $time2);
        } elseif ($operator == '==') {
            return ($time1 == $time2);
        } else {
            throw new Exception("french_date_compare, opérateur $operator non supporté.");
        }
    }
}

if (! function_exists('mysql_date')) {
    /**
     * Traduit une date au format MySQL.
     * Cette fonction devrait egalement accepter les dates nulles.
     *
     * @param unknown_type $date
     * @return boolean
     */
    function mysql_date($date) {
        $CI = &get_instance();

        $CI->lang->load('gvv');
        $CI->form_validation->set_message('valid_date', $CI->lang->line("valid_activity_date"));

        if ($date == '')
            return '';

        // $date_regexp = '(19|20)[0-9]{2}[- /.](0[1-9]|1[012])[- /.](0[1-9]|[12][0-9]|3[01])';
        $date_regexp = '%(0*[1-9]|[12][0-9]|3[01])[- \/\.](0*[1-9]|1[012])[- \/\.]((19|20)[0-9]{2})%';
        if (preg_match($date_regexp, $date, $matches)) {
            $day = intval($matches[1]);
            $month = intval($matches[2]);
            $year = intval($matches[3]);
            // vérification que la date existe dans le calendrier
            if (!checkdate($month, $day, $year)) {
                return FALSE;
            }
            return $year . '-' . sprintf('%02d', $month) . '-' . sprintf('%02d', $day);
        }
        return FALSE;
    }
}

if (! function_exists('mysql_time')) {
    /**
     * Traduit une heure au format MySQL.
     * Cette fonction devrait egalement accepter les temps nulles.
     *
     * @param unknown_type $date
     * @return boolean
     */
    function mysql_time($time) {
        $CI = &get_instance();
        $CI->lang->load('gvv');
        $CI->form_validation->set_message('valid_time', $CI->lang->line("valid_minute_time"));

        if ($time == '')
            return '00:00';

        $time_regexp = '%([012][0-9]|[0-9])[\:h\.]([0-9][0-9]|[0-9])%';
        if (preg_match($time_regexp, $time, $matches)) {
            // transformation en date MSQL
            $hours = $matches[1];
            $minutes = $matches[2];
            // vérification que la date existe
            $time = $hours . ':' . $minutes;
            return $time;
        }
        return FALSE;
    }
}

if (! function_exists('mysql_minutes')) {
    /**
     * Traduit une heure au format MySQL.
     * Cette fonction devrait egalement accepter les temps nulles.
     *
     * @param unknown_type $date
     * @return boolean
     */
    function mysql_minutes($time) {
        $CI = &get_instance();
        $CI->lang->load('gvv');
        $CI->form_validation->set_message('valid_time', $CI->lang->line("valid_minute_time"));

        if ($time == '')
            return 0;

        $time_regexp = '/(\d+)[\:|h|\.](\d+)/';
        if (preg_match($time_regexp, $time, $matches)) {
            // transformation en minutes
            $hours = $matches[1];
            $minutes = $matches[2];
            $res = 60 * $hours + $minutes;
            return $res;
        }
        return FALSE;
    }
}

if (! function_exists('minute_to_time')) {
    /**
     * Traduit une durée en minute en heure minute
     *
     * @param unknown_type $date
     * @return un chaine au format HHhMM
     */
    function minute_to_time($time) {
        $pattern = '/(\d+)\:(\d+)/';
        if (preg_match($pattern, (string) $time)) {
            // time est déjà au format 
            gvv_debug("minute_to_time($time) = $time ");
            return $time;
        }
        // time est un floatant
        $minutes = intval($time) % 60;
        $hours = (intval($time) - $minutes) / 60;
        $res = sprintf("%02d:%02d", $hours, $minutes);
        gvv_debug("minute_to_time($time) = $res ");
        return $res;
    }
}

if (! function_exists('decimal_to_time')) {
    /**
     * Traduit une durée décimale en heure : minute
     *
     * @param unknown_type $date
     * @return un chaine au format HH:MM
     */
    function decimal_to_time($time) {
        if (!is_numeric($time)) return '00:00';
        $hours = floor($time);
        $minutes = ($time - floor($time)) * 100 + 0.0001;
        return sprintf("%02d:%02d", $hours, $minutes);
    }
}

if (! function_exists('horametre_display')) {
    /**
     * Formate une valeur horamètre stockée en centième selon le mode de l'avion.
     * Mode 0 (centième) et 2 (dixième) : affichage brut.
     * Mode 1 (heures:minutes) : conversion centième → HH:MM sans zéro devant les heures.
     * Ex: horametre_display(10692.32, 1) → "10692:19"
     */
    function horametre_display($value, $mode) {
        if ($mode == 1) {
            return centieme_to_hhmm($value);
        }
        return $value;
    }
}

if (! function_exists('centieme_to_hhmm')) {
    /**
     * Convertit une valeur en centièmes d'heure (HH.CC) en HH:MM
     * Ex: 1.20 → "01:12",  14.70 → "14:42",  0.40 → "00:24"
     */
    function centieme_to_hhmm($value) {
        if (!is_numeric($value) || $value === '' || $value === null) return '0:00';
        $hours   = floor($value);
        $minutes = round(($value - $hours) * 60);
        if ($minutes >= 60) { $hours++; $minutes -= 60; }
        return sprintf("%d:%02d", $hours, $minutes);
    }
}


if (! function_exists('euro')) {
    /**
     * Formatte un montant
     *
     * @param
     *            $montant
     * @param $separator decimal
     *            separator
     *            @target html or csv or pdf or xlsx
     * @return boolean
     */
    function euro($montant, $separator = ',', $target = 'html') {
        // Normalize the input by converting any decimal separator to dot
        $normalized_montant = str_replace(',', '.', $montant);
        // Remove all spaces from the input
        $normalized_montant = str_replace(' ', '', $normalized_montant);
        // Convert to float using the normalized value
        $float_value = floatval($normalized_montant);

        if ($target === 'xlsx') {
            // Real typed value (not a formatted string) so the operator can
            // compute on it directly in the spreadsheet — the whole point of
            // the xlsx export. Every report that already formats its amounts
            // through euro() gains xlsx support for free by passing this
            // target, without touching its own row-building code.
            return $float_value;
        }

        if ($target == 'html') {
            $thousand_sep = '&nbsp;';
            $symbol = '&nbsp;€';
        } elseif ($target == 'pdf') {
            $thousand_sep = ' ';
            $symbol = ' €';  // tFPDF supports UTF-8, can use € symbol
        } else {
            $thousand_sep = ' ';
            $symbol = '';
        }

        return number_format($float_value, 2, $separator, $thousand_sep) . $symbol;
    }
}

if (! function_exists('decimal_to_hm')) {
    function decimal_to_hm($dec) {
        $hour = floor($dec);
        $min = round(60 * ($dec - $hour));

        // return the time formatted HH:MM:SS
        return $hour . "h" . lz($min);
    }

    // lz = leading zero
    function lz($num) {
        return (strlen($num) < 2) ? "0{$num}" : $num;
    }
}

/**
 *
 * @param unknown_type $pattern
 * @param unknown_type $nb
 */
if (! function_exists('clean_currency_input')) {
    /**
     * Nettoie une saisie de montant en supprimant les caractères de formatage
     * tout en préservant les nombres décimaux
     * 
     * Gère les cas de copier-coller depuis des PDFs avec formatage
     * 
     * @param string $value La valeur à nettoyer
     * @return string La valeur nettoyée
     */
    function clean_currency_input($value) {
        if ($value === '' || $value === null) {
            return $value;
        }
        
        // Supprime les espaces (normaux, insécables, de diverses largeurs)
        $cleaned = preg_replace('/\s+/u', '', $value);
        
        // Supprime les caractères de devise (€, $, £, ¥, etc.)
        $cleaned = preg_replace('/[€$£¥₹₽]/u', '', $cleaned);

        // remplace ':' par '.' pour les cas où l'utilisateur utilise ce séparateur
        $cleaned = str_replace(':', '.', $cleaned);
        
        // Supprime les caractères non numériques sauf les points et virgules
        $cleaned = preg_replace('/[^0-9.,]/', '', $cleaned);
        
        // Si vide après nettoyage, retourne la valeur d'origine
        if (empty($cleaned)) {
            return $value;
        }
        
        // Gestion des séparateurs décimaux
        if (preg_match('/^[\d.,]+$/', $cleaned)) {
            // Trouve la position du dernier point ou virgule
            $lastCommaPos = strrpos($cleaned, ',');
            $lastDotPos = strrpos($cleaned, '.');
            
            $lastSeparatorPos = max($lastCommaPos, $lastDotPos);
            
            if ($lastSeparatorPos !== false) {
                // Vérifie si c'est probablement un séparateur décimal (1-3 chiffres après)
                $afterSeparator = substr($cleaned, $lastSeparatorPos + 1);
                if (strlen($afterSeparator) <= 3 && ctype_digit($afterSeparator)) {
                    // Supprime tous les points/virgules sauf le dernier (séparateur décimal)
                    $beforeSeparator = substr($cleaned, 0, $lastSeparatorPos);
                    $beforeSeparator = str_replace(['.', ','], '', $beforeSeparator);
                    $cleaned = $beforeSeparator . '.' . $afterSeparator;
                } else {
                    // Pas de séparateur décimal valide, garde tous les chiffres
                    $cleaned = str_replace(['.', ','], '', $cleaned);
                }
            }
        }
        
        return $cleaned;
    }
}

if (! function_exists('line_of')) {
    function line_of($pattern, $nb = 1) {
        $txt = "";
        for ($i = 0; $i < $nb; $i++) {
            $txt .= $pattern;
        }
        return $txt;
    }
}

if (! function_exists('parse_duplicate_entry')) {
    /**
     * Analyse le message MySQL/MariaDB d'une violation d'unicité (erreur 1062)
     * « Duplicate entry 'valeur' for key 'index' ».
     * MySQL 8 préfixe l'index par le nom de la table (« membres.idx_membres_memail ») :
     * le préfixe est retiré.
     *
     * @param string $message message de l'erreur
     * @return array|null array('value' => ..., 'key' => ...) ou null si le message n'a pas cette forme
     */
    function parse_duplicate_entry($message) {
        if (!preg_match("/Duplicate entry '(.*)' for key '([^']+)'/s", (string) $message, $matches)) {
            return null;
        }
        return array(
            'value' => $matches[1],
            'key' => preg_replace('/^.*\./', '', $matches[2]),
        );
    }
}
