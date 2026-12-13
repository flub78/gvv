<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Message de la console, dans une alerte que l'opérateur peut fermer.
 *
 * @var array|null $message niveau Bootstrap (info, warning, danger), texte
 */
if (!empty($message)): ?>
<div class="alert alert-<?= htmlspecialchars($message[0], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert" id="message_console">
    <?= htmlspecialchars($message[1], ENT_QUOTES, 'UTF-8') ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
</div>
<?php endif;
