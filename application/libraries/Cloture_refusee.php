<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Clôture, réouverture ou changement de date de gel refusé ; rien n'est
 * modifié. Le message est traduit.
 */
class Cloture_refusee extends RuntimeException
{
    public $raison;

    /** @param string $raison fin de la clé gvv_cloture_refus_... */
    public function __construct($raison, ...$valeurs)
    {
        $CI = &get_instance();
        $CI->lang->load('clotures');
        $texte = (string) $CI->lang->line('gvv_cloture_refus_' . $raison);
        parent::__construct($valeurs ? vsprintf($texte, $valeurs) : $texte);
        $this->raison = $raison;
    }

    /** @return string le motif, sans espaces superflus */
    public static function exiger_motif($motif)
    {
        $motif = trim((string) $motif);
        if ($motif === '') {
            throw new self('motif');
        }
        return $motif;
    }
}
