<?php
/**
 * Cartes des corrections des données du club (EF16) : réouverture
 * d'exercice, dates de gel, fusion et renommage de membres.
 *
 * Variable : $cartes, liste parmi 'decloture', 'dates_gel', 'fusion', 'renommer'.
 * Le droit d'y accéder est vérifié par la page qui inclut la vue et par
 * chaque fonction.
 */
$definitions = array(
    'decloture' => array('fas fa-unlock text-danger', 'border-danger', 'db_card_decloture', 'db_desc_decloture', 'comptes/decloture', 'btn-danger'),
    'dates_gel' => array('fas fa-calendar-alt text-danger', 'border-danger', 'db_card_freeze_date_edit', 'db_desc_freeze_date_edit', 'dates_gel/page', 'btn-danger'),
    'fusion'    => array('fas fa-code-branch text-danger', 'border-danger', 'db_card_fusion_membres', 'db_desc_fusion_membres', 'membres_fusion', 'btn-danger'),
    'renommer'  => array('fas fa-wrench text-primary', 'border-primary', 'db_card_rename_member', 'db_desc_rename_member', 'membres/renommer', 'btn-primary'),
);
foreach ($cartes as $carte):
    list($icone, $bordure, $titre, $description, $adresse, $bouton) = $definitions[$carte];
?>
        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
            <div class="sub-card text-center <?= $bordure ?>">
                <i class="<?= $icone ?>"></i>
                <div class="card-title"><?= $this->lang->line($titre) ?></div>
                <div class="card-text text-muted"><?= $this->lang->line($description) ?></div>
                <a href="<?= controller_url($adresse) ?>" class="btn <?= $bouton ?> btn-sm"><?= $this->lang->line('db_btn_acceder') ?></a>
            </div>
        </div>
<?php endforeach; ?>
