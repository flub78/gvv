/**
 * Playwright smoke tests for Messages du jour (MOTD) admin CRUD
 *
 * Tests:
 * - Admin can access the MOTD admin list
 * - Admin can create, edit and delete a message
 * - Cross-field validation (dates, target) rejects bad input
 * - Non-admin is denied access to the MOTD admin controller
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/motd-admin-smoke.spec.js --reporter=line
 *
 * @feature Messages du jour
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const { clubPath } = require('./helpers/gvvPaths');
const { csrfPost } = require('./helpers/csrf');

const LOGIN_URL = '/index.php/auth/login';
const LIST_URL = '/index.php/motd/page';
const CREATE_URL = '/index.php/motd/create';
const UPLOAD_URL = '/index.php/motd/upload_image';

// Smallest possible valid 1x1 transparent PNG.
const TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

const { DB_CONFIG } = require('./helpers/gvv-config');

const ADMIN_USER = { username: 'testadmin', password: 'password' };
const PILOT_USER = { username: 'testuser', password: 'password' };

async function login(page, user) {
  await page.goto(LOGIN_URL);
  await page.waitForLoadState('networkidle');
  await page.fill('input[name="username"]', user.username);
  await page.fill('input[name="password"]', user.password);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

/**
 * La liste des messages est paginée dans le navigateur, et la base partagée
 * en contient des centaines (messages générés pour les documents à
 * accepter) : on filtre la liste sur le titre cherché au lieu de supposer
 * qu'il figure sur la première page.
 */
async function openListFilteredBy(page, text) {
  await page.goto(LIST_URL);
  await page.waitForLoadState('networkidle');
  const search = page.locator('.dataTables_filter input, .dt-search input').first();
  await search.fill(text);
  // Cette version de DataTables filtre sur keyup, que fill() ne déclenche pas
  await search.dispatchEvent('keyup');
}

async function checkNoPhpErrors(page) {
  const body = await page.textContent('body');
  expect(body).not.toContain('Fatal error');
  expect(body).not.toContain('Parse error');
  expect(body).not.toContain('A PHP Error was encountered');
  expect(body).not.toContain('An uncaught Exception was encountered');
}

test.describe('MOTD Admin Smoke Tests', () => {

  /**
   * Scénario: Un administrateur accède à la gestion des messages du jour
   *   Étant donné un administrateur connecté
   *   Quand il ouvre la gestion des messages du jour
   *   Alors la page s'affiche
   */
  test('admin can access the MOTD admin list', async ({ page }) => {
    await login(page, ADMIN_USER);

    await page.goto(LIST_URL);
    await page.waitForLoadState('networkidle');

    await checkNoPhpErrors(page);
    const body = await page.textContent('body');
    expect(body).not.toContain('name="username"');

    console.log('MOTD admin list loaded successfully');
  });

  /**
   * @feature Messages du jour
   * Scénario: L'administrateur crée, modifie puis supprime un message du jour
   *   Étant donné un administrateur et une liste de messages déjà longue
   *   Quand il crée un message, le retrouve dans la liste et change son titre
   *   Alors le titre modifié apparaît dans la liste
   *   Et une fois le message supprimé il n'y figure plus
   */
  test('admin can create, edit and delete a message', async ({ page }) => {
    await login(page, ADMIN_USER);

    await page.goto(CREATE_URL);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const title = 'Playwright smoke ' + Date.now();
    try {
      await page.fill('input[name="title"]', title);
      await page.fill('textarea[name="content"]', 'Contenu de test Playwright.');
      await page.fill('input[name="start_date"]', '01/01/2026');
      await page.fill('input[name="end_date"]', '31/12/2026');

      await page.click('#validate');
      await page.waitForLoadState('networkidle');
      await checkNoPhpErrors(page);

      await openListFilteredBy(page, title);
      await expect(page.locator(`text=${title}`)).toBeVisible();

      // Edit
      const row = page.locator('tr', { hasText: title });
      await row.locator('a[href*="/motd/edit/"]').click();
      await page.waitForLoadState('networkidle');
      await checkNoPhpErrors(page);

      const editedTitle = title + ' (modifié)';
      await page.fill('input[name="title"]', editedTitle);
      // No confirm() dialog on this button (validation_button() only wires
      // the confirm onclick to the optional #delete button, not #validate).
      await page.click('#validate');
      await page.waitForLoadState('networkidle');

      await openListFilteredBy(page, editedTitle);
      await expect(page.locator(`text=${editedTitle}`)).toBeVisible();

      // Delete
      const editedRow = page.locator('tr', { hasText: editedTitle });
      page.once('dialog', dialog => dialog.accept());
      await editedRow.locator('a[href*="/motd/delete/"]').click();
      await page.waitForLoadState('networkidle');

      await openListFilteredBy(page, editedTitle);
      await expect(page.locator(`text=${editedTitle}`)).not.toBeVisible();
    } finally {
      // Le message ne doit pas rester en base si une étape a échoué
      const conn = await mysql.createConnection(DB_CONFIG);
      await conn.query('DELETE FROM motd_messages WHERE title IN (?, ?)', [title, title + ' (modifié)']);
      await conn.end();
    }

    console.log('MOTD create/edit/delete flow completed successfully');
  });

  /**
   * Scénario: Un message ne peut pas se terminer avant d'avoir commencé
   *   Étant donné un administrateur qui crée un message du jour
   *   Quand il choisit une date de fin antérieure à la date de début
   *   Alors un message d'erreur lui demande une date de fin postérieure ou égale
   */
  test('rejects a message with end_date before start_date', async ({ page }) => {
    await login(page, ADMIN_USER);

    await page.goto(CREATE_URL);
    await page.waitForLoadState('networkidle');

    await page.fill('input[name="title"]', 'Dates incoherentes');
    await page.fill('textarea[name="content"]', 'Contenu');
    await page.fill('input[name="start_date"]', '31/12/2026');
    await page.fill('input[name="end_date"]', '01/01/2026');
    await page.click('input[name="button"][value="Créer"]');
    await page.waitForLoadState('networkidle');

    const body = await page.textContent('body');
    expect(body).toContain('postérieure ou égale');

    console.log('Incoherent dates correctly rejected');
  });

  /**
   * Scénario: Un pilote n'accède pas à la gestion des messages du jour
   *   Étant donné un pilote sans responsabilité
   *   Quand il tente d'ouvrir la gestion des messages du jour
   *   Alors la page lui est refusée
   */
  test('non-admin is denied access to the MOTD admin list', async ({ page }) => {
    await login(page, PILOT_USER);

    const response = await page.goto(LIST_URL);
    await page.waitForLoadState('networkidle');

    expect(response.status()).toBe(404);

    console.log('Non-admin correctly denied access to MOTD admin list');
  });

  /**
   * @feature Messages du jour
   * Scénario: Supprimer un message supprime aussi l'image qu'il contenait
   *   Étant donné un message du jour illustré par une image déposée par l'administrateur
   *   Quand l'administrateur supprime ce message
   *   Alors l'image n'est plus conservée sur le serveur
   */
  test('deleting a message removes its linked image file from disk', async ({ page }) => {
    await login(page, ADMIN_USER);

    const uploadResponse = await csrfPost(page, UPLOAD_URL, {
      multipart: {
        image_file: {
          name: 'delete-cascade-test.png',
          mimeType: 'image/png',
          buffer: Buffer.from(TINY_PNG_BASE64, 'base64'),
        },
      },
    });
    const uploadBody = await uploadResponse.json();
    const mediaId = parseInt(uploadBody.url.match(/media\/(\d+)/)[1], 10);

    const conn = await mysql.createConnection(DB_CONFIG);
    let messageId = null;

    try {
      const [[media]] = await conn.query('SELECT filename FROM motd_media WHERE id = ?', [mediaId]);
      const filePath = clubPath('uploads', 'motd', media.filename);
      expect(fs.existsSync(filePath)).toBe(true);

      // Create the message referencing the uploaded image in its content, so
      // the real post_create() -> link_uploaded_media() flow links it (not a
      // direct SQL shortcut).
      await page.goto(CREATE_URL);
      await page.waitForLoadState('networkidle');
      const title = 'Playwright delete-cascade ' + Date.now();
      await page.fill('input[name="title"]', title);
      await page.fill('textarea[name="content"]', `![img](${uploadBody.url})`);
      await page.fill('input[name="start_date"]', '01/01/2026');
      await page.fill('input[name="end_date"]', '31/12/2026');
      await page.click('#validate');
      await page.waitForLoadState('networkidle');

      const [[linkedMedia]] = await conn.query('SELECT message_id FROM motd_media WHERE id = ?', [mediaId]);
      expect(linkedMedia.message_id).not.toBeNull();
      messageId = linkedMedia.message_id;

      await openListFilteredBy(page, title);
      const row = page.locator('tr', { hasText: title });
      page.once('dialog', dialog => dialog.accept());
      await row.locator('a[href*="/motd/delete/"]').click();
      await page.waitForLoadState('networkidle');

      expect(fs.existsSync(filePath)).toBe(false);

      const [mediaRows] = await conn.query('SELECT * FROM motd_media WHERE id = ?', [mediaId]);
      expect(mediaRows.length).toBe(0);
      messageId = null; // deleted through the UI, nothing left to clean up

      console.log('Message deletion removed its linked image file from disk');
    } finally {
      // Safety net: if an assertion above failed, the message/media/file may
      // still be around — remove them so the shared DB and uploads/motd/ are
      // left exactly as they were found.
      const [leftover] = await conn.query('SELECT filename FROM motd_media WHERE id = ?', [mediaId]);
      if (leftover.length > 0) {
        const strayPath = clubPath('uploads', 'motd', leftover[0].filename);
        try { if (fs.existsSync(strayPath)) fs.unlinkSync(strayPath); } catch (e) { /* www-data-owned: ignore */ }
        await conn.query('DELETE FROM motd_media WHERE id = ?', [mediaId]);
      }
      if (messageId) {
        await conn.query('DELETE FROM motd_media WHERE message_id = ?', [messageId]);
        await conn.query('DELETE FROM motd_messages WHERE id = ?', [messageId]);
      }
      await conn.end();
    }
  });

  /**
   * Scénario: Un pilote ne peut pas publier de message du jour
   *   Étant donné un pilote sans responsabilité
   *   Quand il tente d'envoyer directement un nouveau message pour tout le monde
   *   Alors son message n'est pas pris en compte
   */
  test('non-admin cannot POST to motd formValidation endpoint', async ({ page }) => {
    await login(page, PILOT_USER);

    const response = await csrfPost(page, '/index.php/motd/formValidation/1', {
      form: {
        title: 'Injection attempt',
        content: 'x',
        start_date: '01/01/2026',
        end_date: '31/12/2026',
        target_type: 'all',
        button: 'Créer',
      }
    });

    const body = await response.text();
    expect(body).not.toContain('Injection attempt');

    console.log('Non-admin correctly denied access to formValidation endpoint');
  });

});
