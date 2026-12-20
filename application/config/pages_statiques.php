<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Pages statiques (doc/design_notes/pages_statiques_design.md)
 */

// Taille maximale d'une image jointe à une page, en kilo-octets
$config['pages_image_max_ko'] = 5120;

// Taille maximale du contenu décompressé d'une archive importée, en
// kilo-octets : le texte et les images sont lus en mémoire avant d'être
// écrits
$config['pages_import_max_ko'] = 51200;
