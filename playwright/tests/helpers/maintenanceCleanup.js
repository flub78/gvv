/**
 * Nettoyage des données créées par les tests du module maintenance.
 *
 * Un programme d'entretien créé par un test entraîne ses sections et tâches,
 * les dossiers ouverts avec lui (y compris sur un aéronef réel du club), leurs
 * opérations et réalisations, et les documents archivés déposés (versions du
 * programme, comptes rendus) avec leurs fichiers. Un équipement créé par un
 * test entraîne les dossiers ouverts dessus.
 *
 * Les specs notent ce qu'elles créent et appellent ces fonctions en afterAll,
 * y compris quand le test a échoué en cours de route.
 */
const fs = require('fs');
const path = require('path');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./gvv-config');
const { clubPath } = require('./gvvPaths');

/** Liste « ?, ?, ? » pour une clause IN */
const marks = (values) => values.map(() => '?').join(', ');

async function ids(connection, sql, params) {
  const [rows] = await connection.query(sql, params);
  return rows.map((row) => row.id);
}

/**
 * Supprime des dossiers, leurs réalisations et opérations.
 * @returns {Promise<number[]>} documents archivés joints aux opérations
 */
async function removeDossiers(connection, dossierIds) {
  if (!dossierIds.length) return [];
  const [ops] = await connection.query(
    `SELECT id, document_id FROM maintenance_operations WHERE dossier_id IN (${marks(dossierIds)})`, dossierIds);
  const opIds = ops.map((op) => op.id);
  if (opIds.length) {
    await connection.query(`DELETE FROM maintenance_realisations WHERE operation_id IN (${marks(opIds)})`, opIds);
    await connection.query(`DELETE FROM maintenance_operations WHERE id IN (${marks(opIds)})`, opIds);
  }
  await connection.query(`DELETE FROM maintenance_dossiers WHERE id IN (${marks(dossierIds)})`, dossierIds);
  return ops.map((op) => op.document_id).filter(Boolean);
}

/**
 * Supprime des documents archivés, leurs versions précédentes et leurs
 * fichiers. Les plus récents d'abord : une version désigne la précédente.
 */
async function removeDocuments(connection, documentIds) {
  const pending = [...new Set(documentIds)];
  const ordered = [];
  while (pending.length) {
    const id = pending.shift();
    if (ordered.includes(id)) continue;
    ordered.push(id);
    const [rows] = await connection.query('SELECT previous_version_id FROM archived_documents WHERE id = ?', [id]);
    if (rows.length && rows[0].previous_version_id) pending.push(rows[0].previous_version_id);
  }
  for (const id of ordered) {
    const [rows] = await connection.query('SELECT file_path FROM archived_documents WHERE id = ?', [id]);
    if (!rows.length) continue;
    await connection.query('DELETE FROM maintenance_bulletin_statuts WHERE archived_document_id = ?', [id]);
    await connection.query('DELETE FROM archived_documents WHERE id = ?', [id]);
    if (rows[0].file_path) {
      // Référence relative aux fichiers déposés, ou forme historique « uploads/… »
      const file = clubPath('uploads', rows[0].file_path.replace(/^\.?\/?uploads\//, ''));
      // Vignette générée à côté d'un PDF déposé
      const thumb = path.join(path.dirname(file), 'thumb_' + path.basename(file, path.extname(file)) + '.jpg');
      for (const f of [file, thumb]) {
        try {
          fs.unlinkSync(f);
        } catch (e) {
          if (e.code !== 'ENOENT') console.warn(`[maintenanceCleanup] ${f} non supprimé : ${e.message}`);
        }
      }
    }
  }
}

/**
 * Supprime des programmes d'entretien désignés par leur code, et tout ce qui
 * en dépend.
 * @param {string[]} codes
 */
async function removeProgrammes(codes) {
  if (!codes.length) return;
  const connection = await mysql.createConnection(DB_CONFIG);
  try {
    const [programmes] = await connection.query(
      `SELECT id, document_id FROM maintenance_programmes WHERE code IN (${marks(codes)})`, codes);
    const programmeIds = programmes.map((p) => p.id);
    if (!programmeIds.length) return;
    const dossierIds = await ids(connection,
      `SELECT id FROM maintenance_dossiers WHERE programme_id IN (${marks(programmeIds)})`, programmeIds);
    const documents = await removeDossiers(connection, dossierIds);
    const sectionIds = await ids(connection,
      `SELECT id FROM maintenance_programme_sections WHERE programme_id IN (${marks(programmeIds)})`, programmeIds);
    if (sectionIds.length) {
      await connection.query(`DELETE FROM maintenance_taches WHERE programme_section_id IN (${marks(sectionIds)})`, sectionIds);
      await connection.query(`DELETE FROM maintenance_programme_sections WHERE id IN (${marks(sectionIds)})`, sectionIds);
    }
    await connection.query(`DELETE FROM maintenance_programmes WHERE id IN (${marks(programmeIds)})`, programmeIds);
    await removeDocuments(connection, documents.concat(programmes.map((p) => p.document_id).filter(Boolean)));
  } finally {
    await connection.end();
  }
}

/**
 * Supprime des équipements désignés par leur nom, et les dossiers ouverts dessus.
 * @param {string[]} names
 */
async function removeEquipements(names) {
  if (!names.length) return;
  const connection = await mysql.createConnection(DB_CONFIG);
  try {
    const equipementIds = await ids(connection,
      `SELECT id FROM maintenance_equipements WHERE nom IN (${marks(names)})`, names);
    if (!equipementIds.length) return;
    const dossierIds = await ids(connection,
      `SELECT id FROM maintenance_dossiers WHERE entite_type = 'equipement' AND entite_id IN (${marks(equipementIds)})`,
      equipementIds.map(String));
    await removeDocuments(connection, await removeDossiers(connection, dossierIds));
    await connection.query(`DELETE FROM maintenance_equipements WHERE id IN (${marks(equipementIds)})`, equipementIds);
  } finally {
    await connection.end();
  }
}

/**
 * Supprime des bulletins de service déposés par un test, désignés par leur
 * description, avec leur statut et leur fichier.
 * @param {string[]} descriptions
 */
async function removeBulletins(descriptions) {
  if (!descriptions.length) return;
  const connection = await mysql.createConnection(DB_CONFIG);
  try {
    const documentIds = await ids(connection,
      `SELECT d.id FROM archived_documents d JOIN document_types t ON t.id = d.document_type_id
       WHERE t.code = 'maintenance_bulletin' AND d.description IN (${marks(descriptions)})`, descriptions);
    await removeDocuments(connection, documentIds);
  } finally {
    await connection.end();
  }
}

module.exports = { removeProgrammes, removeEquipements, removeBulletins };
