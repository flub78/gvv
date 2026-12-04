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
 * Envoi d'un fichier du club au navigateur.
 *
 * Seul chemin entre un fichier et le navigateur (conception détaillée
 * multi-clubs §1.4). Le contrôleur du module l'appelle après avoir vérifié
 * les droits sur l'enregistrement auquel le fichier appartient.
 *
 * Seuls les PDF et les images matricielles sont affichés dans le navigateur ;
 * tout autre contenu (HTML, SVG...) est téléchargé, pour qu'un fichier déposé
 * ne puisse pas exécuter de script dans la session de celui qui l'ouvre.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class File_response {

    /** Types affichables dans le navigateur ; les autres sont téléchargés */
    const INLINE_MIME_TYPES = array(
        'application/pdf', 'image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png',
        'image/gif', 'image/webp', 'image/bmp', 'image/avif', 'image/tiff',
    );

    /**
     * Envoie le fichier désigné par une référence enregistrée en base.
     *
     * @param string $type      type de fichier (uploads, storage, backups, logs...)
     * @param string $reference référence (forme canonique ou historique)
     * @param array  $options   filename : nom proposé au navigateur (défaut :
     *                          nom du fichier) ; mime : type du contenu (défaut :
     *                          détecté) ; inline : afficher plutôt que télécharger,
     *                          pour un type affichable (défaut true) ;
     *                          svg : afficher aussi une image SVG, sous une
     *                          politique de sécurité qui n'autorise aucun
     *                          script ni chargement (défaut false)
     * @return bool false si le fichier est absent ou la référence invalide :
     *              rien n'a été envoyé, le contrôleur répond (404, message)
     */
    public function send($type, $reference, array $options = array()) {
        $path = gvv_file_path($type, $reference);
        if ($path === null || !is_file($path)) {
            return false;
        }

        $etag = '"' . dechex(filemtime($path)) . '-' . dechex(filesize($path)) . '"';
        header('Cache-Control: private, max-age=86400');
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');
        $if_none_match = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim($_SERVER['HTTP_IF_NONE_MATCH']) : '';
        if ($if_none_match === $etag) {
            http_response_code(304);
            return true;
        }

        $mime = !empty($options['mime']) ? $options['mime'] : '';
        if ($mime === '' || $mime === 'application/octet-stream') {
            $detected = function_exists('mime_content_type') ? @mime_content_type($path) : false;
            $mime = $detected ? $detected : 'application/octet-stream';
        }
        $mime = strtolower(trim(explode(';', $mime)[0]));

        $inline = !isset($options['inline']) || $options['inline'];
        if ($mime === 'image/svg+xml' && !empty($options['svg'])) {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        } elseif (!in_array($mime, self::INLINE_MIME_TYPES, true)) {
            $mime = 'application/octet-stream';
            $inline = false;
        }

        $filename = isset($options['filename']) && $options['filename'] !== ''
            ? $options['filename'] : basename($path);
        $filename = str_replace(array('"', '\\', "\r", "\n"), '', basename((string) $filename));

        // Les tampons de sortie retiendraient tout le fichier en mémoire
        // (sauvegardes volumineuses) : on les vide avant l'envoi.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        // Nom ASCII pour les anciens clients, nom exact en UTF-8 (RFC 6266)
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"'
            . ($ascii !== $filename ? "; filename*=UTF-8''" . rawurlencode($filename) : ''));
        header('Content-Length: ' . filesize($path));
        readfile($path);
        return true;
    }
}
