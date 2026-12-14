<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Accueil de la console, opérateur connecté : clubs déclarés et leur statut.
 *
 * @var array $clubs clubs du registre (club, statut, adresse_principale,
 *      adresses, erreur : cause d'une déclaration invalide, sinon null,
 *      niveau_base : niveau de migration de sa base, ou erreur_base)
 * @var int $niveau_code niveau de migration attendu par le code
 * @var array[] $remises archives de remise (Retrait_club::archives())
 * @var array|null $message résultat de la dernière action
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
$badges = array('actif' => 'bg-success', 'desactive' => 'bg-secondary');
$nb_actifs = count(array_filter($clubs, function ($c) {
    return $c['erreur'] === null && $c['statut'] === 'actif';
}));
?>
<?php $this->load->view('plateforme/bs_message', array('message' => isset($message) ? $message : null)); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <p class="lead mb-0" id="accueil_console"><?= $e($this->lang->line('plateforme_accueil')) ?></p>
    <a class="btn btn-primary" href="<?= $e(site_url('plateforme/ajout')) ?>" id="bouton_ajout"><?= $e($this->lang->line('plateforme_nav_ajout')) ?></a>
</div>

<h2 class="h5 mt-4"><?= $e($this->lang->line('plateforme_clubs_declares')) ?>
    <span class="badge bg-success" id="nb_clubs_actifs"><?= $e(sprintf($this->lang->line('plateforme_nb_actifs'), $nb_actifs)) ?></span></h2>
<?php if (!$clubs): ?>
    <p class="text-muted" id="aucun_club"><?= $e($this->lang->line('plateforme_cli_aucun_club')) ?></p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-striped table-sm align-middle bg-white" id="clubs">
            <thead>
                <tr>
                    <th scope="col"><?= $e($this->lang->line('plateforme_club_identifiant')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_club_statut')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_club_adresse_principale')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_club_adresses_secondaires')) ?></th>
                    <th scope="col"><?= $e($this->lang->line('plateforme_niveau_base')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clubs as $c): ?>
                    <?php if ($c['erreur'] !== null): ?>
                        <tr data-club="<?= $e($c['club']) ?>" data-statut="invalide">
                            <td><?= $e($c['club']) ?></td>
                            <td><span class="badge bg-danger"><?= $e($this->lang->line('plateforme_statut_invalide')) ?></span></td>
                            <td colspan="3" class="text-danger small"><?= $e($c['erreur']) ?></td>
                        </tr>
                    <?php else: ?>
                        <tr data-club="<?= $e($c['club']) ?>" data-statut="<?= $e($c['statut']) ?>">
                            <td><a href="<?= $e(site_url('plateforme/fiche/' . $c['club'])) ?>"><?= $e($c['club']) ?></a></td>
                            <td><span class="badge <?= isset($badges[$c['statut']]) ? $badges[$c['statut']] : 'bg-warning text-dark' ?>"><?= $e($this->lang->line('plateforme_statut_' . $c['statut']) ?: $c['statut']) ?></span></td>
                            <td><a href="<?= $e($c['adresse_principale']) ?>" target="_blank" rel="noopener noreferrer"
                                   title="<?= $e(sprintf($this->lang->line('plateforme_ouvrir_club'), $c['club'])) ?>"><?= $e($c['adresse_principale']) ?></a></td>
                            <td><?= $e(implode(', ', array_slice($c['adresses'], 1)) ?: '-') ?></td>
                            <td class="niveau_base">
                                <?php if ($c['erreur_base'] !== null): ?>
                                    <span class="badge bg-danger" title="<?= $e($c['erreur_base']) ?>"><?= $e($this->lang->line('plateforme_base_inaccessible')) ?></span>
                                <?php elseif ($c['niveau_base'] === $niveau_code): ?>
                                    <?= $e($c['niveau_base']) ?>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark" title="<?= $e(sprintf($this->lang->line('plateforme_niveau_attendu'), $niveau_code)) ?>"><?= $e($c['niveau_base']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($remises): ?>
    <h2 class="h5 mt-4" id="remises_titre"><?= $e($this->lang->line('plateforme_remises_titre')) ?></h2>
    <p class="text-muted small"><?= $e($this->lang->line('plateforme_remises_aide')) ?></p>
    <?php $this->load->view('plateforme/bs_remises', array('remises' => $remises, 'avec_club' => true)); ?>
<?php endif;
