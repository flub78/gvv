/**
 * Rotation d'un document archivé depuis sa fiche.
 *
 * Le test crée son document et son image dans un répertoire à lui, puis les
 * supprime : aucun document de membre n'est modifié.
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/archived-documents-rotate-smoke.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { refPath } = require('./helpers/gvvPaths');

const MARQUE = `zpwrotdoc${Date.now()}p${process.pid}`;
const REFERENCE = `documents/${MARQUE}/image.png`;

let db;

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
});

test.afterAll(async () => {
  await db.execute('DELETE FROM archived_documents WHERE description = ?',
    [MARQUE]);
  await db.end();
  fs.rmSync(path.dirname(refPath('uploads', REFERENCE)),
    { recursive: true, force: true });
});

/** Dimensions lues dans l'en-tête de l'image PNG enregistrée */
function dimensions() {
  const image = fs.readFileSync(refPath('uploads', REFERENCE));
  return [image.readUInt32BE(16), image.readUInt32BE(20)];
}

/** Document archivé dont le fichier est une image de 40 x 20 */
async function creerDocument(page) {
  const image = await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 40;
    canvas.height = 20;
    canvas.getContext('2d').fillRect(0, 0, 10, 10);
    return canvas.toDataURL('image/png').split(',')[1];
  });
  const fichier = refPath('uploads', REFERENCE);
  fs.mkdirSync(path.dirname(fichier));
  // Le serveur web, membre du groupe, y remplace l'image
  fs.chmodSync(path.dirname(fichier), 0o2770);
  fs.writeFileSync(fichier, Buffer.from(image, 'base64'));
  fs.chmodSync(fichier, 0o660);
  const [r] = await db.execute('INSERT INTO archived_documents (file_path,'
    + ' original_filename, description, mime_type, uploaded_by, uploaded_at)'
    + " VALUES (?, 'image.png', ?, 'image/png', 'testadmin', NOW())",
    [REFERENCE, MARQUE]);
  return r.insertId;
}

/**
 * @feature Documents archivés
 * Scénario: Un responsable redresse l'image d'un document archivé
 *   Étant donné un document archivé dont l'image est en paysage
 *   Quand un responsable la fait pivoter depuis la fiche du document
 *   Alors un message confirme la rotation
 *   Et l'image est en portrait
 */
test('admin can rotate an image document', async ({ page }) => {
  page.on('dialog', dialog => dialog.accept());
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login('testadmin', 'password');
  const id = await creerDocument(page);
  expect(dimensions()).toEqual([40, 20]);

  await page.goto(`/index.php/archived_documents/view/${id}`);
  await page.locator(`a[href*="/archived_documents/rotate/${id}/cw"]`).click();

  await expect(page.locator('.alert-success')).toContainText('pivoté');
  expect(dimensions()).toEqual([20, 40]);
});
