<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
 * Config_file_writer
 *
 * Lit et modifie une clé $config['...'] d'un fichier de configuration PHP sans
 * toucher au reste du fichier (autres clés, commentaires).
 * Reprend la méthode de l'installeur (install/index.php, cfg_read/cfg_write).
 * Corrections par rapport à celui-ci : la valeur ne peut pas être interprétée comme
 * référence arrière par preg_replace, une clé ajoutée l'est avant une éventuelle
 * balise de fermeture « ?> », et le fichier produit est vérifié syntaxiquement
 * avant d'être écrit.
 *
 * @see doc/design_notes/configuration_unifiee_design.md
 */
class Config_file_writer {

    /** Dernière erreur rencontrée (chaîne vide si aucune). */
    public $error = '';

    /**
     * Expression d'une affectation de la clé, ancrée en début de ligne pour
     * ignorer les lignes commentées.
     */
    private function _pattern($key) {
        return '/^\$config\[\'' . preg_quote($key, '/') . '\'\]\s*=\s*'
            . "('(?:[^'\\\\]|\\\\.)*'|\"(?:[^\"\\\\]|\\\\.)*\"|[^;]*)"
            . '\s*;/m';
    }

    /**
     * Valeur de la clé, ou $default si le fichier ou la clé n'existent pas.
     * Les chaînes sont rendues décodées, les booléens en bool, les entiers en int.
     *
     * @param string $file
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public function read($file, $key, $default = NULL) {
        if (!is_file($file)) {
            return $default;
        }
        return $this->read_content(file_get_contents($file), $key, $default);
    }

    /**
     * Comme read(), sur le contenu d'un fichier déjà lu (lecture de plusieurs clés
     * sans relire le fichier).
     *
     * @param string $content
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public function read_content($content, $key, $default = NULL) {
        if (!preg_match($this->_pattern($key), (string) $content, $m)) {
            return $default;
        }
        $raw = trim($m[1]);
        if ($raw === '') {
            return $default;
        }
        if ($raw[0] === "'") {
            return strtr(substr($raw, 1, -1), array("\\\\" => "\\", "\\'" => "'"));
        }
        if ($raw[0] === '"') {
            return stripcslashes(substr($raw, 1, -1));
        }
        $lower = strtolower($raw);
        if ($lower === 'true' || $lower === 'false') {
            return $lower === 'true';
        }
        if (preg_match('/^-?\d+$/', $raw)) {
            return (int) $raw;
        }
        return $raw;
    }

    /**
     * Représentation PHP d'une valeur : chaîne entre guillemets simples, booléen
     * ou entier ; tableau, décimal ou null par var_export().
     */
    public function literal($value) {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_array($value) || is_float($value) || $value === NULL) {
            return var_export($value, TRUE);
        }
        return "'" . str_replace(array("\\", "'"), array("\\\\", "\\'"), (string) $value) . "'";
    }

    /**
     * Crée un fichier de configuration vide (en-tête CodeIgniter seul) s'il n'existe
     * pas, pour qu'une première clé puisse y être écrite. Le fichier n'est pas
     * copié depuis son modèle *.example.php, dont les valeurs d'exemple
     * changeraient le comportement de GVV (par exemple le mode d'envoi des e-mails).
     *
     * @return bool TRUE si le fichier existe ou a été créé, FALSE avec le motif dans $this->error
     */
    public function create($file) {
        $this->error = '';
        if (is_file($file)) {
            return TRUE;
        }
        if (!is_writable(dirname($file))) {
            $this->error = "missing_file";
            return FALSE;
        }
        $content = "<?php if (!defined('BASEPATH')) exit('No direct script access allowed');\n"
            . "/* Créé par la page Configuration de GVV. */\n";
        if (!$this->_replace($file, $content)) {
            $this->error = "write_failed";
            return FALSE;
        }
        @chmod($file, 0664);
        return TRUE;
    }

    /**
     * Écrit la clé : remplace son affectation si elle existe, l'ajoute sinon.
     *
     * @param string $file
     * @param string $key
     * @param mixed  $value  chaîne, booléen ou entier
     * @return bool FALSE en cas d'échec, avec le motif dans $this->error
     */
    public function write($file, $key, $value) {
        $this->error = '';
        if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $key)) {
            $this->error = "invalid_key";
            return FALSE;
        }
        if (!is_file($file)) {
            $this->error = "missing_file";
            return FALSE;
        }
        if (!is_writable($file)) {
            $this->error = "not_writable";
            return FALSE;
        }

        $content = file_get_contents($file);
        $line = "\$config['" . $key . "'] = " . $this->literal($value) . ";";

        $count = 0;
        $out = preg_replace_callback($this->_pattern($key), function () use ($line) {
            return $line;
        }, $content, 1, $count);

        if ($count === 0) {
            $out = $this->_append($content, $line);
        }

        if (!$this->_valid_php($out)) {
            $this->error = "syntax_error";
            return FALSE;
        }

        if (!$this->_replace($file, $out)) {
            $this->error = "write_failed";
            return FALSE;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, TRUE);
        }
        return TRUE;
    }

    /**
     * Retire toutes les affectations de la clé, avec le commentaire qui les suit
     * sur la même ligne ; le reste du fichier ne change pas. Une clé absente
     * n'est pas une erreur.
     *
     * @return bool FALSE en cas d'échec, avec le motif dans $this->error
     */
    public function remove($file, $key) {
        $this->error = '';
        if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $key)) {
            $this->error = "invalid_key";
            return FALSE;
        }
        if (!is_file($file)) {
            $this->error = "missing_file";
            return FALSE;
        }
        $content = file_get_contents($file);
        $pattern = substr($this->_pattern($key), 0, -2) . '[ \t]*(?:\/\/[^\n]*)?\n?/m';
        $out = preg_replace($pattern, '', $content, -1, $count);
        if ($count === 0) {
            return TRUE;
        }
        if (!is_writable($file)) {
            $this->error = "not_writable";
            return FALSE;
        }
        if (!$this->_valid_php($out)) {
            $this->error = "syntax_error";
            return FALSE;
        }
        if (!$this->_replace($file, $out)) {
            $this->error = "write_failed";
            return FALSE;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, TRUE);
        }
        return TRUE;
    }

    /**
     * Remplace le contenu du fichier d'un seul coup : une page servie pendant
     * l'enregistrement lit l'ancienne ou la nouvelle version, jamais un
     * fichier incomplet.
     *
     * Le nouveau fichier appartient à celui qui écrit. Quand le remplacement
     * est impossible (répertoire non modifiable) ou retirerait l'accès au
     * propriétaire actuel, le fichier est réécrit sur place.
     *
     * @return bool FALSE si l'écriture a échoué
     */
    private function _replace($file, $content) {
        $target = realpath($file) ?: $file;
        $dir = dirname($target);
        if (is_writable($dir)) {
            clearstatcache();
            $exists = is_file($target);
            // En .php : son contenu ne peut pas être téléchargé
            $tmp = $target . '.tmp' . getmypid() . '.php';
            if (file_put_contents($tmp, $content) === strlen($content)) {
                clearstatcache();
                $same_access = !$exists || (filegroup($tmp) === filegroup($target)
                    && (fileowner($tmp) === fileowner($target)
                        || (fileperms($target) & 0060) === 0060));
                if ($same_access
                        && (!$exists || chmod($tmp, fileperms($target) & 0777))
                        && rename($tmp, $target)) {
                    return TRUE;
                }
            }
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        return file_put_contents($target, $content, LOCK_EX) === strlen($content);
    }

    /**
     * Ajoute une ligne en fin de fichier, avant une éventuelle balise « ?> » finale.
     */
    private function _append($content, $line) {
        if (preg_match('/\?>\s*$/', $content)) {
            return preg_replace_callback('/\?>\s*$/', function () use ($line) {
                return $line . "\n?>\n";
            }, $content, 1);
        }
        return rtrim($content) . "\n" . $line . "\n";
    }

    /**
     * Vérifie qu'un contenu est du PHP syntaxiquement valide.
     */
    private function _valid_php($content) {
        try {
            token_get_all($content, TOKEN_PARSE);
            return TRUE;
        } catch (\ParseError $e) {
            return FALSE;
        }
    }
}

/* End of file Config_file_writer.php */
