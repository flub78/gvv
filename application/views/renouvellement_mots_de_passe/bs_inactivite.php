<?php
/**
 * Vue partielle : délai d'inactivité au-delà duquel un mot de passe est
 * invalidé.
 *
 * $inactivite (mois, ou null si la règle est arrêtée), $h, $l
 */
?>
<h4 class="mt-4"><?= $l('inactifs') ?></h4>
<p><?= $l('inactif_aide') ?></p>
<p id="etat_inactivite"><strong><?= $inactivite === null ? $l('inactif_arret') : sprintf($l('inactif_actif'), $inactivite) ?></strong></p>
<?= form_open('renouvellement_mots_de_passe/inactifs', array('id' => 'form_inactivite')) ?>
<label for="mois_inactivite"><?= $l('inactif_delai') ?></label>
<input type="number" class="form-control form-control-sm d-inline-block" style="width:5rem;" name="mois_inactivite" id="mois_inactivite" min="<?= Comptes_inactifs::MOIS_MIN ?>" max="<?= Comptes_inactifs::MOIS_MAX ?>" value="<?= $inactivite === null ? Comptes_inactifs::MOIS_PROPOSE : $inactivite ?>">
<?= $l('mois') ?>
<button type="submit" class="btn btn-primary btn-sm ms-2" id="voir_inactifs"><?= $l('inactif_voir') ?></button>
<?php if ($inactivite !== null): ?>
<button type="submit" class="btn btn-outline-danger btn-sm" id="arreter_inactivite" name="arreter" value="1" formnovalidate formaction="<?= site_url('renouvellement_mots_de_passe/definir_inactivite') ?>"><?= $l('inactif_arreter') ?></button>
<?php endif; ?>
<?= form_close() ?>
