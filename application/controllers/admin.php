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
 * Administration du site
 *
 * @filesource admin.php
 * @package controllers
 *
 * Playwright tests:
 *   - npx playwright test tests/migration-test.spec.js
 *
 */
class Admin extends MY_Controller {
    protected $controller = "admin";
    protected $unit_test = FALSE;

    /**
     * Constructor
     */
    function __construct() {
        parent::__construct();

        // Check if user is logged in or not
        $this->dx_auth->check_login();

        // Authorization: require admin role, except backup methods also allow backup_db role
        if (!$this->_is_admin()) {
            $backup_methods = ['backup_form', 'backup', 'backup_media'];
            $method = $this->router->fetch_method();
            if (!in_array($method, $backup_methods) || !$this->_has_backup_db_role()) {
                $this->_deny_access();
                return;
            }
        }

        $this->load->library('Database');
        $this->load->helper('file');

        // Bouton retour → tableau de bord Administration système
        $this->lang->load('tableaux_de_bord');
        $this->load->vars([
            'nav_back_url'   => $this->session->userdata('nav_from_url')   ?: 'welcome/section/admin_sys',
            'nav_back_label' => $this->session->userdata('nav_from_label') ?: $this->lang->line('db_section_admin_sys'),
        ]);
    }

    /**
     * Check if the current user is a club-admin.
     */
    private function _is_admin() {
        return $this->user_has_role('club-admin');
    }

    /**
     * Check if the current user has the backup_db role.
     */
    private function _has_backup_db_role() {
        return $this->gvv_authorization->has_role($this->dx_auth->get_user_id(), 'backup_db', NULL);
    }

    /**
     * Sauvegarde de la base de données
     *
     * @param
     *            string type structure | "" = sauvegarde complète
     */
    public function backup($type = "") {
        // Get encryption parameters from POST
        $encrypt = $this->input->post('encrypt_backup');
        $passphrase = $this->input->post('passphrase');

        // If type is passed via POST (from form), use it
        $post_type = $this->input->post('type');
        if ($post_type !== false && $post_type !== null) {
            $type = $post_type;
        }

        $this->database->backup2($type, $encrypt, $passphrase);
    }

    /**
     * Sauvegarde des fichiers média
     */
    public function backup_media() {
        $this->load->helper('file');
        $this->load->helper('crypto');
        
        // Get encryption parameters from POST
        $encrypt = $this->input->post('encrypt_backup');
        $passphrase = $this->input->post('passphrase');
        
        // Racine des fichiers déposés (sans le répertoire de travail restore/)
        $uploads_path = rtrim(gvv_upload_path(), '/');
        
        // Check if uploads directory exists
        if (!is_dir($uploads_path)) {
            show_error('Le répertoire uploads n\'existe pas');
            return;
        }
        
        // Check if there are any files to backup (excluding restore directory)
        $files = glob($uploads_path . '/*');
        $has_content = false;
        foreach ($files as $file) {
            if (basename($file) !== 'restore') {
                $has_content = true;
                break;
            }
        }
        
        if (!$has_content) {
            show_error('Aucun fichier média à sauvegarder (le répertoire uploads est vide)');
            return;
        }
        
        // Get club name and create filename following same convention as database
        $nom_club = $this->config->item('nom_club');
        if (!$nom_club) {
            $nom_club = 'gvv_club'; // fallback
        }
        $clubid = 'gvv_' . strtolower(str_replace(' ', '_', $nom_club)) . '_media_';
        $dt = date("Y_m_d");
        
        // Properly handle accented characters by transliterating them to ASCII
        $safe_clubid = $this->transliterate_to_ascii($clubid);
        $filename = $safe_clubid . "$dt.tar.gz";

        $backupdir = gvv_backup_path();
        $filepath = $backupdir . $filename;
        
        // Create tar.gz archive excluding restore subdirectory and backup copies
        $command = "cd " . escapeshellarg($uploads_path) . " && tar --exclude='restore' --exclude='attachments_backup' --exclude='*.tmp' --exclude='*.bak' -czf " . escapeshellarg($filepath) . " .";

        gvv_info("Backup media command: " . $command);
        exec($command, $output, $return_code);
        gvv_info("Backup media return code: " . $return_code . ", Output: " . implode("\n", $output));

        if ($return_code == 0) {
            // If encryption is requested, encrypt the file
            if ($encrypt) {
                $encrypted_filename = get_encrypted_filename($filename);
                $encrypted_filepath = $backupdir . $encrypted_filename;
                
                gvv_info("Encrypting backup: $filepath to $encrypted_filepath");
                
                if (encrypt_file($filepath, $encrypted_filepath, $passphrase)) {
                    // Remove unencrypted file
                    unlink($filepath);
                    
                    // Update filepath and filename to encrypted version
                    $filepath = $encrypted_filepath;
                    $filename = $encrypted_filename;
                    gvv_info("Backup encrypted successfully");
                } else {
                    show_error('Erreur lors du chiffrement de la sauvegarde');
                    return;
                }
            }
            
            $this->load->library('file_response');
            $this->file_response->send('backups', $filename, array('inline' => false));

            // La sauvegarde téléchargée n'est pas conservée sur le serveur
            unlink($filepath);
        } else {
            show_error('Erreur lors de la création de la sauvegarde des médias. Code de retour: ' . $return_code . 
                      '<br>Commande: ' . htmlspecialchars($command) . 
                      '<br>Sortie: ' . implode('<br>', $output));
        }
    }

    /**
     * Affiche la page de restauration
     *
     * A completer. Peut-être vaudrait-il mieux ne pas supporter
     * cela. C'est sûrement une faille de sécurité potentielle ???
     */
    public function restore() {
        $this->load->helper('crypto');
        $dir = gvv_backup_path();
        $all_files = glob($dir . '*.*', GLOB_BRACE);
        $backups = array();
        $now = time();

        if ($all_files) {
            foreach ($all_files as $file) {
                if (!is_file($file)) continue;
                $name = basename($file);
                $name_lower = strtolower($name);
                // Determine type
                if (strpos($name_lower, '.tar.gz') !== false || substr($name_lower, -4) === '.tgz' || substr($name_lower, -4) === '.tar') {
                    $type = 'media';
                } elseif (preg_match('/\.(enc\.)?(zip|sql\.gz)$/i', $name_lower)) {
                    $type = 'db';
                } else {
                    continue; // skip unknown files
                }
                $mtime = filemtime($file);
                $age_s = $now - $mtime;
                if ($age_s < 3600) {
                    $age = round($age_s / 60) . ' min';
                } elseif ($age_s < 86400) {
                    $age = round($age_s / 3600) . ' h';
                } elseif ($age_s < 86400 * 30) {
                    $age = round($age_s / 86400) . ' j';
                } elseif ($age_s < 86400 * 365) {
                    $age = round($age_s / (86400 * 30)) . ' mois';
                } else {
                    $age = round($age_s / (86400 * 365)) . ' an(s)';
                }
                $size = filesize($file);
                if ($size < 1024) {
                    $size_str = $size . ' o';
                } elseif ($size < 1024 * 1024) {
                    $size_str = round($size / 1024, 1) . ' Ko';
                } else {
                    $size_str = round($size / (1024 * 1024), 1) . ' Mo';
                }
                $backups[] = array(
                    'name'      => $name,
                    'date'      => date('d/m/Y H:i', $mtime),
                    'mtime'     => $mtime,
                    'age'       => $age,
                    'size'      => $size_str,
                    'type'      => $type,
                    'encrypted' => is_encrypted_backup($name),
                );
            }
            usort($backups, function($a, $b) { return $b['mtime'] - $a['mtime']; });
        }

        $data = array(
            'error'    => '',
            'erase_db' => 1,
            'backups'  => $backups,
        );
        load_last_view('admin/restore_form', $data);
    }

    /**
     * Supprime un fichier de sauvegarde du répertoire backups/
     */
    public function delete_backup($filename = '') {
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $filename)) {
            show_error('Nom de fichier invalide');
            return;
        }
        $dir = realpath(gvv_backup_path());
        $filepath = $dir . '/' . $filename;
        $real = realpath($filepath);
        if (!$real || strpos($real, $dir . '/') !== 0 || !is_file($real)) {
            show_error('Fichier de sauvegarde introuvable');
            return;
        }
        unlink($real);
        redirect('admin/restore');
    }

    /**
     * Restaure la base depuis un fichier existant dans backups/
     */
    public function restore_from_backup($filename = '') {
        $this->load->helper('crypto');
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $filename)) {
            show_error('Nom de fichier invalide');
            return;
        }
        $dir = realpath(gvv_backup_path());
        $filepath = $dir . '/' . $filename;
        $real = realpath($filepath);
        if (!$real || strpos($real, $dir . '/') !== 0 || !is_file($real)) {
            show_error('Fichier de sauvegarde introuvable');
            return;
        }

        // Répertoire de travail vidé à la fin de la requête, quelle qu'en soit l'issue
        $this->load->library('restore_workdir');
        $upload_path = $this->restore_workdir->ouvrir();

        $dest = $upload_path . $filename;
        copy($real, $dest);

        $passphrase = $this->input->post('passphrase');

        if (is_encrypted_backup($filename)) {
            $decrypted = $upload_path . get_decrypted_filename($filename);
            if (decrypt_file($dest, $decrypted, $passphrase)) {
                unlink($dest);
                $dest = $decrypted;
                $filename = get_decrypted_filename($filename);
            } else {
                $error = array('error' => 'Erreur lors du déchiffrement. Vérifiez la passphrase.', 'erase_db' => 1);
                load_last_view('admin/restore_form', $error);
                return;
            }
        }

        $this->load->library('unzip');
        if ($this->unzip->extract($dest, $upload_path) === FALSE) {
            $error = array('error' => 'Archive de sauvegarde refusée : ' . html_escape($this->unzip->error_string('', ' ')), 'erase_db' => 1);
            load_last_view('admin/restore_form', $error);
            return;
        }

        $sqlfiles = glob($upload_path . '*.sql');
        if (empty($sqlfiles)) {
            show_error('Aucun fichier SQL trouvé dans la sauvegarde');
            return;
        }
        $sql = file_get_contents($sqlfiles[0]);
        unlink($sqlfiles[0]);

        try {
            $data = $this->_importer_sauvegarde($sql, TRUE);
        } catch (Throwable $e) {
            gvv_error("restore_from_backup: échec de la restauration - "
                . $e->getMessage());
            $error = array(
                'error' => 'La restauration a échoué : '
                    . html_escape($e->getMessage())
                    . ' Consultez les logs applicatifs pour le détail complet.',
                'erase_db' => 1
            );
            load_last_view('admin/restore_form', $error);
            return;
        }

        $data['file_name'] = $filename;
        load_last_view('admin/restore_success', $data);
    }

    /**
     * Charge le SQL d'une sauvegarde dans la base du club, en supprimant
     * d'abord toutes ses tables si demandé, puis recrée vides les tables que
     * l'ancien format de sauvegarde n'exportait pas.
     *
     * @param string $sql contenu SQL de la sauvegarde
     * @param bool $effacer supprimer les tables existantes avant l'import
     * @return array données de la page de succès : tables_perdues, niveau
     *         de la base restaurée et niveau attendu par le programme
     * @throws Throwable si l'import échoue
     */
    private function _importer_sauvegarde($sql, $effacer) {
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        try {
            if ($effacer) {
                $this->database->drop_all();
            }
            $this->database->sql($sql);
            $perdues = $this->database->recreer_tables_non_sauvegardees();
        } finally {
            $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
            // La base vient d'être remplacée : ce qui a été lu de son schéma
            // pendant la requête (liste des tables, rôles par section) ne
            // vaut plus, et la page de résultat en dépend (menu).
            $this->db->data_cache = array();
            $this->dx_auth->oublier_schema();
        }

        $this->config->load('migration');
        $row = $this->db->query('SELECT MAX(version) AS v FROM migrations')
            ->row();
        return array(
            'tables_perdues' => $perdues,
            'niveau_base' => $row ? (int) $row->v : 0,
            'niveau_programme' =>
                (int) $this->config->item('migration_version'),
        );
    }

    /**
     * Restaure les médias depuis un fichier existant dans backups/
     */
    public function restore_media_from_backup($filename = '') {
        $this->load->helper('crypto');
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $filename)) {
            show_error('Nom de fichier invalide');
            return;
        }
        $dir = realpath(gvv_backup_path());
        $filepath = $dir . '/' . $filename;
        $real = realpath($filepath);
        if (!$real || strpos($real, $dir . '/') !== 0 || !is_file($real)) {
            show_error('Fichier de sauvegarde introuvable');
            return;
        }

        // Répertoire de travail vidé à la fin de la requête, quelle qu'en soit l'issue
        $this->load->library('restore_workdir');
        $upload_path = $this->restore_workdir->ouvrir();

        $dest = $upload_path . $filename;
        copy($real, $dest);

        $passphrase = $this->input->post('passphrase');

        if (is_encrypted_backup($filename)) {
            $decrypted = $upload_path . get_decrypted_filename($filename);
            if (decrypt_file($dest, $decrypted, $passphrase)) {
                unlink($dest);
                $dest = $decrypted;
                $filename = get_decrypted_filename($filename);
            } else {
                $error = array('error' => 'Erreur lors du déchiffrement. Vérifiez la passphrase.', 'erase_db' => 1);
                load_last_view('admin/restore_form', $error);
                return;
            }
        }

        $name_lower = strtolower($filename);
        $gzip = strpos($name_lower, '.tar.gz') !== false || substr($name_lower, -4) === '.tgz';
        $options = $gzip ? '-xzf' : '-xf';

        // L'archive est validée avant que les fichiers en place ne soient supprimés
        $invalid = Restore_workdir::valider_tar($dest, $gzip);
        if ($invalid !== null) {
            $error = array('error' => 'Archive de fichiers refusée : ' . html_escape($invalid), 'erase_db' => 1);
            load_last_view('admin/restore_form', $error);
            return;
        }

        $abs_uploads = rtrim(gvv_upload_path(), '/');
        $merge_media = $this->input->post('merge_media');
        if (!$merge_media) {
            $this->_empty_uploads($abs_uploads);
        }

        $abs_dest = realpath($dest);
        $command = "cd " . escapeshellarg($abs_uploads) . " && tar --overwrite --no-same-owner --no-same-permissions --no-overwrite-dir $options " . escapeshellarg($abs_dest) . " 2>&1";
        exec($command, $output, $return_code);

        if ($return_code === 0) {
            $data = array('file_name' => $filename, 'restore_type' => 'media');
            load_last_view('admin/restore_success', $data);
        } else {
            $error = array('error' => 'Erreur lors de la restauration des médias: ' . implode("\n", $output), 'erase_db' => 1);
            load_last_view('admin/restore_form', $error);
        }
    }

    /**
     * Affiche la page de sauvegarde unifiée
     */
    public function backup_form() {
        load_last_view('admin/backup_form', array());
    }

    /**
     * Sous Windows, je n'arrive pas à supprimer le fichier zip .
     * ..
     *
     * @param unknown_type $zipfile
     */
    private function unlink_zip($zipfile) {
        $sPath = $zipfile;
        $aFilePath = explode("/", $sPath);
        $i = 0;
        $sLastFolder = "";
        foreach ($aFilePath as $sFolder) {
            $i++;
            if (file_exists($sLastFolder . $sFolder) || is_dir($sLastFolder . $sFolder)) {
                // chmod ($sLastFolder . $sFolder, 0777);
                $iOldumask = umask(0); // important part #1
                // chmod($sLastFolder . $sFolder, 0777);
                umask($iOldumask); // important part #2
                $sLastFolder .= $sFolder . "/";
            }
        }
        // Todo check why the following line triggers an error
        // unlink($sPath);
    }

    /**
     * Restaure la base
     * TODO utiliser le helper database
     */
    public function do_restore() {
        $this->load->helper('crypto');
        
        // Répertoire de travail vidé à la fin de la requête, quelle qu'en soit l'issue
        $this->load->library('restore_workdir');
        $upload_path = $this->restore_workdir->ouvrir();

        // Get passphrase from POST
        $passphrase = $this->input->post('passphrase');

        // upload archive
        $config['upload_path'] = $upload_path;
        $config['allowed_types'] = '*'; // Allow all types, we'll validate manually
        $config['max_size'] = '10240';
        $config['file_ext_tolower'] = FALSE; // Don't force lowercase for .enc.zip detection

        $this->load->library('upload', $config);

        $erase_db = $this->input->post('erase_db');

        if (! $this->upload->do_upload()) {
            // On a pas réussi à recharger la sauvegarde
            $error = array(
                'error' => $this->upload->display_errors(),
                'erase_db' => 1
            );
            load_last_view('admin/restore_form', $error);
        } else {

            // on a rechargé la sauvegarde
            $data = $this->upload->data();

            // Manual validation: ensure we only accept database backup files
            $orig_name_lower = strtolower($data['orig_name']);
            // Accept .zip, .enc.zip but NOT .tar.gz (media backups)
            $is_valid_backup = preg_match('/\.(enc\.)?(zip|sql\.gz)$/i', $orig_name_lower) ||
                              (preg_match('/\.gz$/i', $orig_name_lower) && !preg_match('/\.tar\.gz$/i', $orig_name_lower));

            if (!$is_valid_backup) {
                // Remove uploaded file and show error
                $filename = $config['upload_path'] . $data['file_name'];
                unlink($filename);
                $error = array(
                    'error' => 'Seuls les fichiers de sauvegarde (.zip, .gz, .enc.zip, .enc.gz) sont autorisés.',
                    'erase_db' => 1
                );
                load_last_view('admin/restore_form', $error);
                return;
            }

            $this->load->library('unzip');
            $filename = $config['upload_path'] . $data['file_name'];
            $orig_name = $config['upload_path'] . $data['orig_name'];

            // Check if file is encrypted
            if (is_encrypted_backup($data['file_name'])) {
                gvv_info("do_restore: Encrypted backup detected: " . $data['file_name']);
                
                // Decrypt the file
                $decrypted_filename = $upload_path . get_decrypted_filename($data['file_name']);
                
                if (decrypt_file($filename, $decrypted_filename, $passphrase)) {
                    gvv_info("do_restore: Successfully decrypted to $decrypted_filename");
                    
                    // Remove encrypted file and use decrypted one
                    unlink($filename);
                    $filename = $decrypted_filename;
                    $orig_name = $upload_path . get_decrypted_filename($data['orig_name']);
                } else {
                    $error = array(
                        'error' => 'Erreur lors du déchiffrement de la sauvegarde. Vérifiez la passphrase.',
                        'erase_db' => 1
                    );
                    load_last_view('admin/restore_form', $error);
                    return;
                }
            }

            // Les fichiers standards de backup sont des zip même sous Linux
            if ($this->unzip->extract($filename, $upload_path) === FALSE) {
                $error = array(
                    'error' => 'Archive de sauvegarde refusée : ' . html_escape($this->unzip->error_string('', ' ')),
                    'erase_db' => 1
                );
                load_last_view('admin/restore_form', $error);
                return;
            }

            // $sqlfile = str_replace('.zip', '.sql', $orig_name);
            $sqlfiles = glob($upload_path . '*.sql');
            $sqlfile = $sqlfiles[0];
            $sql = file_get_contents($sqlfile);

            // remove the uncompressed file
            unlink($sqlfile);
            // remove the zip file
            $this->unlink_zip($filename);

            try {
                $data = array_merge($data,
                    $this->_importer_sauvegarde($sql, (bool) $erase_db));
            } catch (Throwable $e) {
                gvv_error("do_restore: échec de la restauration - " . $e->getMessage());
                $error = array(
                    'error' => 'La restauration a échoué : ' . html_escape($e->getMessage()) . ' Consultez les logs applicatifs pour le détail complet.',
                    'erase_db' => 1
                );
                load_last_view('admin/restore_form', $error);
                return;
            }

            load_last_view('admin/restore_success', $data);
        }
    }

    /**
     * Restaure les fichiers média
     */
    public function do_restore_media() {
        $this->load->helper('crypto');

        // Répertoire de travail vidé à la fin de la requête, quelle qu'en soit l'issue
        $this->load->library('restore_workdir');
        $upload_path = $this->restore_workdir->ouvrir();

        // upload archive
        $config['upload_path'] = $upload_path;
        $config['allowed_types'] = '*'; // Allow all file types initially, we'll validate manually
        $config['max_size'] = '0'; // No size limit initially, we'll check server limits
        $config['file_ext_tolower'] = FALSE; // Don't force lowercase extension checking
        $config['remove_spaces'] = FALSE; // Don't remove spaces from filenames
        $config['overwrite'] = TRUE; // Allow overwriting files

        $this->load->library('upload', $config);

        $merge_media = $this->input->post('merge_media');
        $passphrase = $this->input->post('passphrase');

        // Debug: Log what we receive
        gvv_info("Media restore - POST data: " . print_r($_POST, true));
        gvv_info("Media restore - FILES data: " . print_r($_FILES, true));
        
        // Debug: Log server upload limits
        $upload_max = ini_get('upload_max_filesize');
        $post_max = ini_get('post_max_size');
        $memory_limit = ini_get('memory_limit');
        $max_execution = ini_get('max_execution_time');
        gvv_info("Server limits - upload_max_filesize: $upload_max, post_max_size: $post_max, memory_limit: $memory_limit, max_execution_time: $max_execution");

        // Check if both POST and FILES are empty - this indicates the form submission was rejected due to size limits
        if (empty($_POST) && empty($_FILES)) {
            $uploads_path = rtrim(gvv_upload_path(), '/');
            $error = array(
                'error' => 'Le fichier sélectionné dépasse probablement la taille maximum autorisée par le serveur (' . $upload_max . ').<br>' .
                          'Limites actuelles du serveur:<br>' .
                          '- Taille maximum par fichier: ' . $upload_max . '<br>' .
                          '- Taille maximum des données POST: ' . $post_max . '<br><br>' .
                          '<strong>Solutions alternatives:</strong><br>' .
                          '1. Contacter l\'administrateur pour augmenter les limites du serveur<br>' .
                          '2. Utiliser un fichier plus petit<br>' .
                          '3. <strong>Extraction manuelle via SSH:</strong><br>' .
                          '<code>cd ' . $uploads_path . '<br>' .
                          'tar -xzf /chemin/vers/votre/fichier.tar.gz</code><br>' .
                          'Puis ajuster les permissions si nécessaire.',
                'merge_media' => 1
            );
            load_last_view('admin/restore_form', $error);
            return;
        }

        // Check if file was actually uploaded
        if (empty($_FILES['userfile']['name']) || $_FILES['userfile']['error'] != UPLOAD_ERR_OK) {
            $upload_error = '';
            if (!empty($_FILES['userfile']['error'])) {
                switch($_FILES['userfile']['error']) {
                    case UPLOAD_ERR_INI_SIZE:
                        $uploads_path = rtrim(gvv_upload_path(), '/');
                        $upload_error = 'Le fichier dépasse la taille maximum autorisée par le serveur (' . ini_get('upload_max_filesize') . ').<br>' .
                                       '<strong>Solution alternative:</strong> Extraction manuelle via SSH:<br>' .
                                       '<code>cd ' . $uploads_path . '<br>' .
                                       'tar -xzf /chemin/vers/votre/fichier.tar.gz</code>';
                        break;
                    case UPLOAD_ERR_FORM_SIZE:
                        $uploads_path = rtrim(gvv_upload_path(), '/');
                        $upload_error = 'Le fichier dépasse la taille maximum autorisée par le formulaire.<br>' .
                                       '<strong>Solution alternative:</strong> Extraction manuelle via SSH:<br>' .
                                       '<code>cd ' . $uploads_path . '<br>' .
                                       'tar -xzf /chemin/vers/votre/fichier.tar.gz</code>';
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $upload_error = 'Le fichier n\'a été que partiellement téléchargé.';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $upload_error = 'Aucun fichier n\'a été sélectionné.';
                        break;
                    case UPLOAD_ERR_NO_TMP_DIR:
                        $upload_error = 'Répertoire temporaire manquant sur le serveur.';
                        break;
                    case UPLOAD_ERR_CANT_WRITE:
                        $upload_error = 'Échec de l\'écriture du fichier sur le disque.';
                        break;
                    default:
                        $upload_error = 'Erreur inconnue lors du téléchargement.';
                }
            } else {
                $upload_error = 'Vous n\'avez pas sélectionné de fichier à envoyer.';
            }
            
            $error = array(
                'error' => $upload_error,
                'merge_media' => 1
            );
            load_last_view('admin/restore_form', $error);
            return;
        }

        if (! $this->upload->do_upload()) {
            $error = array(
                'error' => $this->upload->display_errors(),
                'merge_media' => 1
            );
            load_last_view('admin/restore_form', $error);
        } else {
            $data = $this->upload->data();
            $filename = $config['upload_path'] . $data['file_name'];

            // Check if file is encrypted and decrypt if necessary
            if (is_encrypted_backup($data['file_name'])) {
                gvv_info("do_restore_media: Encrypted backup detected: " . $data['file_name']);

                // Decrypt the file
                $decrypted_filename = $upload_path . get_decrypted_filename($data['file_name']);

                if (decrypt_file($filename, $decrypted_filename, $passphrase)) {
                    gvv_info("do_restore_media: Successfully decrypted to $decrypted_filename");

                    // Remove encrypted file and use decrypted one
                    unlink($filename);
                    $filename = $decrypted_filename;

                    // Update data with decrypted filename
                    $data['file_name'] = basename($decrypted_filename);
                    $data['orig_name'] = get_decrypted_filename($data['orig_name']);
                } else {
                    $error = array(
                        'error' => 'Erreur lors du déchiffrement de la sauvegarde des médias. Vérifiez la passphrase.',
                        'merge_media' => 1
                    );
                    load_last_view('admin/restore_form', $error);
                    return;
                }
            }

            // Custom validation: ensure we only accept archive files
            $file_ext = strtolower(pathinfo($data['orig_name'], PATHINFO_EXTENSION));
            $orig_name_lower = strtolower($data['orig_name']);

            // Check if it's a valid archive file
            $is_valid_archive = in_array($file_ext, ['tar', 'gz', 'tgz']) ||
                               strpos($orig_name_lower, '.tar.gz') !== false ||
                               strpos($orig_name_lower, '.tar') !== false;
            
            if (!$is_valid_archive) {
                // Remove uploaded file and show error
                unlink($filename);
                $error = array(
                    'error' => 'Seuls les fichiers d\'archive (.tar, .gz, .tgz, .tar.gz) sont autorisés pour la restauration des médias.',
                    'merge_media' => 1
                );
                load_last_view('admin/restore_form', $error);
                return;
            }
            
            // Handle different archive formats
            $file_ext = strtolower(pathinfo($data['orig_name'], PATHINFO_EXTENSION));
            $orig_name_lower = strtolower($data['orig_name']);
            
            if (in_array($file_ext, ['tar', 'gz', 'tgz']) || strpos($orig_name_lower, '.tar.gz') !== false) {
                $uploads_path = gvv_upload_path();

                // L'archive est validée avant que les fichiers en place ne soient supprimés
                $gzip = ($file_ext === 'tgz') || ($file_ext === 'gz' && strpos($orig_name_lower, '.tar.gz') !== false);
                $invalid = Restore_workdir::valider_tar($filename, $gzip);
                if ($invalid !== null) {
                    $error = array('error' => 'Archive de fichiers refusée : ' . html_escape($invalid), 'merge_media' => 1);
                    load_last_view('admin/restore_form', $error);
                    return;
                }

                $backup_existing = null;
                if (!$merge_media) {
                    // Sans fusion : copie de sécurité des fichiers en place,
                    // dans le répertoire des sauvegardes, puis vidage. La
                    // copie est supprimée si la restauration réussit.
                    $backup_existing = gvv_backup_path() . 'uploads_backup_' . date('Y_m_d_H_i_s');
                    // Copie accessible au groupe du serveur web : l'opérateur
                    // doit pouvoir la supprimer quand elle est conservée.
                    $command_backup = "cp -r " . escapeshellarg(rtrim($uploads_path, '/')) . " " . escapeshellarg($backup_existing)
                        . " && chmod -R g+rwX " . escapeshellarg($backup_existing);
                    exec($command_backup . ' 2>&1', $backup_output, $backup_return);
                    if ($backup_return !== 0) {
                        // Sans copie, on ne remplace rien : les fichiers en place restent intacts
                        gvv_error("Media restore: backup copy failed ($backup_return): " . implode("\n", $backup_output));
                        if (is_dir($backup_existing)) {
                            $this->remove_directory($backup_existing);
                        }
                        $error = array(
                            'error' => 'Restauration des médias annulée : la copie de sécurité des fichiers en place a échoué '
                                . '(espace disque ou droits sur ' . html_escape(gvv_backup_path()) . '). '
                                . 'Aucun fichier n\'a été modifié.'
                                . (empty($backup_output) ? '' : '<br>Détails : ' . html_escape(implode(' ', $backup_output))),
                            'merge_media' => 1
                        );
                        load_last_view('admin/restore_form', $error);
                        return;
                    }
                    $this->_empty_uploads(rtrim($uploads_path, '/'));
                }

                // Get absolute paths
                $abs_uploads_path = realpath($uploads_path);
                $abs_filename = realpath($filename);
                
                if (!$abs_uploads_path || !$abs_filename) {
                    show_error('Erreur lors de la résolution des chemins pour la restauration');
                    return;
                }
                
                // Extract archive with multiple fallback methods
                $success = false;
                $extraction_method = '';
                
                // Method 1: Try with full path to tar
                if (!$success) {
                    $tar_path = '/usr/bin/tar';
                    if (file_exists($tar_path)) {
                        if ($file_ext === 'gz' && strpos($orig_name_lower, '.tar.gz') !== false) {
                            $options = "-xzf";
                        } else if ($file_ext === 'tgz') {
                            $options = "-xzf";
                        } else {
                            $options = "-xf";
                        }
                        $command = "cd " . escapeshellarg($abs_uploads_path) . " && " 
                        . $tar_path . " --overwrite --no-same-owner --no-same-permissions --no-overwrite-dir $options " . escapeshellarg($abs_filename) . " 2>&1";

                        gvv_info("Method 1 - Full path tar command: " . $command);
                        exec($command, $output, $return_code);
                        gvv_info("Method 1 - Return code: " . $return_code . ", Output: " . implode("\n", $output));
                        
                        if ($return_code === 0) {
                            $success = true;
                            $extraction_method = 'full_path_tar';
                        }
                    }
                }
                
                // Method 2: Try without cd, using absolute paths
                if (!$success) {
                    if ($file_ext === 'gz' && strpos($orig_name_lower, '.tar.gz') !== false) {
                        $command = "tar --no-same-owner --no-same-permissions --no-overwrite-dir -xzf " . escapeshellarg($abs_filename) . " -C " . escapeshellarg($abs_uploads_path) . " 2>&1";
                    } else if ($file_ext === 'tgz') {
                        $command = "tar --no-same-owner --no-same-permissions --no-overwrite-dir -xzf " . escapeshellarg($abs_filename) . " -C " . escapeshellarg($abs_uploads_path) . " 2>&1";
                    } else {
                        $command = "tar --no-same-owner --no-same-permissions --no-overwrite-dir -xf " . escapeshellarg($abs_filename) . " -C " . escapeshellarg($abs_uploads_path) . " 2>&1";
                    }
                    
                    gvv_info("Method 2 - Direct extraction command: " . $command);
                    exec($command, $output2, $return_code2);
                    gvv_info("Method 2 - Return code: " . $return_code2 . ", Output: " . implode("\n", $output2));
                    
                    if ($return_code2 === 0) {
                        $success = true;
                        $extraction_method = 'direct_tar';
                        $return_code = $return_code2;
                        $output = $output2;
                    }
                }
                
                // Method 3: Try PharData (PHP built-in)
                if (!$success && (strpos($orig_name_lower, '.tar.gz') !== false || $file_ext === 'tgz')) {
                    gvv_info("Method 3 - Trying PharData extraction");
                    try {
                        $phar = new PharData($abs_filename);
                        $phar->extractTo($abs_uploads_path, null, true);
                        $success = true;
                        $extraction_method = 'phardata';
                        $return_code = 0;
                        gvv_info("Method 3 - PharData extraction successful");
                    } catch (Exception $e) {
                        gvv_error("Method 3 - PharData extraction failed: " . $e->getMessage());
                    }
                }
                
                gvv_info("Extraction result - Success: " . ($success ? 'YES' : 'NO') . ", Method: " . $extraction_method);
                
                // Clean up
                // unlink($filename);
                
                if ($success) {
                    if ($backup_existing !== null && is_dir($backup_existing)) {
                        $this->remove_directory($backup_existing);
                    }
                    $data['file_name'] = $data['orig_name'];
                    $data['restore_type'] = 'media';
                    $data['extraction_method'] = $extraction_method;
                    gvv_info("Media restoration successful using method: " . $extraction_method);
                    load_last_view('admin/restore_success', $data);
                } else {
                    $error_message = 'Erreur lors de la restauration des médias. ';
                    if (isset($return_code)) {
                        $error_message .= 'Code de retour: ' . $return_code . '. ';
                    }
                    if (!empty($output)) {
                        $error_message .= 'Détails: ' . implode("\n", $output);
                    }
                    if ($backup_existing !== null && is_dir($backup_existing)) {
                        $error_message .= ' Les fichiers en place avant la restauration sont conservés dans '
                            . html_escape($backup_existing) . '.';
                    }
                    gvv_error("Media restoration failed: " . $error_message);
                    show_error($error_message);
                }
            } else {
                show_error('Format de fichier non supporté pour la restauration des médias. Formats acceptés: .tar.gz, .tgz, .tar');
            }
        }
    }

    /**
     * Vide la racine des fichiers déposés, sauf le répertoire de travail de
     * la restauration.
     *
     * @param string $uploads_root chemin absolu, sans « / » final
     */
    private function _empty_uploads($uploads_root) {
        foreach (glob($uploads_root . '/*') as $existing_file) {
            if (basename($existing_file) === Restore_workdir::NOM) {
                continue;
            }
            if (is_dir($existing_file) && !is_link($existing_file)) {
                $this->remove_directory($existing_file);
            } else {
                unlink($existing_file);
            }
        }
    }

    /**
     * Helper method to remove a directory recursively
     */
    private function remove_directory($dir) {
        if (!is_dir($dir)) {
            return false;
        }
        
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            // Un lien est supprimé, jamais suivi : son contenu peut être hors de uploads/
            if (is_dir($path) && !is_link($path)) {
                $this->remove_directory($path);
            } else {
                unlink($path);
            }
        }
        return rmdir($dir);
    }

    /**
     * Restauration de la base de données
     *
     * A completer. Peut-etre vaudrait-il mieux ne pas supporter
     * cela. C'est surement une faille de sécurité potentielle ???
     */
    /**
     * Admin page - DEPRECATED
     * This page has been removed. Development and test features are now available
     * in the "Développement & Tests" section of the welcome dashboard.
     * 
     * @deprecated Use welcome/index instead
     */
    public function page() {
        // Redirect to welcome dashboard instead
        redirect('welcome');
    }

    /**
     * Liste les fichiers du répertoire des journaux
     */
    public function logs() {
        $log_dir = gvv_log_path();
        $log_files = [];

        if (is_dir($log_dir)) {
            foreach (scandir($log_dir) as $filename) {
                $filepath = $log_dir . $filename;
                if ($filename === '.' || $filename === '..' || !is_file($filepath)) {
                    continue;
                }
                $log_files[] = [
                    'name'     => $filename,
                    'size'     => filesize($filepath),
                    'modified' => filemtime($filepath),
                ];
            }
            usort($log_files, function($a, $b) {
                return $b['modified'] - $a['modified'];
            });
        }

        $data['log_files'] = $log_files;
        load_last_view('admin/logs', $data);
    }

    /**
     * Affiche le contenu d'un fichier de log dans le visualiseur.
     *
     * @param string $filename Nom du fichier (ex: log-2026-04-03.php)
     */
    public function view_log($filename = '') {
        if (empty($filename)) {
            show_error('Nom de fichier manquant', 400);
            return;
        }

        if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            show_error('Nom de fichier invalide', 403);
            return;
        }

        $filepath = gvv_log_path($filename);

        if (!file_exists($filepath)) {
            show_error('Fichier introuvable', 404);
            return;
        }

        $filesize = filesize($filepath);
        $max_size = 5 * 1024 * 1024; // 5 Mo

        $data['filename'] = $filename;
        $data['filesize'] = $filesize;
        $data['too_large'] = $filesize > $max_size;
        $data['content']  = $data['too_large'] ? '' : file_get_contents($filepath);

        load_last_view('admin/view_log', $data);
    }

    /**
     * Télécharge un fichier de log.
     * Valide le nom pour prévenir toute traversée de répertoire.
     *
     * @param string $filename Nom du fichier (ex: log-2026-04-03.php)
     */
    public function download_log($filename = '') {
        if (empty($filename)) {
            show_error('Nom de fichier manquant', 400);
            return;
        }

        // Sécurité : interdit tout traversal de répertoire
        if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            show_error('Nom de fichier invalide', 403);
            return;
        }

        $this->load->library('file_response');
        if (!$this->file_response->send('logs', $filename, array('inline' => false))) {
            show_error('Fichier introuvable', 404);
            return;
        }
        exit;
    }

    /**
     * Just display phpinfo
     */
    public function info() {
        echo phpinfo();
    }


    /**
     * Analyse la structure de la base de données
     */
    function metadata() {
        $this->load->library('gvvmetadata');
        $this->gvvmetadata->dump();
    }

    /**
     * Transliterate accented characters to ASCII equivalents
     * @param string $text
     * @return string
     */
    private function transliterate_to_ascii($text) {
        // Define character mappings
        $transliterations = array(
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'ç' => 'c', 'ñ' => 'n',
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ý' => 'Y', 'Ÿ' => 'Y',
            'Ç' => 'C', 'Ñ' => 'N'
        );
        
        // Apply transliterations
        $result = strtr($text, $transliterations);
        
        // Remove any remaining non-ASCII characters and replace with underscore
        $result = preg_replace('/[^\x20-\x7E]/', '_', $result);
        
        // Clean up quotes and control characters
        $result = preg_replace('/[\'\"\x00-\x1F\x7F-\x9F]+/', '_', $result);
        // Replace any remaining non-alphanumeric character (hyphens, dots, etc.) with underscore
        $result = preg_replace('/[^a-zA-Z0-9_]/', '_', $result);
        $result = preg_replace('/_+/', '_', $result);
        $result = trim($result, '_');

        return $result;
    }

    /**
     * Anonymize all data - calls all anonymization routines
     * Only callable by authorized user (fpeignot)
     *
     * @param bool $with_number If true, use numbered anonymization (fast), otherwise use natural data (default)
     * @return void
     */
    public function anonymize_all_data() {
        // Outil d'installation : administrateur d'une instance indépendante (EF16)
        if (!outils_installation_accessibles()) {
            show_error("Cette fonction est réservée à l'administrateur d'une installation indépendante", 403, 'Accès refusé');
            return;
        }

        // Check if numbered mode is requested via GET parameter
        $with_number = $this->input->get('with_number') == '1';

        $results = array();
        $total_updated = 0;
        $all_errors = array();

        // Call backend/users anonymization
        log_message('info', 'Starting global anonymization process');

        // Anonymize ecritures BEFORE membres (needs real names to detect them in descriptions)
        log_message('info', 'Anonymizing ecritures data');
        $ecritures_updated = $this->_anonymize_ecritures($with_number);
        $results['ecritures'] = array(
            'routine' => 'Accounting entries anonymization',
            'updated' => $ecritures_updated,
            'total' => $ecritures_updated
        );
        $total_updated += $ecritures_updated;

        // Anonymize membres (extracted from membre/anonymize_all)
        log_message('info', 'Anonymizing membres data');
        $membres_updated = $this->_anonymize_membres($with_number);
        $results['membres'] = array(
            'routine' => 'Members data anonymization',
            'updated' => $membres_updated,
            'total' => $membres_updated
        );
        $total_updated += $membres_updated;

        // Anonymize users emails
        $users_updated = $this->_anonymize_users();
        $results['users'] = array(
            'routine' => 'Users email anonymization',
            'updated' => $users_updated,
            'total' => $users_updated
        );
        $total_updated += $users_updated;

        // Anonymize vols_decouverte (extracted from vols_decouverte/anonymize_all)
        log_message('info', 'Anonymizing discovery flights data');
        $vd_updated = $this->_anonymize_vols_decouverte($with_number);
        $results['vols_decouverte'] = array(
            'routine' => 'Discovery flights anonymization',
            'updated' => $vd_updated,
            'total' => $vd_updated
        );
        $total_updated += $vd_updated;

        log_message('info', "Global anonymization completed: $total_updated records updated");

        // Prepare view data
        $data = array(
            'title' => 'Anonymisation globale des données',
            'results' => $results,
            'total_updated' => $total_updated,
            'errors' => $all_errors,
            'message' => "Anonymisation globale terminée: $total_updated enregistrements mis à jour"
        );

        // Load view to display results
        load_last_view('admin/anonymization_results', $data);
    }

    /**
     * Helper method to anonymize users emails
     * Synchronizes user emails with corresponding membre emails
     *
     * @return int Number of records updated
     */
    private function _anonymize_users() {
        $users = $this->db->get('users')->result_array();
        $count = 0;

        foreach ($users as $user) {
            // Find corresponding membre by username (users.username = membres.mlogin)
            $membre = $this->db->where('mlogin', $user['username'])->get('membres')->row_array();

            $new_email = '';
            if ($membre && !empty($membre['memail'])) {
                // Use membre email if available
                $new_email = $membre['memail'];
            } else {
                // Generate random email if no membre or no email
                $random_string = substr(md5(uniqid($user['username'], true)), 0, 10);
                $new_email = $user['username'] . '_' . $random_string . '@example.com';
                log_message('info', "Anonymization: Generated random email for user {$user['username']}: {$new_email}");
            }

            // Update user email
            $this->db->where('id', $user['id']);
            $this->db->update('users', array('email' => $new_email));
            $count++;
            log_message('debug', "Anonymization: Updated user {$user['username']} email to {$new_email}");
        }

        return $count;
    }

    /**
     * Helper method to anonymize membres data
     * Simplified version of membre/anonymize_all logic
     *
     * @param bool $with_number If true, use numbered data, otherwise use natural-looking data
     * @return int Number of records updated
     */
    private function _anonymize_membres($with_number = false) {
        $this->load->model('membres_model');
        $this->load->model('comptes_model');

        // Natural data lists for realistic anonymization (expanded to 300 surnames for maximum variety)
        $noms = array(
            'Dupont', 'Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand', 'Leroy',
            'Moreau', 'Simon', 'Laurent', 'Lefebvre', 'Michel', 'Garcia', 'David', 'Bertrand', 'Roux', 'Vincent',
            'Fournier', 'Morel', 'Girard', 'Andre', 'Lefevre', 'Mercier', 'Dupuis', 'Lambert', 'Bonnet', 'Francois',
            'Martinez', 'Legrand', 'Garnier', 'Faure', 'Rousseau', 'Blanc', 'Guerin', 'Muller', 'Henry', 'Roussel',
            'Nicolas', 'Perrin', 'Morin', 'Mathieu', 'Clement', 'Gauthier', 'Dumont', 'Lopez', 'Fontaine', 'Chevalier',
            'Robin', 'Masson', 'Sanchez', 'Gerard', 'Nguyen', 'Boyer', 'Denis', 'Lemaire', 'Duval', 'Joly',
            'Gautier', 'Roger', 'Roche', 'Roy', 'Noel', 'Meyer', 'Lucas', 'Meunier', 'Jean', 'Perez',
            'Marchand', 'Dufour', 'Blanchard', 'Marie', 'Barbier', 'Brun', 'Dumas', 'Brunet', 'Schmitt', 'Leroux',
            'Colin', 'Fernandez', 'Renard', 'Arnaud', 'Rolland', 'Caron', 'Giraud', 'Lacroix', 'Riviere', 'Benoit',
            'Leclerc', 'Payet', 'Olivier', 'Guillot', 'Bourgeois', 'Hubert', 'Berger', 'Carpentier', 'Vasseur', 'Louis',
            'Menard', 'Rey', 'Picard', 'Leclercq', 'Gaillard', 'Philippe', 'Le Gall', 'Paris', 'Girard', 'Barre',
            'Pierre', 'Renaud', 'Aubert', 'Schneider', 'Bertrand', 'Fabre', 'Vidal', 'Moulin', 'Delaunay', 'Breton',
            'Maillard', 'Lemoine', 'Remy', 'Marchal', 'Roussel', 'Dumont', 'Carre', 'Voisin', 'Pelletier', 'Cohen',
            'Lecomte', 'Fleury', 'Gros', 'Collet', 'Pages', 'Godard', 'Langlois', 'Gay', 'Charpentier', 'Boulanger',
            'Prevost', 'Perrot', 'Bailly', 'Lejeune', 'Etienne', 'Weber', 'Reynaud', 'Lefebvre', 'Baron', 'Roux',
            'Legrand', 'Rossi', 'Guillaume', 'Nguyen', 'Da Silva', 'Santos', 'Fernandes', 'Rodrigues', 'Pereira', 'Alves',
            'Ribeiro', 'Carvalho', 'Gomes', 'Martins', 'Ferreira', 'Costa', 'Oliveira', 'Souza', 'Lima', 'Silva',
            'Deschamps', 'Charrier', 'Marechal', 'Jacob', 'Leveque', 'Poirier', 'Boucher', 'Chevallier', 'Germain', 'Lebrun',
            'Levy', 'Besnard', 'Pasquier', 'Georges', 'Adam', 'Mallet', 'Guibert', 'Tanguy', 'Guyot', 'Marty',
            'Fischer', 'Toussaint', 'Rousseau', 'Bertin', 'Grondin', 'Monnier', 'Collin', 'Courtois', 'Maury', 'Klein',
            'Lefort', 'Launay', 'Jacquet', 'Coulon', 'Humbert', 'Tessier', 'Reynaud', 'Wagner', 'Dijoux', 'Hoarau',
            'Olivier', 'Aubry', 'Pruvost', 'Lacombe', 'Poulain', 'Bigot', 'Dupuis', 'Collet', 'Maillard', 'Salmon',
            'Bouvier', 'Bouchet', 'Lombard', 'Marques', 'Neveu', 'Gilbert', 'Leduc', 'Remy', 'Bonnet', 'Marin',
            'Germain', 'Lopes', 'Delorme', 'Texier', 'Leblanc', 'Carlier', 'Royer', 'Antoine', 'Barthelemy', 'Dos Santos',
            'Guillou', 'Berthier', 'Millet', 'Benard', 'Morvan', 'Charles', 'Lelievre', 'Mahe', 'Mounier', 'Vaillant',
            'Tessier', 'Alonso', 'Laroche', 'Guilbert', 'Picard', 'Leroux', 'Valentin', 'Lebreton', 'Bruneau', 'Cousin',
            'Guilloux', 'Masse', 'Boulay', 'Parent', 'Gregoire', 'Laine', 'Alexandre', 'Bernier', 'Lebeau', 'Cordier',
            'Hamon', 'Barriere', 'Raymond', 'Barbier', 'Bonneau', 'Leroy', 'Blondel', 'Buisson', 'Lejeune', 'Vallet',
            'Meunier', 'Letellier', 'Jacques', 'Martineau', 'Bonnin', 'Guillon', 'Guerin', 'Camus', 'Pichon', 'Reynaud',
            'Coste', 'Leclerc', 'Godard', 'Colas', 'Pons', 'Charron', 'Rocher', 'Boutin', 'Gay', 'Vallet'
        );
        $prenoms = array(
            'Jean', 'Marie', 'Pierre', 'Michel', 'Andre', 'Philippe', 'Alain', 'Jacques', 'Bernard', 'Christophe',
            'Claude', 'Patrick', 'Francois', 'Daniel', 'Marc', 'Paul', 'Nicolas', 'Laurent', 'Thierry', 'Christian',
            'Olivier', 'Sebastien', 'Eric', 'Pascal', 'Antoine', 'Vincent', 'Julien', 'David', 'Alexandre', 'Stephane',
            'Gerard', 'Frederic', 'Guillaume', 'Rene', 'Henri', 'Bruno', 'Denis', 'Didier', 'Yves', 'Serge',
            'Matthieu', 'Fabrice', 'Benoit', 'Charles', 'Jerome', 'Franck', 'Thomas', 'Dominique', 'Emmanuel', 'Gilles',
            'Ludovic', 'Maxime', 'Cedric', 'Benjamin', 'Lucas', 'Sylvain', 'Damien', 'Arnaud', 'Valentin', 'Hugo',
            'Louis', 'Arthur', 'Gabriel', 'Jules', 'Raphael', 'Felix', 'Oscar', 'Simon', 'Baptiste', 'Nathan',
            'Fabien', 'Xavier', 'Loic', 'Florian', 'Quentin', 'Clement', 'Alexis', 'Kevin', 'Jeremy', 'Jonathan',
            'Romain', 'Adrien', 'Mickael', 'Anthony', 'Cyril', 'Nicolas', 'Samuel', 'Mathieu', 'Vincent', 'Yannick',
            'Christophe', 'Laurent', 'Sebastien', 'Olivier', 'Julien', 'Cedric', 'Gregory', 'Francois', 'Pierre', 'Marc'
        );
        $rues = array(
            'de la République', 'Victor Hugo', 'de la Liberté', 'Jean Jaurès', 'du Général de Gaulle', 'de la Gare',
            'du 8 Mai 1945', 'des Écoles', 'de l\'Église', 'du Stade', 'de la Poste', 'des Tilleuls', 'du Moulin',
            'de la Mairie', 'du Commerce', 'de la Paix', 'Pasteur', 'Gambetta', 'Carnot', 'du 11 Novembre',
            'Nationale', 'de Verdun', 'de la Fontaine', 'des Lilas', 'du Maréchal Foch', 'de la Résistance', 'Foch',
            'des Roses', 'du Château', 'de Paris', 'de Lyon', 'Aristide Briand', 'Jules Ferry', 'Georges Clemenceau',
            'de Strasbourg', 'de Bretagne', 'du Pont', 'de la Plage', 'de la Mer', 'du Port', 'de la Vallée',
            'de la Montagne', 'du Général Leclerc', 'Maréchal Joffre', 'du Docteur Schweitzer', 'de la Forêt',
            'des Champs', 'des Prés', 'des Vignes', 'du Parc', 'des Jardins', 'de la Source', 'du Ruisseau',
            'Saint-Martin', 'Sainte-Anne', 'Saint-Jacques', 'Notre-Dame', 'de la Croix', 'du Calvaire', 'de l\'Abbaye',
            'des Artisans', 'des Commerçants', 'de l\'Industrie', 'du Travail', 'de la Fraternité', 'de l\'Égalité',
            'Lafayette', 'Mirabeau', 'Danton', 'Robespierre', 'Molière', 'Racine', 'Corneille', 'Voltaire', 'Rousseau',
            'Diderot', 'Montesquieu', 'Balzac', 'Zola', 'Flaubert', 'Maupassant', 'Baudelaire', 'Verlaine', 'Rimbaud',
            'des Acacias', 'des Érables', 'des Chênes', 'des Platanes', 'des Peupliers', 'des Saules', 'des Ormes',
            'du Marché', 'de la Halle', 'de la Place', 'du Centre', 'Principale', 'de la Fontaine', 'du Lavoir'
        );
        $villes = array(
            'Paris', 'Lyon', 'Marseille', 'Toulouse', 'Nice', 'Nantes', 'Strasbourg', 'Montpellier', 'Bordeaux', 'Lille',
            'Rennes', 'Reims', 'Le Havre', 'Saint-Étienne', 'Toulon', 'Grenoble', 'Dijon', 'Angers', 'Nîmes', 'Villeurbanne',
            'Saint-Denis', 'Le Mans', 'Aix-en-Provence', 'Clermont-Ferrand', 'Brest', 'Tours', 'Amiens', 'Limoges', 'Annecy',
            'Perpignan', 'Boulogne-Billancourt', 'Metz', 'Besançon', 'Orléans', 'Mulhouse', 'Rouen', 'Saint-Paul', 'Caen',
            'Argenteuil', 'Montreuil', 'Nancy', 'Roubaix', 'Tourcoing', 'Nanterre', 'Vitry-sur-Seine', 'Avignon', 'Créteil',
            'Poitiers', 'Dunkerque', 'Aubervilliers', 'Asnières-sur-Seine', 'Courbevoie', 'Versailles', 'Colombes', 'Aulnay-sous-Bois',
            'Saint-Pierre', 'Rueil-Malmaison', 'Pau', 'Champigny-sur-Marne', 'Antibes', 'La Rochelle', 'Cannes', 'Calais',
            'Béziers', 'Colmar', 'Bourges', 'Saint-Nazaire', 'Valence', 'Ajaccio', 'Issy-les-Moulineaux', 'Levallois-Perret',
            'Quimper', 'Troyes', 'Neuilly-sur-Seine', 'Antony', 'Sarcelles', 'Cergy', 'Niort', 'Chambéry', 'Lorient',
            'Saint-Quentin', 'Beauvais', 'Ivry-sur-Seine', 'Clichy', 'Cholet', 'Montauban', 'Laval', 'Pantin', 'Épinay-sur-Seine',
            'Maisons-Alfort', 'Châteauroux', 'Chelles', 'Évry', 'Sartrouville', 'Hyères', 'Fontenay-sous-Bois', 'Arles', 'La Seyne-sur-Mer',
            'Bayonne', 'Drancy', 'Sevran', 'Albi', 'Vincennes', 'Charleville-Mézières', 'Saint-Malo', 'Corbeil-Essonnes'
        );

        // Get all members with their trigramme
        $membres = $this->db->select('mlogin, trigramme')->from('membres')->get()->result_array();
        $count = 0;

        foreach ($membres as $membre) {
            $mlogin = $membre['mlogin'];
            $has_trigramme = !empty($membre['trigramme']);

            if ($with_number) {
                // Numbered mode (fast)
                $nom = 'Nom' . mt_rand(1000, 9999);
                $prenom = 'Prenom' . mt_rand(1000, 9999);

                $random_data = array(
                    'mnom' => $nom,
                    'mprenom' => $prenom,
                    'memail' => 'membre' . mt_rand(1000, 9999) . '@example.com',
                    'madresse' => mt_rand(1, 999) . ' Rue Test',
                    'ville' => 'Ville' . mt_rand(100, 999),
                    'cp' => mt_rand(10000, 99999),
                    'mtelf' => '0612345' . sprintf('%03d', mt_rand(0, 999)),
                    'mtelm' => '0698765' . sprintf('%03d', mt_rand(0, 999))
                );
            } else {
                // Natural mode (realistic)
                $nom = $noms[array_rand($noms)];
                $prenom = $prenoms[array_rand($prenoms)];
                $rue = $rues[array_rand($rues)];
                $ville = $villes[array_rand($villes)];

                $random_data = array(
                    'mnom' => $nom,
                    'mprenom' => $prenom,
                    'memail' => strtolower($prenom . '.' . $nom) . mt_rand(1, 99) . '@example.com',
                    'madresse' => mt_rand(1, 150) . ' rue ' . $rue,
                    'ville' => $ville,
                    'cp' => mt_rand(10000, 99999),
                    'mtelf' => '01' . sprintf('%02d', mt_rand(20, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)),
                    'mtelm' => '06' . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99))
                );
            }

            // Generate trigramme from anonymized name if member had one
            if ($has_trigramme) {
                // Generate trigramme: First letter of prenom + first two letters of nom (uppercase)
                $trigramme = strtoupper(substr($prenom, 0, 1) . substr($nom, 0, 2));
                $random_data['trigramme'] = $trigramme;
            }

            // Update membre using direct DB update
            $this->db->where('mlogin', $mlogin);
            $this->db->update('membres', $random_data);

            // Update compte if membre has one (pilote column links to membres.mlogin)
            $this->db->where('pilote', $mlogin);
            $this->db->update('comptes', array(
                'nom' => $random_data['mnom'] . ' ' . $random_data['mprenom']
            ));

            $count++;
        }

        return $count;
    }

    /**
     * Helper method to anonymize vols_decouverte data
     * Simplified version of vols_decouverte/anonymize_all logic
     *
     * @param bool $with_number If true, use numbered data, otherwise use natural-looking data
     * @return int Number of records updated
     */
    private function _anonymize_vols_decouverte($with_number = false) {
        $this->load->model('vols_decouverte_model');

        // Natural data lists for realistic anonymization (expanded to 300 surnames for maximum variety)
        $noms = array(
            'Dupont', 'Martin', 'Bernard', 'Dubois', 'Thomas', 'Robert', 'Richard', 'Petit', 'Durand', 'Leroy',
            'Moreau', 'Simon', 'Laurent', 'Lefebvre', 'Michel', 'Garcia', 'David', 'Bertrand', 'Roux', 'Vincent',
            'Fournier', 'Morel', 'Girard', 'Andre', 'Lefevre', 'Mercier', 'Dupuis', 'Lambert', 'Bonnet', 'Francois',
            'Martinez', 'Legrand', 'Garnier', 'Faure', 'Rousseau', 'Blanc', 'Guerin', 'Muller', 'Henry', 'Roussel',
            'Nicolas', 'Perrin', 'Morin', 'Mathieu', 'Clement', 'Gauthier', 'Dumont', 'Lopez', 'Fontaine', 'Chevalier',
            'Robin', 'Masson', 'Sanchez', 'Gerard', 'Nguyen', 'Boyer', 'Denis', 'Lemaire', 'Duval', 'Joly',
            'Gautier', 'Roger', 'Roche', 'Roy', 'Noel', 'Meyer', 'Lucas', 'Meunier', 'Jean', 'Perez',
            'Marchand', 'Dufour', 'Blanchard', 'Marie', 'Barbier', 'Brun', 'Dumas', 'Brunet', 'Schmitt', 'Leroux',
            'Colin', 'Fernandez', 'Renard', 'Arnaud', 'Rolland', 'Caron', 'Giraud', 'Lacroix', 'Riviere', 'Benoit',
            'Leclerc', 'Payet', 'Olivier', 'Guillot', 'Bourgeois', 'Hubert', 'Berger', 'Carpentier', 'Vasseur', 'Louis',
            'Menard', 'Rey', 'Picard', 'Leclercq', 'Gaillard', 'Philippe', 'Le Gall', 'Paris', 'Girard', 'Barre',
            'Pierre', 'Renaud', 'Aubert', 'Schneider', 'Bertrand', 'Fabre', 'Vidal', 'Moulin', 'Delaunay', 'Breton',
            'Maillard', 'Lemoine', 'Remy', 'Marchal', 'Roussel', 'Dumont', 'Carre', 'Voisin', 'Pelletier', 'Cohen',
            'Lecomte', 'Fleury', 'Gros', 'Collet', 'Pages', 'Godard', 'Langlois', 'Gay', 'Charpentier', 'Boulanger',
            'Prevost', 'Perrot', 'Bailly', 'Lejeune', 'Etienne', 'Weber', 'Reynaud', 'Lefebvre', 'Baron', 'Roux',
            'Legrand', 'Rossi', 'Guillaume', 'Nguyen', 'Da Silva', 'Santos', 'Fernandes', 'Rodrigues', 'Pereira', 'Alves',
            'Ribeiro', 'Carvalho', 'Gomes', 'Martins', 'Ferreira', 'Costa', 'Oliveira', 'Souza', 'Lima', 'Silva',
            'Deschamps', 'Charrier', 'Marechal', 'Jacob', 'Leveque', 'Poirier', 'Boucher', 'Chevallier', 'Germain', 'Lebrun',
            'Levy', 'Besnard', 'Pasquier', 'Georges', 'Adam', 'Mallet', 'Guibert', 'Tanguy', 'Guyot', 'Marty',
            'Fischer', 'Toussaint', 'Rousseau', 'Bertin', 'Grondin', 'Monnier', 'Collin', 'Courtois', 'Maury', 'Klein',
            'Lefort', 'Launay', 'Jacquet', 'Coulon', 'Humbert', 'Tessier', 'Reynaud', 'Wagner', 'Dijoux', 'Hoarau',
            'Olivier', 'Aubry', 'Pruvost', 'Lacombe', 'Poulain', 'Bigot', 'Dupuis', 'Collet', 'Maillard', 'Salmon',
            'Bouvier', 'Bouchet', 'Lombard', 'Marques', 'Neveu', 'Gilbert', 'Leduc', 'Remy', 'Bonnet', 'Marin',
            'Germain', 'Lopes', 'Delorme', 'Texier', 'Leblanc', 'Carlier', 'Royer', 'Antoine', 'Barthelemy', 'Dos Santos',
            'Guillou', 'Berthier', 'Millet', 'Benard', 'Morvan', 'Charles', 'Lelievre', 'Mahe', 'Mounier', 'Vaillant',
            'Tessier', 'Alonso', 'Laroche', 'Guilbert', 'Picard', 'Leroux', 'Valentin', 'Lebreton', 'Bruneau', 'Cousin',
            'Guilloux', 'Masse', 'Boulay', 'Parent', 'Gregoire', 'Laine', 'Alexandre', 'Bernier', 'Lebeau', 'Cordier',
            'Hamon', 'Barriere', 'Raymond', 'Barbier', 'Bonneau', 'Leroy', 'Blondel', 'Buisson', 'Lejeune', 'Vallet',
            'Meunier', 'Letellier', 'Jacques', 'Martineau', 'Bonnin', 'Guillon', 'Guerin', 'Camus', 'Pichon', 'Reynaud',
            'Coste', 'Leclerc', 'Godard', 'Colas', 'Pons', 'Charron', 'Rocher', 'Boutin', 'Gay', 'Vallet'
        );
        $prenoms = array(
            'Jean', 'Marie', 'Pierre', 'Michel', 'Andre', 'Philippe', 'Alain', 'Jacques', 'Bernard', 'Christophe',
            'Claude', 'Patrick', 'Francois', 'Daniel', 'Marc', 'Paul', 'Nicolas', 'Laurent', 'Thierry', 'Christian',
            'Olivier', 'Sebastien', 'Eric', 'Pascal', 'Antoine', 'Vincent', 'Julien', 'David', 'Alexandre', 'Stephane',
            'Gerard', 'Frederic', 'Guillaume', 'Rene', 'Henri', 'Bruno', 'Denis', 'Didier', 'Yves', 'Serge',
            'Matthieu', 'Fabrice', 'Benoit', 'Charles', 'Jerome', 'Franck', 'Thomas', 'Dominique', 'Emmanuel', 'Gilles',
            'Ludovic', 'Maxime', 'Cedric', 'Benjamin', 'Lucas', 'Sylvain', 'Damien', 'Arnaud', 'Valentin', 'Hugo',
            'Louis', 'Arthur', 'Gabriel', 'Jules', 'Raphael', 'Felix', 'Oscar', 'Simon', 'Baptiste', 'Nathan',
            'Fabien', 'Xavier', 'Loic', 'Florian', 'Quentin', 'Clement', 'Alexis', 'Kevin', 'Jeremy', 'Jonathan',
            'Romain', 'Adrien', 'Mickael', 'Anthony', 'Cyril', 'Nicolas', 'Samuel', 'Mathieu', 'Vincent', 'Yannick',
            'Christophe', 'Laurent', 'Sebastien', 'Olivier', 'Julien', 'Cedric', 'Gregory', 'Francois', 'Pierre', 'Marc'
        );

        // Get all discovery flights
        $vols = $this->db->select('id')->from('vols_decouverte')->get()->result_array();
        $count = 0;

        foreach ($vols as $row) {
            $id = $row['id'];

            if ($with_number) {
                // Numbered mode (fast)
                $random_data = array(
                    'beneficiaire' => 'Nom' . mt_rand(1000, 9999),
                    'de_la_part' => 'DeLaPart' . mt_rand(1000, 9999),
                    'beneficiaire_email' => 'vol' . mt_rand(1000, 9999) . '@example.com',
                    'beneficiaire_tel' => '0612345' . sprintf('%03d', mt_rand(0, 999)),
                    'urgence' => 'Contact' . mt_rand(1000, 9999) . ' - 0698765' . sprintf('%03d', mt_rand(0, 999))
                );
            } else {
                // Natural mode (realistic)
                $nom = $noms[array_rand($noms)];
                $prenom = $prenoms[array_rand($prenoms)];
                $nom_donneur = $noms[array_rand($noms)];
                $prenom_donneur = $prenoms[array_rand($prenoms)];

                $random_data = array(
                    'beneficiaire' => $prenom . ' ' . $nom,
                    'de_la_part' => $prenom_donneur . ' ' . $nom_donneur,
                    'beneficiaire_email' => strtolower($prenom . '.' . $nom) . mt_rand(1, 99) . '@example.com',
                    'beneficiaire_tel' => '06' . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)),
                    'urgence' => $prenoms[array_rand($prenoms)] . ' ' . $noms[array_rand($noms)] . ' - 06' . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99)) . sprintf('%02d', mt_rand(10, 99))
                );
            }

            // Update vol de decouverte using direct DB update
            $this->db->where('id', $id);
            $this->db->update('vols_decouverte', $random_data);
            $count++;
        }

        return $count;
    }

    /**
     * Helper method to anonymize ecritures (accounting entries)
     * Removes member names, check numbers and bank references from descriptions
     * Must be called BEFORE _anonymize_membres() to be able to detect real names
     *
     * @param bool $with_number unused, kept for signature consistency
     * @return int Number of records updated
     */
    private function _anonymize_ecritures($with_number = false) {
        // Collect real member names BEFORE they are anonymized
        $membres = $this->db->select('mnom, mprenom')->from('membres')
            ->where('mnom !=', '')->where('mprenom !=', '')->get()->result_array();

        // Build (nom, prenom) pairs sorted longest-first to avoid partial substitutions
        $name_pairs = array();
        foreach ($membres as $m) {
            $nom   = trim($m['mnom']);
            $prenom = trim($m['mprenom']);
            if (strlen($nom) >= 2 && strlen($prenom) >= 2) {
                $name_pairs[] = array('nom' => $nom, 'prenom' => $prenom);
            }
        }
        usort($name_pairs, function($a, $b) {
            return (strlen($b['nom']) + strlen($b['prenom'])) - (strlen($a['nom']) + strlen($a['prenom']));
        });

        $ecritures = $this->db->select('id, description, num_cheque')->from('ecritures')->get()->result_array();

        $count = 0;
        foreach ($ecritures as $ecriture) {
            $desc      = $ecriture['description'];
            $num_cheque = $ecriture['num_cheque'];
            $changed   = false;

            // --- Anonymize description ---
            if (!empty($desc)) {
                $orig_desc = $desc;

                // Replace known member names (Nom Prenom and Prenom Nom orders)
                foreach ($name_pairs as $pair) {
                    $nom    = preg_quote($pair['nom'], '/');
                    $prenom = preg_quote($pair['prenom'], '/');
                    $desc = preg_replace('/\b' . $nom    . '\s+' . $prenom . '\b/iu', 'Membre', $desc);
                    $desc = preg_replace('/\b' . $prenom . '\s+' . $nom    . '\b/iu', 'Membre', $desc);
                }

                // Replace "pilote=Prenom Nom" pattern (any remaining unmatched name)
                $desc = preg_replace('/pilote=\S+\s+\S+/iu', 'pilote=Membre', $desc);

                // Replace "VIREMENT compte [name]" — erase everything after the keyword
                // unless it is a generic account type (courant, livret, épargne, général)
                $desc = preg_replace(
                    '/\bVIREMENT\s+compte\s+(?!(?:courant|g[eé]n[eé]ral|[eé]pargne|livret)\b)(.+)/iu',
                    'VIREMENT compte Membre',
                    $desc
                );

                // Replace "POUR: [name]" in SEPA/VIR transfers, keeping REF: if present
                $desc = preg_replace_callback(
                    '/\bPOUR:\s*(.+?)(\s+REF:\s*\S+)?$/iu',
                    function($m) {
                        $ref_part = !empty($m[2]) ? $m[2] : '';
                        return 'POUR: Membre' . $ref_part;
                    },
                    $desc
                );

                // Replace French license plates (new format: AB-123-CD)
                $desc = preg_replace('/\b[A-Z]{2}-[0-9]{3}-[A-Z]{2}\b/', 'XX-000-XX', $desc);
                // Replace French license plates (old format: 1234AB56 or 123AB56)
                $desc = preg_replace('/\b[0-9]{3,4}[A-Z]{2}[0-9]{2}\b/', 'XXXXXX', $desc);

                // Replace standalone numeric sequences of 5+ digits in descriptions
                // e.g. contract numbers "859518504", invoice numbers "2111515"
                // 4-digit years and short numbers are left untouched
                $desc = preg_replace('/\b[0-9]{5,}\b/', 'XXXXX', $desc);

                // Replace bank/transfer reference codes: 2-4 uppercase letters + 5+ digits
                // e.g. SG0000810, CM7919821, LCL1297630, CQFD25E068
                $desc = preg_replace_callback(
                    '/\b([A-Z]{2,4}[0-9]{5,}[0-9A-Z]*)\b/',
                    function($m) { return 'REF' . strtoupper(substr(md5(mt_rand()), 0, 7)); },
                    $desc
                );

                // Replace "XX 9999999" style bank refs (2 uppercase letters, space, 5+ digits)
                // e.g. "CA 9990296"
                $desc = preg_replace_callback(
                    '/\b([A-Z]{2}\s+[0-9]{5,})\b/',
                    function($m) { return 'REF ' . mt_rand(1000000, 9999999); },
                    $desc
                );

                // Strip trailing person names not caught by previous patterns.
                // Covers: "Prénom NOM", "NOM Prénom", "Init(s) NOM",
                // optionally preceded by a preposition (à, pour, de).
                // Applied in a loop to remove up to two stacked trailing names.
                for ($i = 0; $i < 2; $i++) {
                    $desc = preg_replace(
                        '/\s+(?:(?:à|pour|de)\s+)?'
                        . '(?:'
                        .   '[A-ZÀ-Ÿ][a-zà-ÿ\'\-]+\s+[A-ZÀ-Ÿ]{2,}'          // Prénom NOM  (majuscule obligatoire)
                        . '|[A-ZÀ-Ÿ]{2,}\s+[A-ZÀ-Ÿ][a-zà-ÿ\'\-]+'           // NOM Prénom
                        . '|[A-Z]{1,3}\s+[A-ZÀ-Ÿ]{3,}'                        // Init(s) NOM
                        . ')\s*$/u',
                        '',
                        $desc
                    );
                }
                // Strip any dangling trailing preposition left by name removal
                $desc = rtrim(preg_replace('/\s+(?:à|pour|de)\s*$/iu', '', $desc));

                if ($desc !== $orig_desc) {
                    $changed = true;
                }
            }

            // --- Anonymize num_cheque if it is a real check/transfer number (purely numeric) ---
            if (!empty($num_cheque) && preg_match('/^[0-9]{4,}$/', trim($num_cheque))) {
                $len = strlen(trim($num_cheque));
                // Preserve leading zeros format by padding to same length
                $num_cheque = str_pad(mt_rand(1000, 9999999), $len, '0', STR_PAD_LEFT);
                $changed = true;
            }

            if ($changed) {
                $this->db->where('id', $ecriture['id']);
                $this->db->update('ecritures', array(
                    'description' => $desc,
                    'num_cheque'  => $num_cheque,
                ));
                $count++;
            }
        }

        return $count;
    }

    /**
     * Extract test data for Playwright tests
     * Extracts real pilot, aircraft, and account data from the database
     * to be used in end-to-end tests, avoiding hardcoded data issues
     *
     * Only available to authorized user (fpeignot)
     */
    public function extract_test_data($silent = false) {
        // Outil d'installation : administrateur d'une instance indépendante (EF16)
        if (!outils_installation_accessibles()) {
            show_error("Cette fonction est réservée à l'administrateur d'une installation indépendante", 403, 'Accès refusé');
            return;
        }

        // Initialize test data structure
        $test_data = array(
            'metadata' => array(
                'extracted_at' => date('Y-m-d H:i:s'),
                'database' => $this->db->database,
                'version' => '1.0'
            ),
            'pilots' => array(),
            'instructors' => array(
                'glider' => array(),
                'airplane' => array()
            ),
            'gliders' => array(
                'two_seater' => array(),
                'single_seater' => array()
            ),
            'tow_planes' => array(),
            'accounts' => array()
        );

        $results = array();

        // Extract regular pilots with accounts
        $query = $this->db->query("
            SELECT
                m.mlogin,
                CONCAT(m.mnom, ' ', m.mprenom) as full_name,
                m.mprenom as first_name,
                m.mnom as last_name,
                c.id as account_id,
                CONCAT('(411) ', m.mnom, ' ', m.mprenom) as account_label
            FROM membres m
            INNER JOIN users u ON u.username = m.mlogin
            INNER JOIN user_roles_per_section urps ON urps.user_id = u.id
            INNER JOIN types_roles tr ON tr.id = urps.types_roles_id
            LEFT JOIN comptes c ON c.pilote = m.mlogin AND c.codec LIKE '411%'
            WHERE tr.nom = 'user'
                AND m.ext = 0
                AND c.id IS NOT NULL
            GROUP BY m.mlogin
            ORDER BY m.mnom, m.mprenom
            LIMIT 10
        ");

        foreach ($query->result() as $row) {
            $test_data['pilots'][] = array(
                'login' => $row->mlogin,
                'full_name' => $row->full_name,
                'first_name' => $row->first_name,
                'last_name' => $row->last_name,
                'account_id' => (int)$row->account_id,
                'account_label' => $row->account_label
            );
        }
        $test_data['pilots'] = $this->_unique_by_key($test_data['pilots'], 'login');
        $results[] = array(
            'routine' => 'Pilotes avec comptes',
            'extracted' => count($test_data['pilots'])
        );

        // Extract glider instructors
        $this->load->model('membres_model');
        $glider_selector = $this->membres_model->inst_selector_all();

        foreach ($glider_selector as $login => $label) {
            if (empty($login)) {
                continue;
            }

            $member = $this->db
                ->select('mlogin, mnom, mprenom, inst_glider')
                ->from('membres')
                ->where('mlogin', $login)
                ->where('ext', 0)
                ->get()
                ->row();

            if (!$member) {
                continue;
            }

            $account = $this->db
                ->select('id, nom, codec')
                ->from('comptes')
                ->where('pilote', $login)
                ->like('codec', '411', 'after')
                ->order_by('id', 'asc')
                ->limit(1)
                ->get()
                ->row();

            if (!$account) {
                continue; // skip if no 411 account
            }

            $test_data['instructors']['glider'][] = array(
                'login' => $member->mlogin,
                'full_name' => $member->mnom . ' ' . $member->mprenom,
                'first_name' => $member->mprenom,
                'last_name' => $member->mnom,
                'qualification' => $member->inst_glider,
                'account_id' => (int)$account->id,
                'account_label' => '(' . $account->codec . ') ' . $account->nom
            );
        }
        $test_data['instructors']['glider'] = $this->_unique_by_key($test_data['instructors']['glider'], 'login');
        $results[] = array(
            'routine' => 'Instructeurs planeur',
            'extracted' => count($test_data['instructors']['glider'])
        );

        // Extract airplane instructors (FI/FE) using same selector as vols_avion
        $air_selector = $this->membres_model->inst_selector_all();

        foreach ($air_selector as $login => $label) {
            if (empty($login)) {
                continue;
            }

            $member = $this->db
                ->select('mlogin, mnom, mprenom, inst_airplane')
                ->from('membres')
                ->where('mlogin', $login)
                ->where('ext', 0)
                ->get()
                ->row();

            if (!$member) {
                continue;
            }

            $account = $this->db
                ->select('id, nom, codec')
                ->from('comptes')
                ->where('pilote', $login)
                ->like('codec', '411', 'after')
                ->order_by('id', 'asc')
                ->limit(1)
                ->get()
                ->row();

            if (!$account) {
                continue; // skip if no 411 account
            }

            $test_data['instructors']['airplane'][] = array(
                'login' => $member->mlogin,
                'full_name' => $member->mnom . ' ' . $member->mprenom,
                'first_name' => $member->mprenom,
                'last_name' => $member->mnom,
                'qualification' => $member->inst_airplane,
                'account_id' => (int)$account->id,
                'account_label' => '(' . $account->codec . ') ' . $account->nom
            );
        }
        $test_data['instructors']['airplane'] = $this->_unique_by_key($test_data['instructors']['airplane'], 'login');
        $results[] = array(
            'routine' => 'Pilotes remorqueurs',
            'extracted' => count($test_data['instructors']['airplane'])
        );

        // Extract two-seater gliders
        $query = $this->db->query("
            SELECT
                mpimmat as registration,
                mpmodele as model,
                mpconstruc as manufacturer,
                mpbiplace as seats,
                mpautonome as autonomous
            FROM machinesp
            WHERE actif = 1
                AND mpbiplace = '2'
            ORDER BY mpimmat
            LIMIT 5
        ");

        foreach ($query->result() as $row) {
            $test_data['gliders']['two_seater'][] = array(
                'registration' => $row->registration,
                'model' => $row->model,
                'manufacturer' => $row->manufacturer,
                'seats' => 2,
                'autonomous' => (bool)$row->autonomous
            );
        }
        $test_data['gliders']['two_seater'] = $this->_unique_by_key($test_data['gliders']['two_seater'], 'registration');
        $results[] = array(
            'routine' => 'Planeurs biplaces',
            'extracted' => count($test_data['gliders']['two_seater'])
        );

        // Extract single-seater gliders
        $query = $this->db->query("
            SELECT
                mpimmat as registration,
                mpmodele as model,
                mpconstruc as manufacturer,
                mpbiplace as seats,
                mpautonome as autonomous
            FROM machinesp
            WHERE actif = 1
                AND mpbiplace = '0'
            ORDER BY mpimmat
            LIMIT 5
        ");

        foreach ($query->result() as $row) {
            $test_data['gliders']['single_seater'][] = array(
                'registration' => $row->registration,
                'model' => $row->model,
                'manufacturer' => $row->manufacturer,
                'seats' => 1,
                'autonomous' => (bool)$row->autonomous
            );
        }
        $test_data['gliders']['single_seater'] = $this->_unique_by_key($test_data['gliders']['single_seater'], 'registration');
        $results[] = array(
            'routine' => 'Planeurs monoplaces',
            'extracted' => count($test_data['gliders']['single_seater'])
        );

        // Extract tow planes
        $query = $this->db->query("
            SELECT
                macimmat as registration,
                macmodele as model,
                macconstruc as manufacturer,
                macrem as is_tow_plane
            FROM machinesa
            WHERE actif = 1
                AND macrem = 1
            ORDER BY macimmat
            LIMIT 5
        ");

        foreach ($query->result() as $row) {
            $test_data['tow_planes'][] = array(
                'registration' => $row->registration,
                'model' => $row->model,
                'manufacturer' => $row->manufacturer
            );
        }
        $test_data['tow_planes'] = $this->_unique_by_key($test_data['tow_planes'], 'registration');
        $results[] = array(
            'routine' => 'Avions remorqueurs',
            'extracted' => count($test_data['tow_planes'])
        );

        // Extract member accounts (for billing)
        $query = $this->db->query("
            SELECT
                c.id,
                c.nom as account_name,
                c.pilote as pilot_login,
                c.codec as account_code,
                CONCAT('(', c.codec, ') ', c.nom) as label
            FROM comptes c
            WHERE c.actif = 1
                AND c.codec LIKE '411%'
                AND c.pilote IS NOT NULL
                AND c.pilote != ''
            ORDER BY c.nom
            LIMIT 20
        ");

        foreach ($query->result() as $row) {
            $test_data['accounts'][] = array(
                'id' => (int)$row->id,
                'name' => $row->account_name,
                'pilot_login' => $row->pilot_login,
                'code' => $row->account_code,
                'label' => $row->label
            );
        }
        $test_data['accounts'] = $this->_unique_by_key($test_data['accounts'], 'pilot_login');
        $results[] = array(
            'routine' => 'Comptes membres',
            'extracted' => count($test_data['accounts'])
        );

        // Add balance search test cases - dynamically generated from extracted accounts
        $test_data['balance_search_tests'] = array();
        $used_prefixes = array();

        foreach ($test_data['accounts'] as $account) {
            // Extract last name (first word of account name)
            $name_parts = explode(' ', $account['name']);
            $last_name = $name_parts[0];

            // Skip names that are too short or start with special characters
            if (strlen($last_name) < 3 || preg_match('/^[^a-zA-Z]/', $last_name)) {
                continue;
            }

            // Get first 3 letters as search term (uppercase)
            $search_term = strtoupper(substr($last_name, 0, 3));

            // Skip if we already have a test case with this prefix
            if (in_array($search_term, $used_prefixes)) {
                continue;
            }

            $used_prefixes[] = $search_term;
            $test_data['balance_search_tests'][] = array(
                'description' => "Search for {$last_name} using {$search_term}",
                'search_term' => $search_term,
                'expected_name' => $last_name,
                'expected_account_code' => '411'
            );

            // Limit to 3 test cases
            if (count($test_data['balance_search_tests']) >= 3) {
                break;
            }
        }

        // Create output directory if needed
        $output_dir = FCPATH . 'playwright/test-data';
        if (!is_dir($output_dir)) {
            mkdir($output_dir, 0755, true);
        }

        // Write JSON file
        $output_file = $output_dir . '/fixtures.json';
        $json = json_encode($test_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $write_success = file_put_contents($output_file, $json) !== false;

        // Calculate total extracted
        $total_extracted = 0;
        foreach ($results as $result) {
            $total_extracted += $result['extracted'];
        }

        $summary = array(
            'write_success' => $write_success,
            'results' => $results,
            'total_extracted' => $total_extracted,
            'output_file' => $output_file,
            'file_size' => $write_success ? filesize($output_file) : 0,
            'errors' => $write_success ? array() : array('Impossible d\'écrire le fichier ' . $output_file)
        );

        if ($silent) {
            return $summary;
        }

        // Prepare view data
        $data = array(
            'title' => 'Extraction de données de test',
            'message' => $write_success ?
                'Les données de test ont été extraites avec succès !' :
                'Erreur lors de l\'écriture du fichier de sortie',
            'results' => $results,
            'total_extracted' => $total_extracted,
            'output_file' => $output_file,
            'file_size' => $summary['file_size'],
            'errors' => $summary['errors']
        );

        // Load view
        load_last_view('admin/bs_extraction_results', $data);
    }

    /**
     * Generate encrypted test database
     * Creates anonymized backup, adds test users, and encrypts the result
     * Only callable by authorized user (fpeignot)
     */
    public function generate_test_database() {
        // Outil d'installation : administrateur d'une instance indépendante (EF16)
        if (!outils_installation_accessibles()) {
            show_error("Cette fonction est réservée à l'administrateur d'une installation indépendante", 403, 'Accès refusé');
            return;
        }

        // Load database config
        require(APPPATH . 'config/database.php');
        $db_config = $db['default'];

        $results = array();
        $errors = array();
        $temp_files = array();

        try {
            // Step 1: Create database backup before anonymization
            log_message('info', 'Step 1: Creating pre-anonymization backup');
            $backup_file = gvv_tmp_path('gvv_pre_anon_' . uniqid('', true) . '.sql');
            $temp_files[] = $backup_file;

            $this->_executer_client_mysql('mysqldump', $db_config,
                '--single-transaction --skip-lock-tables ' . escapeshellarg($db_config['database'])
                . ' > ' . escapeshellarg($backup_file) . ' 2>&1',
                $output, $return_code);
            if ($return_code !== 0) {
                throw new Exception("Échec de la sauvegarde pré-anonymisation: " . implode("\n", $output));
            }
            $results[] = array('step' => 'Sauvegarde initiale', 'status' => 'OK', 'details' => filesize($backup_file) . ' bytes');

            // Step 2: Anonymize data using existing method
            log_message('info', 'Step 2: Anonymizing data');
            ob_start();
            $with_number = $this->input->post('with_number') == '1';
            
            $ecritures_updated = $this->_anonymize_ecritures($with_number);
            $membres_updated = $this->_anonymize_membres($with_number);
            $users_updated = $this->_anonymize_users();
            $vd_updated = $this->_anonymize_vols_decouverte($with_number);

            ob_end_clean();

            $total_anonymized = $ecritures_updated + $membres_updated + $users_updated + $vd_updated;
            $results[] = array('step' => 'Anonymisation', 'status' => 'OK', 'details' => "$total_anonymized enregistrements anonymisés (dont $ecritures_updated écritures)");

            // Step 3: Add legacy test users (testuser, testadmin, etc.)
            log_message('info', 'Step 3: Adding legacy test users');
            $legacy_result = $this->_create_test_legacy_users();
            $legacy_created = $legacy_result['created'];

            if ($legacy_created > 0) {
                $results[] = array('step' => 'Utilisateurs legacy', 'status' => 'OK',
                    'details' => "$legacy_created utilisateurs créés (testuser, testadmin, testplanchiste, testca, testbureau, testtresorier)");
            } else if (!empty($legacy_result['errors'])) {
                $results[] = array('step' => 'Utilisateurs legacy', 'status' => 'WARNING',
                    'details' => 'Erreurs: ' . implode('; ', $legacy_result['errors']));
            } else {
                $results[] = array('step' => 'Utilisateurs legacy', 'status' => 'INFO',
                    'details' => 'Aucun utilisateur créé');
            }

            // Step 3b: Add Gaulois test users with full profiles
            log_message('info', 'Step 3b: Adding Gaulois test users');
            $gaulois_result = $this->_create_test_gaulois_users();
            $gaulois_created = $gaulois_result['created'];
            
            if ($gaulois_created > 0) {
                $results[] = array('step' => 'Utilisateurs Gaulois', 'status' => 'OK',
                    'details' => "$gaulois_created utilisateurs créés (asterix, obelix, abraracourcix, goudurix, assurancetourix, panoramix)");
            } else if (!empty($gaulois_result['errors'])) {
                $results[] = array('step' => 'Utilisateurs Gaulois', 'status' => 'WARNING', 
                    'details' => 'Erreurs: ' . implode('; ', $gaulois_result['errors']));
            } else {
                $results[] = array('step' => 'Utilisateurs Gaulois', 'status' => 'INFO', 
                    'details' => 'Utilisateurs déjà existants (non recréés)');
            }

            // Step 4: Update fixtures.json with test data
            log_message('info', 'Step 4: Updating fixtures.json');

            try {
                $fixtures_result = $this->extract_test_data(true);

                if (!is_array($fixtures_result)) {
                    throw new Exception('Extraction fixtures.json: résultat inattendu');
                }

                if ($fixtures_result['write_success']) {
                    $results[] = array(
                        'step' => 'Mise à jour fixtures.json',
                        'status' => 'OK',
                        'details' => $fixtures_result['total_extracted'] . ' enregistrements'
                    );
                } else {
                    $results[] = array(
                        'step' => 'Mise à jour fixtures.json',
                        'status' => 'WARNING',
                        'details' => !empty($fixtures_result['errors']) ? implode('; ', $fixtures_result['errors']) : 'Échec écriture fichier'
                    );
                }
            } catch (Exception $e) {
                $results[] = array('step' => 'Mise à jour fixtures.json', 'status' => 'WARNING', 'details' => $e->getMessage());
            }

            // Step 5: Create anonymized dump and package it (following backup2 procedure exactly)
            log_message('info', 'Step 5: Creating anonymized dump');

            // Load crypto helper
            $this->load->helper('crypto');

            // Get passphrase from config
            $passphrase = $this->config->item('passphrase');
            if (empty($passphrase)) {
                throw new Exception("Passphrase non configurée dans application/config/program.php");
            }

            // Ensure install directory exists
            $install_dir = FCPATH . 'install';
            if (!is_dir($install_dir)) {
                mkdir($install_dir, 0755, true);
            }

            // Get migration version (same as backup2)
            $this->db->select_max('version');
            $query = $this->db->get('migrations');
            $row = $query->row();
            $migration = $row ? $row->version : 0;

            // Create filenames following backup2 naming convention
            $nom_club = $this->config->item('nom_club');
            $clubid = strtolower(str_replace(' ', '_', $nom_club));
            $dt = date("Ymd_His");
            $database = $db_config['database'];

            $base_name = $database . "_backup_" . $clubid . "_" . $dt . "_migration_" . $migration;
            $base_name = preg_replace('/[^a-zA-Z0-9-_\.]/', '_', $base_name);
            $sql_filename = $base_name . ".sql";
            $zip_filename = $base_name . ".zip";

            // Change to install directory (same as backup2 does with backups dir)
            $original_dir = getcwd();
            chdir($install_dir);

            // Create SQL dump in install directory
            $this->_executer_client_mysql('mysqldump', $db_config,
                '--single-transaction --skip-lock-tables ' . escapeshellarg($database)
                . ' > ' . escapeshellarg($sql_filename) . ' 2>&1',
                $output, $return_code);
            if ($return_code !== 0) {
                chdir($original_dir);
                throw new Exception("Échec du dump anonymisé: " . implode("\n", $output));
            }

            if (!file_exists($sql_filename)) {
                chdir($original_dir);
                throw new Exception("Le fichier SQL n'a pas été créé");
            }

            $results[] = array('step' => 'Dump anonymisé', 'status' => 'OK', 'details' => filesize($sql_filename) . ' bytes');

            // Step 6: Create ZIP archive (same as backup2)
            log_message('info', 'Step 6: Creating ZIP archive');

            $cmd = sprintf('zip %s %s 2>&1', escapeshellarg($zip_filename), escapeshellarg($sql_filename));
            exec($cmd, $output, $return_code);
            if ($return_code !== 0) {
                chdir($original_dir);
                throw new Exception("Échec de la création de l'archive ZIP: " . implode("\n", $output));
            }

            if (!file_exists($zip_filename)) {
                chdir($original_dir);
                throw new Exception("Le fichier ZIP n'a pas été créé");
            }

            // Delete SQL file (same as backup2)
            unlink($sql_filename);

            $results[] = array('step' => 'Archive ZIP', 'status' => 'OK', 'details' => filesize($zip_filename) . ' bytes');

            // Step 7: Encrypt the ZIP file (same as backup2)
            log_message('info', 'Step 7: Encrypting ZIP file');

            $encrypted_filename = get_encrypted_filename($zip_filename);

            if (!encrypt_file($zip_filename, $encrypted_filename, $passphrase)) {
                chdir($original_dir);
                throw new Exception("Échec du chiffrement OpenSSL");
            }

            // Delete unencrypted ZIP (same as backup2)
            unlink($zip_filename);

            // Rename to fixed name for test database
            $final_filename = 'base_de_test.enc.zip';
            if (file_exists($final_filename)) {
                unlink($final_filename);
            }
            rename($encrypted_filename, $final_filename);

            // Return to original directory
            chdir($original_dir);

            $results[] = array('step' => 'Chiffrement OpenSSL', 'status' => 'OK', 'details' => filesize($install_dir . '/' . $final_filename) . ' bytes');

            // Step 8: Optionally restore original database (skip for test environments)
            // Check if we should restore by looking at a POST parameter
            $keep_anonymized = $this->input->post('keep_anonymized') == '1';

            if (!$keep_anonymized) {
                log_message('info', 'Step 8: Restoring original database');
                $this->_executer_client_mysql('mysql', $db_config,
                    escapeshellarg($db_config['database']) . ' < ' . escapeshellarg($backup_file) . ' 2>&1',
                    $output, $return_code);
                if ($return_code !== 0) {
                    throw new Exception("CRITIQUE: Échec de la restauration. Base en état anonymisé! Erreur: " . implode("\n", $output));
                }
                $results[] = array('step' => 'Restauration base', 'status' => 'OK', 'details' => 'Base restaurée à l\'état initial');
                $success_message = "Base de test générée avec succès dans install/base_de_test.enc.zip (base de test non installée)";
            } else {
                $results[] = array('step' => 'Restauration base', 'status' => 'SKIPPED', 'details' => 'Base gardée anonymisée pour les tests');
                $success_message = "Base de test générée avec succès dans install/base_de_test.enc.zip (base anonymisée active)";
            }

        } catch (Exception $e) {
            log_message('error', 'Test database generation failed: ' . $e->getMessage());
            $errors[] = $e->getMessage();
            $success_message = null;
        } finally {
            // Cleanup temp files
            foreach ($temp_files as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }
        }

        // Prepare view data
        $data = array(
            'title' => 'Génération de la base de test',
            'results' => $results,
            'errors' => $errors,
            'message' => $success_message,
            'show_form' => empty($success_message) && empty($errors)
        );

        load_last_view('admin/bs_test_database_generation', $data);
    }

    /**
     * Lance un client MySQL (mysql, mysqldump) sans mettre le mot de passe de
     * la base sur la ligne de commande, où tout utilisateur du serveur le
     * lirait : il passe par le fichier d'options temporaire de la
     * bibliothèque Database, supprimé ensuite.
     *
     * @param string $client exécutable
     * @param array $db_config hostname, username, password
     * @param string $arguments suite de la commande, déjà protégée pour le shell
     */
    private function _executer_client_mysql($client, array $db_config, $arguments, &$output, &$return_code) {
        $options = $this->database->fichier_options_mysql($db_config['password']);
        try {
            // --defaults-extra-file doit être la première option
            $cmd = escapeshellarg($client)
                . ' --defaults-extra-file=' . escapeshellarg($options)
                . ' -h' . escapeshellarg($db_config['hostname'])
                . ' -u' . escapeshellarg($db_config['username'])
                . ' ' . $arguments;
            exec($cmd, $output, $return_code);
        } finally {
            @unlink($options);
        }
    }

    /**
     * Return array with unique entries based on a key
     */
    private function _unique_by_key($items, $key) {
        $unique = array();
        $seen = array();

        foreach ($items as $item) {
            if (!is_array($item) || !array_key_exists($key, $item)) {
                continue;
            }

            $value = strtolower((string)$item[$key]);
            if (!isset($seen[$value])) {
                $seen[$value] = true;
                $unique[] = $item;
            }
        }

        return $unique;
    }

    /**
     * Create Gaulois test users with full profiles
     * Called after anonymization to add test data with clear names and contact info
     *
     * ⚠️  SYNC WARNING: This method must remain synchronized with
     *     bin/create_test_users.sh (Gaulois section).
     *     Both must produce IDENTICAL user_roles_per_section entries for each user.
     *     Any change to user roles must be applied to BOTH.
     *     Run: phpunit application/tests/integration/TestUsersCoherenceTest.php
     *     to verify synchronization.
     *
     * @return array Result array with 'created' count
     */
    private function _create_test_gaulois_users() {
        $result = array('created' => 0, 'errors' => array());
        
        // Password hash for "password" (bcrypt)
        $password_hash = '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py';
        
        // Role bits from program.php
        $REMORQUEUR = 8192;     // 2**13
        $IVV = 65536;            // 2**16 - Instructeur Vol à Voile (Glider instructor)
        $FI_AVION = 131072;      // 2**17 - Instructeur Vol Avion (Airplane instructor)
        $CA_BIT = 64;            // 2**6 - Conseil d'Administration
        $TRESORIER = 8;          // 2**3
        
        // Section IDs
        $planeur_section = 1;
        $ulm_section = 2;
        $avion_section = 3;
        $general_section = 4;
        
        // Get types_roles IDs from database (hardcode fallbacks)
        $types_roles = array(
            'user' => 1,
            'auto_planchiste' => 2,
            'planchiste' => 5,
            'ca' => 6,
            'tresorier' => 8,
            'club-admin' => 10,
            'instructeur' => 11,
            'mecano' => 12
        );
        
        // Query for actual role IDs
        $roles_query = $this->db->get('types_roles');
        foreach ($roles_query->result() as $role) {
            $types_roles[$role->nom] = $role->id;
        }
        
        // Test users definition
        $test_users = array(
            array(
                'username' => 'asterix',
                'nom' => 'Asterix',
                'prenom' => 'Le Gaulois',
                'email' => 'asterix@gmail.com',
                'adresse' => '12 rue de Babaorum',
                'cp' => 22000,
                'ville' => 'Village gaulois',
                'sections' => array($planeur_section, $general_section),
                'roles_bits' => 0,
                'is_admin' => 0
            ),
            array(
                'username' => 'obelix',
                'nom' => 'Obelix',
                'prenom' => 'Le Gaulois',
                'email' => 'obelix@gmail.com',
                'adresse' => '27 rue du Menhir',
                'cp' => 22000,
                'ville' => 'Village gaulois',
                'sections' => array($planeur_section, $ulm_section, $general_section),
                'roles_bits' => $REMORQUEUR,
                'is_admin' => 0,
                'section_roles' => array(
                    $planeur_section => array('planchiste', 'mecano'),
                    $ulm_section => array('auto_planchiste', 'mecano'),
                )
            ),
            array(
                'username' => 'abraracourcix',
                'nom' => 'Abraracourcix',
                'prenom' => 'Le Gaulois',
                'email' => 'abraracourcix@gmail.com',
                'adresse' => '3 rue du Menhir',
                'cp' => 22000,
                'ville' => 'Village gaulois',
                'sections' => array($planeur_section, $avion_section, $ulm_section, $general_section),
                'roles_bits' => $REMORQUEUR + $FI_AVION + $CA_BIT,
                'ca_sections' => array($avion_section), // CA uniquement en section avion
                'is_admin' => 0
            ),
            array(
                'username' => 'goudurix',
                'nom' => 'Goudurix',
                'prenom' => 'Le Gaulois',
                'email' => 'goudurix@gmail.com',
                'adresse' => '3 rue du Menhir',
                'cp' => 22000,
                'ville' => 'Village gaulois',
                'sections' => array($avion_section, $general_section),
                'roles_bits' => $TRESORIER,
                'is_admin' => 0,
                'section_roles' => array(
                    $avion_section => array('auto_planchiste'),
                )
            ),
            array(
                'username' => 'assurancetourix',
                'nom' => 'Assurancetourix',
                'prenom' => 'Le Gaulois',
                'email' => 'assurancetourix@village-gaulois.fr',
                'adresse' => '5 rue de la potion magique',
                'cp' => 22000,
                'ville' => 'Village gaulois',
                // ULM + Général, auto_planchiste in ULM
                // Balance 76.60 € in ULM: regression test for balance-block on reservations
                //   0.5h F-JTVA (108 €/h) = 54 € ≤ 76.60 € → accepted
                //   0.5h F-JHRV (126 €/h) = 63 € ≤ 76.60 € → accepted individually
                //   54 + 63 = 117 € > 76.60 € → refused (cumulative multi-aircraft check)
                //   1h  F-JTVA = 108 € > 76.60 € → refused
                'sections' => array($ulm_section, $general_section),
                'roles_bits' => 0,
                'is_admin' => 0,
                'section_roles' => array(
                    $ulm_section => array('auto_planchiste'),
                ),
                'initial_balance' => array(
                    'section' => $ulm_section,
                    'amount'  => 76.60,
                ),
                'add_cotisation' => true,
            ),
            array(
                'username' => 'panoramix',
                'nom' => 'Panoramix',
                'prenom' => 'Le Gaulois',
                'email' => 'panoramix@gmail.com',
                'adresse' => '1 rue du Menhir',
                'cp' => 22000,
                'ville' => 'Village gaulois',
                'sections' => array(),
                'roles_bits' => 0,
                'is_admin' => 1
            )
        );
        
        // Create each user
        foreach ($test_users as $user_data) {
            try {
                $username = $user_data['username'];

                // Check if user already exists and delete if so
                $existing = $this->db->where('username', $username)->get('users');
                if ($existing->num_rows() > 0) {
                    $user_id = $existing->row()->id;

                    // Delete in correct order to respect foreign key constraints
                    // 2. Delete from user_roles_per_section (FK to users)
                    $this->db->where('user_id', $user_id)->delete('user_roles_per_section');

                    // 3. Delete from comptes (411 accounts)
                    $this->db->where('pilote', $username)->where('codec', 411)->delete('comptes');

                    // 4. Delete from membres
                    $this->db->where('username', $username)->delete('membres');

                    // 5. Delete from user_profile (FK to users)
                    $this->db->where('user_id', $user_id)->delete('user_profile');

                    // 6. Delete from users (last, as other tables reference it)
                    $this->db->where('id', $user_id)->delete('users');

                    log_message('info', "Deleted existing Gaulois user: $username");
                }

                // 1. Create user in users table
                $user_insert = array(
                    'role_id' => 1,
                    'username' => $username,
                    'password' => $password_hash,
                    'email' => $user_data['email'],
                    'banned' => 0,
                    'last_ip' => '127.0.0.1',
                    'last_login' => date('Y-m-d H:i:s'),
                    'created' => date('Y-m-d H:i:s')
                );
                $this->db->insert('users', $user_insert);
                $user_id = $this->db->insert_id();
                
                // 2. Create membre entry ('club' column was removed in a migration — omit it)
                $membre_insert = array(
                    'mlogin' => $username,
                    'mnom' => $user_data['nom'],
                    'mprenom' => $user_data['prenom'],
                    'memail' => $user_data['email'],
                    'madresse' => $user_data['adresse'],
                    'cp' => $user_data['cp'],
                    'ville' => $user_data['ville'],
                    'pays' => 'France',
                    'msexe' => 'M',
                    'ext' => 0,
                    'actif' => 1,
                    'username' => $username,
                    'categorie' => '0'
                );
                $this->db->insert('membres', $membre_insert);
                
                // 3. Create 411 accounts for each section
                foreach ($user_data['sections'] as $section_id) {
                    $compte_insert = array(
                        'nom' => '(411) ' . $user_data['nom'] . ' ' . $user_data['prenom'],
                        'pilote' => $username,
                        'desc' => 'Compte client 411 ' . $user_data['nom'] . ' ' . $user_data['prenom'],
                        'codec' => 411,
                        'actif' => 1,
                        'debit' => 0.0,
                        'credit' => 0.0,
                        'club' => $section_id,
                        'saisie_par' => 'admin'
                    );
                    
                    // Check if account already exists for this section
                    $existing_compte = $this->db->where('pilote', $username)
                                               ->where('codec', 411)
                                               ->where('club', $section_id)
                                               ->get('comptes');
                    if ($existing_compte->num_rows() === 0) {
                        $this->db->insert('comptes', $compte_insert);
                    }
                }
                
                // 3b. Set opening balance if specified (via ecritures entry)
                if (isset($user_data['initial_balance'])) {
                    $bal           = $user_data['initial_balance'];
                    $compte_411    = $this->db->where('pilote', $username)
                                              ->where('codec',  411)
                                              ->where('club',   $bal['section'])
                                              ->limit(1)->get('comptes')->row();
                    $compte_512    = $this->db->select('id')
                                              ->where('codec', 512)
                                              ->where('club',  $bal['section'])
                                              ->limit(1)->get('comptes')->row();
                    if ($compte_411 && $compte_512) {
                        $this->db->insert('ecritures', array(
                            'annee_exercise' => (int) date('Y'),
                            'date_creation'  => date('Y-m-d'),
                            'date_op'        => date('Y-m-d'),
                            'compte1'        => $compte_512->id,
                            'compte2'        => $compte_411->id,
                            'montant'        => $bal['amount'],
                            'description'    => 'Solde initial test regression solde',
                            'type'           => 1,
                            'saisie_par'     => 'admin',
                            'gel'            => 0,
                            'club'           => $bal['section'],
                            'categorie'      => 0,
                            'created_by'     => 'admin',
                            'created_at'     => date('Y-m-d H:i:s'),
                        ));
                    } else {
                        log_message('warning', "Could not set initial balance for {$username}: "
                            . "compte_411=" . ($compte_411 ? $compte_411->id : 'null')
                            . " compte_512=" . ($compte_512 ? $compte_512->id : 'null'));
                    }
                }

                // 4. Create user roles per section
                foreach ($user_data['sections'] as $section_id) {
                    $section_roles = array();

                    // Always add 'user' role
                    $section_roles[] = $types_roles['user'];

                    // CA role: applies to all sections unless ca_sections restricts it
                    if ($user_data['roles_bits'] & $CA_BIT) {
                        $ca_sections = isset($user_data['ca_sections']) ? $user_data['ca_sections'] : null;
                        if ($ca_sections === null || in_array($section_id, $ca_sections)) {
                            $section_roles[] = $types_roles['ca'];
                        }
                    }

                    // Treasurer role applies to all sections
                    if ($user_data['roles_bits'] & $TRESORIER) {
                        $section_roles[] = $types_roles['tresorier'];
                    }

                    // Instructor roles for specific sections
                    if ($user_data['roles_bits'] & $FI_AVION && $section_id == $avion_section) {
                        $section_roles[] = $types_roles['instructeur'];
                    }

                    // Remorqueur (tow pilot) for avion section
                    if ($user_data['roles_bits'] & $REMORQUEUR && $section_id == $avion_section) {
                        $section_roles[] = $types_roles['instructeur'];  // Use instructeur as tow pilot marker
                    }

                    // Per-section roles (planchiste, auto_planchiste, etc.)
                    if (isset($user_data['section_roles'][$section_id])) {
                        foreach ($user_data['section_roles'][$section_id] as $role_name) {
                            $section_roles[] = $types_roles[$role_name];
                        }
                    }

                    // Insert unique roles
                    $section_roles = array_unique($section_roles);
                    foreach ($section_roles as $types_role_id) {
                        $role_insert = array(
                            'user_id' => $user_id,
                            'types_roles_id' => $types_role_id,
                            'section_id' => $section_id,
                            'granted_at' => date('Y-m-d H:i:s')
                        );
                        $this->db->insert('user_roles_per_section', $role_insert);
                    }
                }

                // 5. Admin users: 'user' role in every section, club-admin
                //    once for all sections (global role, also valid in
                //    sections created later)
                if (!empty($user_data['is_admin'])) {
                    $all_sections = $this->db->select('id')->get('sections');
                    foreach ($all_sections->result() as $section) {
                        $this->db->insert('user_roles_per_section', array(
                            'user_id' => $user_id,
                            'types_roles_id' => $types_roles['user'],
                            'section_id' => $section->id,
                            'granted_at' => date('Y-m-d H:i:s')
                        ));
                    }
                    $this->db->insert('user_roles_per_section', array(
                        'user_id' => $user_id,
                        'types_roles_id' => $types_roles['club-admin'],
                        'section_id' => NULL,
                        'granted_at' => date('Y-m-d H:i:s')
                    ));
                }

                // 7. Add cotisation for current year if specified
                // (required by auto_planchiste reservation check)
                if (!empty($user_data['add_cotisation'])) {
                    $current_year = (int) date('Y');
                    $existing_cot = $this->db->where('pilote', $username)
                                             ->where('type', 0)
                                             ->where('year', $current_year)
                                             ->get('licences');
                    if ($existing_cot->num_rows() === 0) {
                        $this->db->insert('licences', array(
                            'pilote'  => $username,
                            'type'    => 0,
                            'year'    => $current_year,
                            'date'    => date('Y-m-d'),
                            'comment' => 'Cotisation test regression solde',
                        ));
                    }
                }

                $result['created']++;
                
            } catch (Exception $e) {
                $result['errors'][] = "Erreur création {$user_data['username']}: " . $e->getMessage();
                log_message('error', "Failed to create Gaulois user {$user_data['username']}: " . $e->getMessage());
            }
        }
        
        return $result;
    }

    /**
     * Create legacy test users (testuser, testadmin, etc.) with known state
     * These users use the legacy DX_Auth authorization system
     * Called by generate_test_database to ensure consistent test environment
     * @return array Result array with 'created' count
     */
    private function _create_test_legacy_users() {
        $result = array('created' => 0, 'errors' => array());

        // Get default section ID (usually 1 = Planeur)
        $section_query = $this->db->select('id')->limit(1)->get('sections');
        if ($section_query->num_rows() === 0) {
            $result['errors'][] = 'No sections found in database';
            return $result;
        }
        $default_section = $section_query->row()->id;

        // Get types_roles IDs for new authorization system
        $types_roles = array(
            'user' => 1,
            'planchiste' => 5,
            'ca' => 6,
            'bureau' => 7,
            'tresorier' => 8,
            'club-admin' => 10
        );

        // Query for actual role IDs
        $roles_query = $this->db->get('types_roles');
        foreach ($roles_query->result() as $role) {
            $types_roles[$role->nom] = $role->id;
        }

        // Test users definition
        $test_users = array(
            array(
                'username' => 'testuser',
                'password_hash' => '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py',
                'email' => 'testuser@free.fr',
                'role_id' => 1,  // Legacy: membre
                'types_roles_id' => $types_roles['user']  // New: user
            ),
            array(
                'username' => 'testadmin',
                'password_hash' => '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py',
                'email' => 'frederic.peignot@free.fr',
                'role_id' => 2,  // Legacy: admin
                'types_roles_id' => $types_roles['club-admin']  // New: club-admin
            ),
            array(
                'username' => 'testplanchiste',
                'password_hash' => '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py',
                'email' => 'testplanchiste@free.fr',
                'role_id' => 7,  // Legacy: planchiste
                'types_roles_id' => $types_roles['planchiste']  // New: planchiste
            ),
            array(
                'username' => 'testca',
                'password_hash' => '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py',
                'email' => 'testca@free.fr',
                'role_id' => 8,  // Legacy: ca
                'types_roles_id' => $types_roles['ca']  // New: ca
            ),
            array(
                'username' => 'testbureau',
                'password_hash' => '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py',
                'email' => 'testbureau@free.fr',
                'role_id' => 3,  // Legacy: bureau
                'types_roles_id' => $types_roles['bureau']  // New: bureau
            ),
            array(
                'username' => 'testtresorier',
                'password_hash' => '$2y$12$6tAqeNgh4l2I5zyNjQUcFuFIO1ZEEc6BwLpcXqY/T0vTYpLOJy8py',
                'email' => 'testresorier@free.fr',
                'role_id' => 9,  // Legacy: tresorier
                'types_roles_id' => $types_roles['tresorier']  // New: tresorier
            )
        );

        // Create each user
        foreach ($test_users as $user_data) {
            try {
                $username = $user_data['username'];

                // Check if user already exists and delete if so
                $existing = $this->db->where('username', $username)->get('users');
                if ($existing->num_rows() > 0) {
                    $user_id = $existing->row()->id;

                    // Delete in correct order to respect foreign key constraints
                    // 1. Delete from user_roles_per_section (FK to users)
                    $this->db->where('user_id', $user_id)->delete('user_roles_per_section');

                    // 2. Delete from comptes (411 accounts)
                    $this->db->where('pilote', $username)->where('codec', 411)->delete('comptes');

                    // 3. Delete from membres
                    $this->db->where('username', $username)->delete('membres');

                    // 4. Delete from user_profile (FK to users)
                    $this->db->where('user_id', $user_id)->delete('user_profile');

                    // 5. Delete from users (last, as other tables reference it)
                    $this->db->where('id', $user_id)->delete('users');

                    log_message('info', "Deleted existing legacy test user: $username");
                }

                // 1. Create user in users table with LEGACY role_id
                $user_insert = array(
                    'role_id' => $user_data['role_id'],  // IMPORTANT: Legacy role for DX_Auth
                    'username' => $username,
                    'password' => $user_data['password_hash'],  // All have password "password"
                    'email' => $user_data['email'],
                    'banned' => 0,
                    'last_ip' => '127.0.0.1',
                    'last_login' => date('Y-m-d H:i:s'),
                    'created' => date('Y-m-d H:i:s')
                );
                $this->db->insert('users', $user_insert);
                $user_id = $this->db->insert_id();

                // 2. Create membre entry (if not admin - admins might not be in membres)
                if ($user_data['role_id'] != 2) {  // Not admin
                    $membre_insert = array(
                        'mlogin' => $username,
                        'mnom' => ucfirst($username),
                        'mprenom' => 'Test',
                        'memail' => $user_data['email'],
                        'madresse' => '1 rue de Test',
                        'cp' => 75000,
                        'ville' => 'Paris',
                        'pays' => 'France',
                        'msexe' => 'M',
                        'club' => 0,
                        'ext' => 0,
                        'actif' => 1,
                        'username' => $username,
                        'categorie' => '0'
                    );
                    $this->db->insert('membres', $membre_insert);
                }

                // 3. Create 411 account in default section (if not admin)
                if ($user_data['role_id'] != 2) {  // Not admin
                    $compte_insert = array(
                        'nom' => '(411) ' . ucfirst($username),
                        'pilote' => $username,
                        'desc' => 'Compte client 411 ' . ucfirst($username),
                        'codec' => 411,
                        'actif' => 1,
                        'debit' => 0.0,
                        'credit' => 0.0,
                        'club' => $default_section,
                        'saisie_par' => 'testadmin'
                    );
                    $this->db->insert('comptes', $compte_insert);
                }

                // 4. Create user roles per section: specific role + base 'user' role.
                // The base 'user' role (id=1) is required by _check_login_permission().
                $role_insert = array(
                    'user_id' => $user_id,
                    'types_roles_id' => $user_data['types_roles_id'],
                    'section_id' => $default_section,
                    'granted_at' => date('Y-m-d H:i:s')
                );
                $this->db->insert('user_roles_per_section', $role_insert);

                if ($user_data['types_roles_id'] != $types_roles['user']) {
                    $this->db->insert('user_roles_per_section', array(
                        'user_id' => $user_id,
                        'types_roles_id' => $types_roles['user'],
                        'section_id' => $default_section,
                        'granted_at' => date('Y-m-d H:i:s')
                    ));
                }

                $result['created']++;
                log_message('info', "Created legacy test user: $username (role_id={$user_data['role_id']})");

            } catch (Exception $e) {
                $result['errors'][] = "Erreur création {$user_data['username']}: " . $e->getMessage();
                log_message('error', "Failed to create legacy test user {$user_data['username']}: " . $e->getMessage());
            }
        }

        return $result;
    }


    /**
     * Test email sending form and handler.
     * GET: display the form (with optional flash messages)
     * POST: send email and redirect back with success/error flash
     */
    public function test_email() {
        $this->load->helper('email');
        $data = array(
            'title'   => 'Test email',
            'success' => $this->session->flashdata('email_test_success'),
            'error'   => $this->session->flashdata('email_test_error'),
            'debug'   => $this->session->flashdata('email_test_debug'),
            'to'      => '',
            'subject' => '',
            'body'    => '',
        );

        if ($this->input->post('send')) {
            $to      = extract_email(trim($this->input->post('to')));
            $subject = trim($this->input->post('subject'));
            $body    = trim($this->input->post('body'));

            // Keep form values for re-display on validation errors
            $data['to']      = $to;
            $data['subject'] = $subject;
            $data['body']    = $body;

            if (empty($to) || empty($subject) || empty($body)) {
                $data['error'] = 'Tous les champs sont obligatoires.';
            } elseif (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $data['error'] = 'Adresse email destinataire invalide : ' . htmlspecialchars($to);
            } else {
                $this->load->library('email');

                list($from, $from_name) = default_email_sender();

                $this->email->clear(true);
                $this->email->from($from, $from_name);
                gvv_info("MAIL admin test_email to=$to subject=$subject");
                $this->email->to($to);
                $this->email->subject($subject);
                $this->email->message(nl2br(htmlspecialchars($body)));

                if ($this->email->send()) {
                    $this->session->set_flashdata('email_test_success',
                        'Email envoyé avec succès à <strong>' . htmlspecialchars($to) . '</strong>.');
                } else {
                    $debug_info = $this->email->print_debugger();
                    $protocol   = $this->config->item('protocol');
                    $smtp_host  = $this->config->item('smtp_host');
                    $smtp_port  = $this->config->item('smtp_port');
                    $this->session->set_flashdata('email_test_error',
                        'Echec de l\'envoi. Protocole: <code>' . htmlspecialchars($protocol) . '</code>, '
                        . 'SMTP: <code>' . htmlspecialchars($smtp_host) . ':' . htmlspecialchars($smtp_port) . '</code>, '
                        . 'Expediteur: <code>' . htmlspecialchars($from) . '</code>.');
                    $this->session->set_flashdata('email_test_debug', nl2br(htmlspecialchars($debug_info)));
                }
                redirect('admin/test_email');
                return;
            }
        }

        $this->load->view('bs_header');
        $this->load->view('bs_menu');
        $this->load->view('bs_banner');
        $this->load->view('admin/bs_test_email', $data);
        $this->load->view('bs_footer');
    }

    /**
     * Test SMS sending form and handler.
     * GET: display the form (with optional flash messages)
     * POST: send SMS via Brevo and redirect back with success/error flash
     */
    public function test_sms() {
        $data = array(
            'title'   => 'Test SMS',
            'success' => $this->session->flashdata('sms_test_success'),
            'error'   => $this->session->flashdata('sms_test_error'),
            'phone'   => '',
            'message' => '',
        );

        if ($this->input->post('send')) {
            $phone   = trim($this->input->post('phone'));
            $message = trim($this->input->post('message'));

            $data['phone']   = $phone;
            $data['message'] = $message;

            if (empty($phone) || empty($message)) {
                $data['error'] = 'Tous les champs sont obligatoires.';
            } else {
                $this->load->library('brevo_sms_adapter');
                gvv_info("SMS admin test_sms to=$phone");
                $result = $this->brevo_sms_adapter->send($phone, $message);
                if ($result['ok']) {
                    $this->session->set_flashdata('sms_test_success',
                        'SMS envoyé avec succès au <strong>' . htmlspecialchars($phone) . '</strong>.');
                } else {
                    $this->session->set_flashdata('sms_test_error',
                        htmlspecialchars($result['error']));
                }
                redirect('admin/test_sms');
                return;
            }
        }

        $this->load->view('bs_header');
        $this->load->view('bs_menu');
        $this->load->view('bs_banner');
        $this->load->view('admin/bs_test_sms', $data);
        $this->load->view('bs_footer');
    }

    /**
     * Sauvegarde la base de données sur le serveur (sans téléchargement).
     * Utilisé par le bouton "Sauvegarder maintenant" de la page ressources système.
     */
    public function backup_server() {
        try {
            $filepath = $this->database->backup_to_server();
            $filename = basename($filepath);
            $this->session->set_flashdata('sysres_success', "Sauvegarde créée : <strong>" . htmlspecialchars($filename) . "</strong>");
        } catch (Exception $e) {
            $this->session->set_flashdata('sysres_error', "Échec de la sauvegarde : " . htmlspecialchars($e->getMessage()));
        }
        redirect('admin/system_resources');
    }

    /**
     * Affiche les ressources système du serveur (disque, CPU, mémoire, réseau, dernière sauvegarde).
     */
    public function system_resources() {
        $data = [];

        // Espace disque
        $disk_path = getcwd();
        $disk_free  = disk_free_space($disk_path);
        $disk_total = disk_total_space($disk_path);
        $disk_used  = $disk_total - $disk_free;
        $data['disk'] = [
            'total' => $disk_total,
            'used'  => $disk_used,
            'free'  => $disk_free,
            'pct'   => $disk_total > 0 ? round($disk_used / $disk_total * 100, 1) : 0,
        ];

        // Charge CPU
        $data['load'] = function_exists('sys_getloadavg') ? sys_getloadavg() : null;

        // Mémoire système depuis /proc/meminfo (Linux)
        $data['memory'] = [];
        if (is_readable('/proc/meminfo')) {
            $meminfo = file_get_contents('/proc/meminfo');
            preg_match('/MemTotal:\s+(\d+)/', $meminfo, $m);
            $mem_total = isset($m[1]) ? (int)$m[1] * 1024 : 0;
            preg_match('/MemAvailable:\s+(\d+)/', $meminfo, $m);
            $mem_avail = isset($m[1]) ? (int)$m[1] * 1024 : 0;
            $mem_used  = $mem_total - $mem_avail;
            $data['memory'] = [
                'total'     => $mem_total,
                'used'      => $mem_used,
                'available' => $mem_avail,
                'pct'       => $mem_total > 0 ? round($mem_used / $mem_total * 100, 1) : 0,
            ];
        }

        // Interfaces réseau depuis /proc/net/dev (Linux)
        $data['network'] = [];
        if (is_readable('/proc/net/dev')) {
            foreach (file('/proc/net/dev') as $line) {
                $line = trim($line);
                if (strpos($line, ':') === false) continue;
                list($iface, $stats) = explode(':', $line, 2);
                $iface = trim($iface);
                if ($iface === 'lo') continue;
                $v = preg_split('/\s+/', trim($stats));
                $data['network'][$iface] = [
                    'rx_bytes'  => isset($v[0]) ? (int)$v[0] : 0,
                    'tx_bytes'  => isset($v[8]) ? (int)$v[8] : 0,
                    'rx_errors' => isset($v[2]) ? (int)$v[2] : 0,
                    'tx_errors' => isset($v[10]) ? (int)$v[10] : 0,
                ];
            }
        }

        // Durée de fonctionnement depuis /proc/uptime (Linux)
        $data['uptime'] = null;
        if (is_readable('/proc/uptime')) {
            $sec   = (int)explode(' ', file_get_contents('/proc/uptime'))[0];
            $data['uptime'] = [
                'days'    => floor($sec / 86400),
                'hours'   => floor(($sec % 86400) / 3600),
                'minutes' => floor(($sec % 3600) / 60),
                'seconds' => $sec,
            ];
        }

        // Informations PHP
        $data['php'] = [
            'version'       => PHP_VERSION,
            'os'            => php_uname(),
            'memory_limit'  => ini_get('memory_limit'),
            'memory_usage'  => memory_get_usage(true),
            'peak_usage'    => memory_get_peak_usage(true),
            'max_exec_time' => ini_get('max_execution_time'),
            'upload_max'    => ini_get('upload_max_filesize'),
        ];

        // Dernière sauvegarde automatique
        $data['last_backup'] = null;
        $backupdir = gvv_backup_path();
        if (is_dir($backupdir)) {
            $files = glob($backupdir . '*.{zip,sql.gz,tar.gz}', GLOB_BRACE);
            if ($files) {
                $data['last_backup'] = max(array_map('filemtime', $files));
            }
        }

        load_last_view('admin/bs_system_resources', $data);
    }

    /**
     * Liste des utilisateurs actuellement connectés
     */
    public function connected_users() {
        $expiration = 4 * 3600;
        $since = time() - $expiration;

        $query = $this->db
            ->where('last_activity >', $since)
            ->order_by('last_activity', 'DESC')
            ->get('ci_sessions');

        $users = array();
        foreach ($query->result_array() as $row) {
            $session_data = @unserialize($row['user_data']);
            if (!is_array($session_data)) continue;
            if (empty($session_data['DX_logged_in'])) continue;

            $users[] = array(
                'username'      => isset($session_data['DX_username']) ? $session_data['DX_username'] : '?',
                'role'          => isset($session_data['DX_role_name']) ? $session_data['DX_role_name'] : '?',
                'ip_address'    => $row['ip_address'],
                'last_activity' => $row['last_activity'],
                'user_agent'    => $row['user_agent'],
            );
        }

        $data['connected_users'] = $users;
        $data['sess_expiration']  = $expiration;
        load_last_view('admin/connected_users', $data);
    }

    /**
     * AJAX: Toggle $config['locked'] in program.php
     */
    public function ajax_toggle_locked() {
        header('Content-Type: application/json');

        // Fichier du club en hébergement commun, application/config/ en instance
        require_once APPPATH . 'libraries/Contexte_club.php';
        $config_file = Contexte_club::actuel()->fichier_configuration_a_ecrire('program');
        $this->load->library('Config_file_writer');
        $writer = $this->config_file_writer;

        $current = $this->config->item('locked');
        if (!$writer->create($config_file) || !$writer->write($config_file, 'locked', !$current)) {
            echo json_encode(array('success' => false, 'message' => 'Impossible d\'écrire dans le fichier de configuration (' . $writer->error . ')'));
            return;
        }

        echo json_encode(array('success' => true, 'locked' => !$current));
    }
}
