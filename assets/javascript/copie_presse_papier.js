/**
 * Copie d'un texte dans le presse-papier.
 *
 * Le presse-papier asynchrone n'existe qu'en HTTPS : ailleurs, ou s'il
 * refuse, le texte est sélectionné dans une zone cachée puis copié.
 *
 * @param {string} texte
 * @return {Promise<boolean>} vrai si la copie a réussi
 */
function gvvCopierTexte(texte) {
    function parSelection() {
        var t = document.createElement('textarea');
        t.value = texte;
        t.style.position = 'fixed';
        t.style.opacity = '0';
        document.body.appendChild(t);
        t.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(t);
        return ok;
    }
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(texte).then(function () {
            return true;
        }, parSelection);
    }
    return Promise.resolve(parSelection());
}
