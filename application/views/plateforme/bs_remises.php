<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Archives de remise : téléchargement, et suppression une fois remises.
 *
 * @var array[] $remises Retrait_club::archives()
 * @var bool $avec_club colonne du club (accueil) ou non (fiche du club)
 * @var string $jeton
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
?>
<div class="table-responsive mt-3">
    <table class="table table-sm align-middle bg-white remises">
        <thead>
            <tr>
                <?php if ($avec_club): ?><th scope="col"><?= $e($this->lang->line('plateforme_journal_club')) ?></th><?php endif; ?>
                <th scope="col"><?= $e($this->lang->line('plateforme_remise_archive')) ?></th>
                <th scope="col"><?= $e($this->lang->line('plateforme_remise_taille')) ?></th>
                <th scope="col"></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($remises as $r): ?>
                <tr data-archive="<?= $e($r['archive']) ?>">
                    <?php if ($avec_club): ?><td><?= $e($r['club']) ?></td><?php endif; ?>
                    <td><a href="<?= $e(site_url('plateforme/telecharger_remise/' . $r['archive'])) ?>" class="telecharger"><?= $e($r['archive']) ?></a></td>
                    <td><?= $e(Retrait_club::taille_lisible($r['taille'])) ?></td>
                    <td>
                        <?= form_open('plateforme/supprimer_remise/' . $r['archive'], array('class' => 'd-flex gap-2 align-items-center supprimer_remise')) ?>
                            <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="remise_confirmee" value="1" id="remise_<?= $e(md5($r['archive'])) ?>">
                                <label class="form-check-label small" for="remise_<?= $e(md5($r['archive'])) ?>"><?= $e($this->lang->line('plateforme_remise_confirmee')) ?></label>
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-danger"><?= $e($this->lang->line('plateforme_supprimer_remise')) ?></button>
                        <?= form_close() ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
