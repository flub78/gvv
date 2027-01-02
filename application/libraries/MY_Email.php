<?php

/**
 * MY_Email — Extension CodeIgniter de la bibliothèque Email
 *
 * Corrige un bug de CI 2.x dans _prep_q_encoding() : quand crlf="\r\n",
 * le preg_replace /^(.*)$/m capture le \r dans le groupe (.*) car $ en mode
 * multiline ancre avant \n mais pas avant \r. Le \r se retrouve alors à
 * l'intérieur du mot encodé (ex: =?utf-8?Q?...Pe\r?=), ce qui est invalide
 * selon RFC 2047 et provoque une erreur "554 Header parsing error" chez Brevo.
 *
 * Solution : utiliser mb_encode_mimeheader() qui produit un encodage RFC 2047
 * correct avec des repliements \r\n propres.
 *
 * Bloque aussi tous les envois quand le réglage email_bloque est actif
 * (serveur d'essais) : tout e-mail de GVV passe par _spool_email().
 */
class MY_Email extends CI_Email {

    /** @var string[] destinataires refusés par le serveur SMTP */
    private $refuses = array();

    /** @var bool envoi demandé malgré le blocage, pour un seul message */
    private $forcer = FALSE;

    /**
     * Destinataires du dernier message que le serveur SMTP a refusés. CI les
     * ignore : send() réussit dès qu'un autre destinataire est accepté.
     *
     * @return string[]
     */
    public function destinataires_refuses()
    {
        return $this->refuses;
    }

    public function clear($clear_attachments = FALSE)
    {
        $this->refuses = array();
        $this->forcer = FALSE;
        return parent::clear($clear_attachments);
    }

    /**
     * Le message en cours partira même si les envois sont bloqués. Réservé
     * aux pages qui servent à vérifier le serveur d'envoi. À appeler après
     * clear(), qui annule cette demande.
     */
    public function ignorer_blocage()
    {
        $this->forcer = TRUE;
    }

    /** Bloqué : le message est noté dans le journal et réputé envoyé */
    protected function _spool_email()
    {
        if ($this->forcer
            || ! get_instance()->config->item('email_bloque')) {
            return parent::_spool_email();
        }
        $adresses = array_filter(array_merge((array) $this->_recipients,
            (array) $this->_cc_array, (array) $this->_bcc_array));
        // Selon le protocole, CI a déjà sorti l'objet des en-têtes
        $objet = isset($this->_headers['Subject'])
            ? $this->_headers['Subject'] : $this->_subject;
        gvv_info('EMAIL BLOQUE to=' . implode(', ', $adresses)
            . ' subject=' . mb_decode_mimeheader($objet));
        return TRUE;
    }

    protected function _send_command($cmd, $data = '')
    {
        $accepte = parent::_send_command($cmd, $data);
        if ($cmd === 'to' && ! $accepte) {
            $this->refuses[] = $data;
        }
        return $accepte;
    }

    /**
     * Prépare l'encodage Q (RFC 2047) d'un en-tête email.
     *
     * Remplace l'implémentation CI qui génère des \r parasites dans les mots
     * encodés quand le sujet nécessite un repliement (> ~63 octets encodés).
     *
     * @param  string $str   Chaîne à encoder
     * @param  bool   $from  TRUE lors du traitement du nom d'affichage From:
     * @return string
     */
    protected function _prep_q_encoding($str, $from = FALSE)
    {
        $str = str_replace(array("\r", "\n"), array('', ''), $str);

        // Si la chaîne ne contient pas de caractères non-ASCII ni de caractères
        // spéciaux, pas besoin d'encodage (même logique que CI pour les noms From)
        if ( ! preg_match('/[^\x20-\x7E]/', $str) && ! preg_match('/[_=?]/', $str))
        {
            return $str;
        }

        if (function_exists('mb_encode_mimeheader'))
        {
            // mb_encode_mimeheader produit un encodage RFC 2047 correct avec
            // des repliements \r\n propres, sans \r parasite dans les mots encodés
            return mb_encode_mimeheader($str, $this->charset, 'Q', "\r\n");
        }

        // Repli sur l'implémentation parente si mbstring n'est pas disponible
        return parent::_prep_q_encoding($str, $from);
    }
}
