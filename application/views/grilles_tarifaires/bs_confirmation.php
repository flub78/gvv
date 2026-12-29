<!-- Confirmation des formulaires et boutons marqués data-confirmer -->
<div class="modal fade" id="grilles-confirmation" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-body" id="grilles-question"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= $this->lang->line('grilles_annuler') ?></button>
        <button type="button" class="btn btn-primary" id="grilles-confirmer"><?= $this->lang->line('grilles_confirmer') ?></button>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
    'use strict';
    var enAttente = null;
    document.addEventListener('submit', function (e) {
        var bouton = e.submitter;
        var question = (bouton && bouton.dataset.confirmer)
            || e.target.dataset.confirmer;
        if (!question || enAttente === 'confirme') {
            return;
        }
        e.preventDefault();
        enAttente = {formulaire: e.target, bouton: bouton};
        document.getElementById('grilles-question').textContent = question;
        bootstrap.Modal.getOrCreateInstance(
            document.getElementById('grilles-confirmation')).show();
    });
    document.getElementById('grilles-confirmer').addEventListener('click',
        function () {
            var a = enAttente;
            enAttente = 'confirme';
            a.formulaire.requestSubmit(a.bouton);
        });
}());
</script>
