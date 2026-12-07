// @ts-check
/**
 * Smoke test — fichiers du club servis par les routes de leurs modules
 * (plan multi-clubs, lot 1, §3.7.7).
 *
 * Le test crée ses propres fichiers (document archivé d'un pilote, photo de
 * membre, image du carrousel public) et les supprime en afterAll, y compris
 * en cas d'échec, avec les lignes ajoutées en base ; la photo d'origine du
 * membre est rétablie.
 *
 * Les fichiers sont créés là où l'application les cherche : dans le code
 * (uploads/, assets/images/) ou dans la racine de données quand paths.php existe.
 *
 * @feature Stockage des fichiers
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const { clubPath } = require('./helpers/gvvPaths');
const { DB_CONFIG } = require('./helpers/gvv-config');

const GVV_ROOT = path.resolve(__dirname, '../..');
const LOGIN_URL = '/index.php/auth/login';
const PILOT = { username: 'testuser', password: 'password' };
const ADMIN = { username: 'testadmin', password: 'password' };
const PDF_FIXTURE = path.join(GVV_ROOT, 'application/tests/data/attachments/documents/small_invoice_90kb.pdf');
const MEDICAL_TYPE_ID = 1;

const marker = 'pwtest_uploads_' + Date.now();
const docDir = clubPath('uploads', 'documents', marker);
const docRef = 'documents/' + marker + '/certificat.pdf';
const photoName = marker + '.png';
const photoPath = clubPath('uploads', 'photos', photoName);
const carouselPath = clubPath('public', 'vd_carousel', 'zz_' + marker + '.png');

// Image PNG 1x1 valide
const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'base64');

let docId = null;
let previousPhoto = null;

async function query(sql, params = []) {
    const connection = await mysql.createConnection(DB_CONFIG);
    try {
        const [rows] = await connection.execute(sql, params);
        return rows;
    } finally {
        await connection.end();
    }
}

async function login(page, user) {
    await page.goto('/index.php/auth/logout');
    await page.goto(LOGIN_URL);
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

/** L'image désignée par le sélecteur est chargée et décodée par le navigateur. */
async function expectImageDisplayed(page, selector) {
    const img = page.locator(selector).first();
    await expect(img).toHaveCount(1);
    await expect.poll(() => img.evaluate((el) => el.complete && el.naturalWidth > 0)).toBe(true);
}

test.describe.serial('Fichiers du club servis par leurs modules', () => {
    test.beforeAll(async () => {
        // Le serveur web écrit la vignette à côté du document : répertoire du groupe, inscriptible
        fs.mkdirSync(docDir);
        fs.chmodSync(docDir, 0o2775);
        fs.copyFileSync(PDF_FIXTURE, path.join(docDir, 'certificat.pdf'));
        const result = await query(
            `INSERT INTO archived_documents (document_type_id, pilot_login, file_path, original_filename,
                description, uploaded_by, uploaded_at, file_size, mime_type, validation_status, is_current_version)
             VALUES (?, ?, ?, 'certificat.pdf', ?, 'playwright', NOW(), ?, 'application/pdf', 'approved', 1)`,
            [MEDICAL_TYPE_ID, PILOT.username, docRef, marker, fs.statSync(PDF_FIXTURE).size]);
        docId = result.insertId;

        fs.writeFileSync(photoPath, PNG);
        const [membre] = await query('SELECT photo FROM membres WHERE mlogin = ?', [PILOT.username]);
        previousPhoto = membre ? membre.photo : null;
        await query('UPDATE membres SET photo = ? WHERE mlogin = ?', [photoName, PILOT.username]);

        fs.writeFileSync(carouselPath, PNG);
    });

    test.afterAll(async () => {
        if (docId) {
            await query('DELETE FROM archived_documents WHERE id = ?', [docId]);
        }
        fs.rmSync(docDir, { recursive: true, force: true });
        await query('UPDATE membres SET photo = ? WHERE mlogin = ?', [previousPhoto, PILOT.username]);
        fs.rmSync(photoPath, { force: true });
        fs.rmSync(carouselPath, { force: true });
    });

    /**
     * Scénario: Le pilote voit la vignette de son document
     *   Étant donné un certificat médical en PDF déposé pour un pilote
     *   Quand le pilote affiche ses documents
     *   Alors la vignette du certificat s'affiche
     */
    test('pilot sees the thumbnail of their document', async ({ page }) => {
        await login(page, PILOT);
        await page.goto('/index.php/archived_documents/my_documents');
        await expectImageDisplayed(page, `img[src*="archived_documents/thumbnail/${docId}"]`);
    });

    /**
     * Scénario: L'administrateur voit la vignette du document d'un pilote
     *   Étant donné un certificat médical en PDF déposé pour un pilote
     *   Quand l'administrateur affiche les documents de ce pilote
     *   Alors la vignette du certificat s'affiche
     */
    test('admin sees the thumbnail in the pilot document list', async ({ page }) => {
        await login(page, ADMIN);
        await page.goto('/index.php/archived_documents/pilot_documents/' + PILOT.username);
        await expectImageDisplayed(page, `img[src*="archived_documents/thumbnail/${docId}"]`);
    });

    /**
     * Scénario: La photo d'un membre s'affiche sur sa fiche
     *   Étant donné un membre qui a une photo
     *   Quand l'administrateur ouvre la fiche de ce membre
     *   Alors la photo s'affiche
     */
    test('member photo is displayed on the member form', async ({ page }) => {
        await login(page, ADMIN);
        await page.goto('/index.php/membre/edit/' + PILOT.username);
        await expectImageDisplayed(page, `img[src*="membre/photo/${PILOT.username}"]`);
    });

    /**
     * Scénario: Le carrousel de la page publique des vols de découverte s'affiche sans connexion
     *   Étant donné une photo ajoutée au carrousel des vols de découverte
     *   Quand une personne non connectée ouvre la page publique des vols de découverte
     *   Alors cette photo est servie
     */
    test('public discovery flight carousel is served without login', async ({ page, request }) => {
        await page.goto('/index.php/auth/logout');
        await page.goto('/index.php/vols_decouverte/public_vd');
        const img = page.locator(`#vd-photo-carousel img[src*="zz_${marker}.png"]`);
        await expect(img).toHaveCount(1);
        const response = await request.get(/** @type {string} */ (await img.getAttribute('src')));
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toBe('image/png');
    });

    /**
     * Scénario: Un document déposé n'est pas accessible par son adresse directe
     *   Étant donné un certificat médical déposé pour un pilote
     *   Quand une personne demande le fichier par son emplacement sur le serveur
     *   Alors l'accès est refusé
     */
    test('direct access to an uploaded document is refused', async ({ request }) => {
        const response = await request.get('/uploads/' + docRef);
        expect(response.status()).toBe(403);
    });
});
