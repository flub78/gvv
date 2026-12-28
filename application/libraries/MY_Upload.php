<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Dépôt de fichiers : ajoute le paramètre `ignore_mime`.
 *
 * Le type annoncé par le navigateur varie d'un poste à l'autre (heic, csv,
 * bureautique) : avec `ignore_mime`, seule l'extension est contrôlée, et le
 * contenu pour les images. Les fichiers déposés ne sont jamais exécutés ni
 * servis directement (voir File_response).
 */
class MY_Upload extends CI_Upload
{
    protected $ignore_mime = FALSE;

    public function initialize($config = array())
    {
        parent::initialize($config);
        $this->ignore_mime = !empty($config['ignore_mime']);
    }

    public function is_allowed_filetype($ignore_mime = FALSE)
    {
        return parent::is_allowed_filetype($ignore_mime || $this->ignore_mime);
    }

    /** Un refus de format indique ceux qui sont acceptés */
    public function set_error($msg, $parameter = array())
    {
        parent::set_error($msg, $parameter);
        if ($msg === 'upload_invalid_filetype' && $this->ignore_mime) {
            $CI = &get_instance();
            $CI->lang->load('gvv');
            $this->error_msg[] = array_pop($this->error_msg) . ' '
                . sprintf($CI->lang->line('gvv_upload_formats_acceptes'),
                    implode(', ', $this->allowed_types));
        }
    }
}
