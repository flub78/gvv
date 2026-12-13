<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Journal des connexions et des actions de la console, le plus récent en
 * premier.
 *
 * @var array[] $entrees date, ip, action, club, resultat
 * @var int $nombre nombre maximal d'entrées affichées
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
/** Date du journal (ISO 8601, avec son décalage) à l'heure locale ; telle quelle si illisible */
$date_locale = function ($iso) {
    if ($iso === '') {
        return '';
    }
    try {
        return (new DateTime($iso))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d/m/Y H:i:s');
    } catch (Exception $ex) {
        return $iso;
    }
};
?>
<h1 class="h4"><?= $e($this->lang->line('plateforme_journal_titre')) ?></h1>
<?php if (!$entrees): ?>
    <p class="text-muted" id="journal_vide"><?= $e($this->lang->line('plateforme_journal_vide')) ?></p>
<?php else: ?>
    <p class="text-muted small"><?= $e(sprintf($this->lang->line('plateforme_journal_aide'), $nombre)) ?></p>
    <div class="table-responsive">
        <table class="table table-striped table-sm bg-white" id="journal">
            <thead>
                <tr>
                    <th scope="col"><?= $e($this->lang->line('plateforme_journal_date')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_journal_ip')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_journal_action')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_journal_club')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_journal_resultat')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entrees as $entree): ?>
                    <tr>
                        <td><?= $e($date_locale(isset($entree['date']) ? (string) $entree['date'] : '')) ?></td>
                        <?php foreach (array('ip', 'action', 'club', 'resultat') as $cle): ?>
                            <td><?= $e(isset($entree[$cle]) ? (string) $entree[$cle] : '') ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif;
