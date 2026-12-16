<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');
/*
 * Informations sur l'installation, les données et la plateforme, comme
 * « gvvctl info ». Chaque point à corriger est signalé.
 *
 * @var array $etat Etat_plateforme::lire()
 * @var array $code repertoire, commit, migration, php
 * @var array|null $message résultat de la dernière action
 * @var string $jeton
 */
$e = function ($texte) {
    return htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
};
$l = function ($cle) {
    return $this->lang->line($cle);
};
/** Une ligne : libellé, valeur, et signalement si elle est à corriger */
$ligne = function ($cle, $libelle, $valeur, $probleme = false) use ($e, $l) {
    return '<tr data-info="' . $cle . '"' . ($probleme ? ' class="table-warning"' : '') . '><th scope="row" class="w-25">' . $e($libelle) . '</th><td>'
        . $e($valeur) . ($probleme ? ' <span class="badge bg-warning text-dark">' . $e($l('plateforme_info_a_corriger')) . '</span>' : '')
        . '</td></tr>';
};
?>
<h1 class="h4"><?= $e($l('plateforme_informations_titre')) ?></h1>
<?php $this->load->view('plateforme/bs_message', array('message' => $message)); ?>

<h2 class="h6 mt-4"><?= $e($l('plateforme_info_code')) ?></h2>
<table class="table table-sm bg-white" id="info_code">
    <?= $ligne('repertoire', $l('plateforme_info_repertoire'), $code['repertoire']) ?>
    <?= $ligne('version', $l('plateforme_info_version'), $code['commit'] !== '' ? $code['commit'] : '-') ?>
    <?= $ligne('schema', $l('plateforme_info_schema'), sprintf($l('plateforme_info_schema_valeur'), $code['migration'])) ?>
    <?= $ligne('php', 'PHP', $code['php']) ?>
</table>

<h2 class="h6 mt-4"><?= $e($l('plateforme_info_donnees')) ?></h2>
<table class="table table-sm bg-white" id="info_donnees">
    <?php if ($etat['mode'] === 'historique'): ?>
        <?= $ligne('mode', $l('plateforme_info_mode'), $l('plateforme_mode_historique')) ?>
    <?php else: ?>
        <?= $ligne('mode', $l('plateforme_info_mode'), $etat['mode'] === 'instance'
            ? sprintf($l('plateforme_mode_instance'), $etat['club_instance']) : $l('plateforme_mode_commun')) ?>
        <?= $etat['racine_existe']
            ? $ligne('racine', $l('plateforme_info_racine'), $etat['racine'] . '  (' . $etat['racine_droits'] . ')')
            : $ligne('racine', $l('plateforme_info_racine'), sprintf($l('plateforme_info_racine_absente'), $etat['racine']), true) ?>
    <?php endif; ?>
</table>

<?php if ($etat['mode'] === 'commun'):
    $p = $etat['plateforme'];
    $c = $etat['clubs'];
    $i = $etat['index'];
?>
<h2 class="h6 mt-4"><?= $e($l('plateforme_info_plateforme')) ?></h2>
<table class="table table-sm bg-white" id="info_plateforme">
    <?php if ($p['etat'] === 'ok'): ?>
        <?= $ligne('declaration', $l('plateforme_info_declaration'), $p['fichier']) ?>
        <?= $ligne('console', $l('plateforme_info_adresse_console'), $p['adresse_console']) ?>
        <?= $ligne('mot_de_passe', $l('plateforme_info_mdp'),
            $l($p['mot_de_passe_defini'] ? 'plateforme_info_mdp_defini' : 'plateforme_info_mdp_non_defini'), !$p['mot_de_passe_defini']) ?>
    <?php else: ?>
        <?= $ligne('declaration', $l('plateforme_info_declaration'), $p['etat'] === 'absent'
            ? sprintf($l('plateforme_info_declaration_absente'), $p['fichier'])
            : sprintf($l('plateforme_info_declaration_invalide'), $p['erreur']), true) ?>
    <?php endif; ?>
    <?= $ligne('clubs', $l('plateforme_info_clubs'), sprintf($l('plateforme_info_clubs_resume'),
        $c['actifs'], $c['desactives'], count($c['invalides'])) . ($c['invalides'] ? ' : ' . implode(', ', $c['invalides']) : ''),
        $c['invalides'] || $c['total'] === 0) ?>
    <?php
    switch ($i['etat']) {
        case 'en_retard':
            echo $ligne('index', $l('plateforme_info_index'), $l('plateforme_info_index_en_retard'), true);
            break;
        case 'erreurs':
            echo $ligne('index', $l('plateforme_info_index'), sprintf($l('plateforme_info_index_erreurs'), $i['adresses']), true);
            break;
        case 'illisible':
            echo $ligne('index', $l('plateforme_info_index'), sprintf($l('plateforme_info_index_illisible'), $i['erreur']), true);
            break;
        default:
            echo $ligne('index', $l('plateforme_info_index'), sprintf($l('plateforme_info_index_a_jour'), $i['adresses']));
    }
    ?>
    <?= $etat['config_commune']
        ? $ligne('config_commune', $l('plateforme_info_config_commune'), sprintf($l('plateforme_info_config_commune_restes'),
            Config_commune::resume($etat['config_commune'])), true)
        : $ligne('config_commune', $l('plateforme_info_config_commune'), $l('plateforme_info_config_commune_propre')) ?>
    <?= $ligne('journal', $l('plateforme_info_journal'), $etat['journal']) ?>
</table>

<?= form_open('plateforme/regenerer_index', array('id' => 'form_index')) ?>
    <input type="hidden" name="jeton" value="<?= $e($jeton) ?>">
    <p class="text-muted small"><?= $e($l('plateforme_index_aide')) ?></p>
    <button type="submit" class="btn btn-outline-primary"><?= $e($l('plateforme_regenerer_index')) ?></button>
<?= form_close() ?>
<?php endif;
