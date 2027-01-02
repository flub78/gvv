// @ts-check
/**
 * Les listes affichent l'année en cours, vide en janvier. Les tests qui ont
 * besoin de données existantes consultent l'année précédente, complète.
 */
const ANNEE_PRECEDENTE = String(new Date().getFullYear() - 1);

/** Choisit l'année précédente dans la liste affichée, comme un utilisateur */
async function choisirAnneePrecedente(page) {
  await Promise.all([
    page.waitForEvent('load'),
    page.selectOption('#year_selector', ANNEE_PRECEDENTE),
  ]);
}

module.exports = { ANNEE_PRECEDENTE, choisirAnneePrecedente };
