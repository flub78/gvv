/**
 * Ce que le club testé a ou n'a pas, pour les tests qui ne s'appliquent
 * qu'à certains clubs : plusieurs sections, un formulaire propre au club.
 *
 * Un tel test est sauté, avec un motif lisible dans le rapport, quand le
 * club ne s'y prête pas. Il reste exécuté sur les clubs qui s'y prêtent.
 *
 *   test.beforeAll(async () => {
 *     test.skip(...await sansPlusieursSections());
 *   });
 */
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./gvv-config');

async function requete(sql, params = []) {
  const connexion = await mysql.createConnection(DB_CONFIG);
  try {
    const [lignes] = await connexion.query(sql, params);
    return lignes;
  } finally {
    await connexion.end();
  }
}

/** Noms des sections du club, sans la section « toutes sections » (id 0) */
async function sectionsDuClub() {
  const lignes = await requete('SELECT nom FROM sections WHERE id <> 0 ORDER BY id');
  return lignes.map((l) => l.nom);
}

/**
 * Arguments de test.skip() : sauter si le club a moins de deux sections.
 * @returns {Promise<[boolean, string]>}
 */
async function sansPlusieursSections() {
  const sections = await sectionsDuClub();
  return [sections.length < 2,
    `le club n'a qu'une section (${sections.join(', ') || 'aucune'})`];
}

/**
 * Arguments de test.skip() : sauter si l'une des sections nommées manque.
 * @param {...string} noms noms des sections dont le test a besoin
 * @returns {Promise<[boolean, string]>}
 */
async function sansSections(...noms) {
  const sections = await sectionsDuClub();
  const manquantes = noms.filter((n) => !sections.includes(n));
  return [manquantes.length > 0,
    `le club n'a pas de section ${manquantes.join(', ')}`];
}

/**
 * Arguments de test.skip() : sauter si le formulaire n'est pas installé.
 * @param {string} code code du formulaire
 * @returns {Promise<[boolean, string]>}
 */
async function sansFormulaire(code) {
  const lignes = await requete('SELECT id FROM forms WHERE code = ?', [code]);
  return [lignes.length === 0, `le formulaire ${code} n'est pas installé`];
}

/**
 * La section demandée si le club l'a, sinon sa première section (hors id 0) :
 * pour les tests écrits pour les sections d'Abbeville qui s'appliquent aussi
 * à un club d'une seule section.
 * @param {number|string} id identifiant de section voulu
 * @returns {Promise<number>}
 */
async function sectionOuPremiere(id) {
  const lignes = await requete(
    'SELECT id FROM sections WHERE id <> 0 ORDER BY id = ? DESC, id LIMIT 1', [id]);
  return lignes[0].id;
}

/**
 * Le club n'a aucune section qui gère des planeurs ou des avions : les pages
 * d'analyse des vols y affichent un message au lieu de leurs tableaux.
 * @returns {Promise<[boolean, string]>}
 */
async function sansSectionDeVol() {
  const lignes = await requete(
    'SELECT id FROM sections WHERE gestion_planeurs = 1 OR gestion_avions = 1');
  return [lignes.length === 0,
    "aucune section du club ne gère de planeurs ni d'avions"];
}

module.exports = {
  sectionsDuClub, sansPlusieursSections, sansSections, sansFormulaire,
  sectionOuPremiere, sansSectionDeVol,
};
