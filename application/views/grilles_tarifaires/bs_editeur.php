<!-- VIEW: application/views/grilles_tarifaires/bs_editeur.php -->
<?php
/**
 * Éditeur d'une version : un onglet par grille, dessiné par
 * assets/javascript/grilles_tarifaires.js
 *
 * @var array  $grille     version, avec ses lignes (enregistrées ou saisies)
 * @var string $empreinte  contenu enregistré lors de l'affichage
 * @var array  $erreurs    motifs du refus du dernier enregistrement
 * @var bool   $modifiable
 * @var string $section    nom de la section, ou « commune »
 * @var array  $connus     types_vol, machines, produits
 */
$options = function ($valeurs) {
    $liste = array();
    foreach ($valeurs as $valeur => $texte) {
        $liste[] = array((string) $valeur, (string) $texte);
    }
    return $liste;
};
$textes = array();
foreach (array('tous', 'oui', 'non', 'ajouter', 'monter', 'descendre',
    'retirer', 'vide', 'cas_ajouter', 'valide', 'controle_impossible',
    'col_type_vol', 'col_double_commande', 'col_machine', 'col_produit',
    'col_defaut', 'col_quantite', 'col_libelle', 'col_facture_a',
    'col_prix_nul', 'choisir', 'aucun_defaut') as $cle) {
    $textes[$cle] = $this->lang->line('grilles_ed_' . $cle);
}
$domaine = $grille['domaine'];
$grilles = array();
foreach (array_keys(Grilles_vocabulaire::COMPOSANTES[$domaine]) as $cle) {
    $sources = array();
    foreach (Grilles_vocabulaire::sources($domaine, $cle) as $source) {
        $sources[$source] = $this->lang->line('grilles_source_' . $source);
    }
    $grilles[] = array('cle' => $cle,
        'nom' => $this->lang->line('grilles_composante_' . $cle),
        'aide' => $this->lang->line('grilles_aide_' . $cle),
        'sources' => $options($sources));
}
$editeur = array(
    'modifiable' => $modifiable,
    'saisieRefusee' => (bool) $erreurs,
    'controle' => site_url('grilles_tarifaires/controler/' . $grille['id']),
    'grilles' => $grilles,
    'types' => $options($connus['types_vol']),
    'machines' => $options(array_combine($connus['machines'], $connus['machines'])),
    'produits' => $options(array_combine($connus['produits'], $connus['produits'])),
    'quantites' => $options(array(
        'duree' => $this->lang->line('grilles_quantite_duree'),
        'fixe' => $this->lang->line('grilles_quantite_fixe'))),
    'facture_a' => $options(array(
        'payeur' => $this->lang->line('grilles_facture_payeur'),
        'pilote' => $this->lang->line('grilles_facture_pilote'))),
    'lignes' => $grille['lignes'],
    'textes' => $textes,
);
?>
<div id="body" class="body container-fluid">
<p class="mb-2"><a href="<?= site_url('grilles_tarifaires/page') ?>" class="btn btn-outline-primary btn-sm">
    <i class="fas fa-arrow-left me-1"></i><?= $this->lang->line('grilles_retour') ?></a></p>
<h3><?= $this->lang->line('grilles_titre') ?> —
    <?= sprintf($this->lang->line('grilles_version'), $grille['version']) ?>
    <span class="fs-6" id="grilles-statut"><?php $this->load->view('grilles_tarifaires/bs_statut', array('statut' => $grille['statut'])); ?></span></h3>
<p><?= $this->lang->line('grilles_section') ?> : <strong><?= htmlspecialchars($section) ?></strong></p>
<?php $this->load->view('grilles_tarifaires/bs_compte_rendu'); ?>
<?php foreach ($erreurs as $erreur): ?>
<div class="alert alert-danger alert-dismissible fade show grilles-refus" role="alert">
    <?= htmlspecialchars($erreur) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endforeach; ?>

<form method="post" id="grilles-form" action="<?= site_url('grilles_tarifaires/enregistrer/' . $grille['id']) ?>">
    <input type="hidden" name="empreinte" value="<?= htmlspecialchars($empreinte) ?>">
    <input type="hidden" name="lignes" id="grilles-lignes">
    <fieldset <?= $modifiable ? '' : 'disabled' ?>>
    <div class="row g-2 mb-3">
        <div class="col-auto">
            <label class="form-label" for="grilles-date"><?= $this->lang->line('grilles_date_effet') ?></label>
            <input type="date" class="form-control" name="date_effet" id="grilles-date" required value="<?= htmlspecialchars($grille['date_effet']) ?>">
        </div>
        <div class="col-12 col-md-6">
            <label class="form-label" for="grilles-commentaire"><?= $this->lang->line('grilles_commentaire') ?></label>
            <input type="text" class="form-control" name="commentaire" id="grilles-commentaire" maxlength="255" value="<?= htmlspecialchars((string) $grille['commentaire']) ?>">
        </div>
    </div>
    </fieldset>
    <ul class="nav nav-tabs" id="grilles-onglets"></ul>
    <div class="gvv-tab-sheet mb-3" id="grilles-feuille"></div>
    <div id="grilles-controle" aria-live="polite"></div>
    <p><a class="btn btn-outline-primary btn-sm" id="grilles-simuler" href="<?= site_url('grilles_tarifaires/simulateur/' . $grille['id']) ?>"><i class="fas fa-calculator"></i> <?= $this->lang->line('grilles_simuler_enregistree') ?></a></p>
    <?php if ($modifiable): ?>
    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="submit" class="btn btn-primary" id="grilles-enregistrer"><i class="fas fa-save"></i> <?= $this->lang->line('grilles_enregistrer') ?></button>
        <button type="submit" name="activer" value="1" class="btn btn-success" id="grilles-activer" disabled
            data-confirmer="<?= htmlspecialchars($this->lang->line('grilles_activer_question')) ?>"><i class="fas fa-check"></i> <?= $this->lang->line('grilles_activer') ?></button>
    </div>
    <p class="form-text"><?= $this->lang->line('grilles_activer_aide') ?></p>
    <?php endif; ?>
</form>
</div>
<?php $this->load->view('grilles_tarifaires/bs_confirmation'); ?>
<script type="application/json" id="grilles-donnees"><?= json_encode($editeur, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= js_url('grilles_tarifaires') ?>"></script>
