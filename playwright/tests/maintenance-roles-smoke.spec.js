/**
 * Smoke test for the Maintenance module — Roles et acces (Phase 6, Etape 6.1)
 *
 * Verifie la matrice de droits PRD EF8 :
 *   - pilote (membre standard, sans role mecano/ca/tresorier) : lecture
 *     seule de l'etat de navigabilite (maintenance_synthese), aucun acces
 *     au reste du module (detail d'intervention).
 *   - responsable de section (role 'ca') / tresorier : lecture seule de la
 *     synthese ET de l'historique (dossiers/operations/bulletins/
 *     programmes), aucun acces en ecriture.
 *
 * Prerequisites (bin/create_test_users.sh) :
 *   - asterix : membre standard section Planeur (id=1), aucun role special -> pilote
 *   - testca : role 'ca' (legacy) dans la section par defaut (Planeur, id=1)
 *   - testtresorier : role 'tresorier' (legacy) dans la section par defaut (Planeur, id=1)
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { csrfPost } = require('./helpers/csrf');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { removeProgrammes, removeBulletins } = require('./helpers/maintenanceCleanup');

const LOGIN_URL = '/index.php/auth/login';
const PILOTE_USER = { username: 'asterix', password: 'password' };
const CA_USER = { username: 'testca', password: 'password' };
const TRESORIER_USER = { username: 'testtresorier', password: 'password' };
const MECANO_USER = { username: 'obelix', password: 'password' };
const PLANEUR_SECTION = '1';

async function login(page, user) {
    await page.goto(LOGIN_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function switchToPlaneurSection(page) {
    await csrfPost(page, '/index.php/user_roles_per_section/set_section', {
        form: { section: PLANEUR_SECTION, current_url: '/index.php/welcome' }
    });
}

// Le refus se reconnait au code de reponse : le texte d'une page peut
// contenir par hasard « 403 » ou « reserve »
async function attendreAcces(page, url) {
    const reponse = await page.goto(url);
    expect(reponse.status(), url).toBe(200);
    expect(page.url(), url).toContain(url);
}

async function attendreRefus(page, url) {
    const reponse = await page.goto(url);
    expect(reponse.status(), url).toBe(403);
    // Jamais silencieux
    await expect(page.locator('body'), url)
        .toContainText('Accès réservé aux mécanos');
}

test.describe('Maintenance - Roles et acces (PRD EF8)', () => {

    /**
     * @feature Maintenance des aéronefs
     * Scénario: Un pilote ne consulte que l'état de navigabilité
     *   Étant donné un membre sans fonction particulière
     *   Quand il ouvre les pages de maintenance
     *   Alors l'état de navigabilité s'affiche
     *   Et les autres pages lui sont refusées avec un message
     */
    test('pilote: acces en lecture a la synthese, refus explicite partout ailleurs', async ({ page }) => {
        await login(page, PILOTE_USER);
        await switchToPlaneurSection(page);

        // Synthese (etat de navigabilite) : autorisee
        await attendreAcces(page, '/index.php/maintenance_synthese');

        // Reste du module : refus explicite (jamais silencieux)
        for (const url of [
            '/index.php/maintenance_dossiers',
            '/index.php/maintenance_operations',
            '/index.php/maintenance_bulletins',
            '/index.php/maintenance_programmes',
            '/index.php/maintenance_equipements',
        ]) {
            await attendreRefus(page, url);
        }
    });

    /**
     * @feature Maintenance des aéronefs
     * Scénario: Un responsable de section consulte l'entretien sans le modifier
     *   Étant donné un responsable de section
     *   Quand il ouvre l'état de navigabilité et l'historique d'entretien
     *   Alors les pages s'affichent
     *   Et l'ouverture d'un dossier ne lui est pas proposée
     *   Et elle lui est refusée s'il l'appelle directement
     */
    test('responsable de section (ca): lecture seule de la synthese et de l\'historique, aucune ecriture', async ({ page }) => {
        await login(page, CA_USER);
        await switchToPlaneurSection(page);

        // Lecture autorisee : synthese + historique (dossiers/operations/bulletins/programmes)
        for (const url of [
            '/index.php/maintenance_synthese',
            '/index.php/maintenance_dossiers',
            '/index.php/maintenance_operations',
            '/index.php/maintenance_bulletins',
            '/index.php/maintenance_programmes',
        ]) {
            await attendreAcces(page, url);
        }

        // Pas de bouton vers une action qui serait refusee
        await page.goto('/index.php/maintenance_dossiers');
        await expect(page.locator('#body')).toBeVisible();
        await expect(page.locator('a[href*="/ouvrir_form/"]')).toHaveCount(0);

        // Ecriture refusee (action d'ouverture d'un dossier)
        await attendreRefus(page, '/index.php/maintenance_dossiers/ouvrir_form/aeronef');

        // Equipements reste hors perimetre lecture seule (donnees maitre, pas de l'historique)
        await attendreRefus(page, '/index.php/maintenance_equipements');
    });

    /**
     * @feature Maintenance des aéronefs
     * Scénario: Un trésorier consulte l'entretien sans le modifier
     *   Étant donné un trésorier
     *   Quand il ouvre l'état de navigabilité et les bulletins
     *   Alors les pages s'affichent
     *   Et le dépôt d'un bulletin lui est refusé
     */
    test('tresorier: memes droits en lecture seule que le responsable de section', async ({ page }) => {
        await login(page, TRESORIER_USER);
        await switchToPlaneurSection(page);

        await attendreAcces(page, '/index.php/maintenance_synthese');

        await attendreAcces(page, '/index.php/maintenance_bulletins');

        // Ecriture refusee (depot d'un bulletin)
        await attendreRefus(page, '/index.php/maintenance_bulletins/upload_form/F-BULL01');
    });

    test.describe('actions de modification', () => {
        const code = 'LECTURE_' + process.pid + '_' + Date.now();
        // Actions refusees en lecture seule
        const ACTIONS = ['create', 'edit', 'deactivate', 'reactivate',
            'upload_form', 'ouvrir_form', 'suspend', 'close', 'abandon'
        ].map((a) => `#body a[href*="/${a}/"], #body a[href$="/${a}"]`)
            .concat('#body form[action*="/set_statut/"]').join(', ');

        test.afterAll(async () => {
            await removeProgrammes([code]);
            await removeBulletins([code]);
        });

        /** Programme, dossier ouvert, operation et bulletin sur un aeronef */
        async function creerHistorique(immat) {
            const db = await mysql.createConnection(DB_CONFIG);
            const inserer = async (table, ligne) =>
                (await db.query(`INSERT INTO ${table} SET ?`, ligne))[0].insertId;
            try {
                const programme = await inserer('maintenance_programmes',
                    { code, titre: 'Programme en lecture seule' });
                const dossier = await inserer('maintenance_dossiers', {
                    entite_type: 'aeronef', entite_id: immat,
                    programme_id: programme, date_ouverture: '2026-01-01' });
                await inserer('maintenance_operations', {
                    dossier_id: dossier, date_operation: '2026-01-02',
                    mecano_id: MECANO_USER.username, mode_saisie: 'directe' });
                const [[type]] = await db.query('SELECT id FROM document_types'
                    + " WHERE code = 'maintenance_bulletin'");
                await inserer('archived_documents', {
                    document_type_id: type.id, machine_immat: immat,
                    file_path: '', original_filename: code + '.pdf',
                    description: code, uploaded_by: MECANO_USER.username,
                    uploaded_at: '2026-01-01', validation_status: 'approved' });
                return { programme, dossier };
            } finally {
                await db.end();
            }
        }

        /**
         * @feature Maintenance des aéronefs
         * Scénario: Les modifications ne sont proposées qu'aux mécaniciens
         *   Étant donné un aéronef avec un programme, un dossier ouvert, une opération et un bulletin
         *   Quand un mécanicien consulte l'historique d'entretien
         *   Alors chaque page lui propose de le modifier
         *   Quand un responsable de section consulte les mêmes pages
         *   Alors il voit les mêmes informations
         *   Mais aucune modification ne lui est proposée
         */
        test('les modifications ne sont proposees qu\'aux mecanos', async ({ page }) => {
            test.setTimeout(60000);
            await login(page, MECANO_USER);
            await switchToPlaneurSection(page);
            await page.goto('/index.php/maintenance_bulletins');
            const immat = await page.locator('#machine_immat_select option')
                .nth(1).getAttribute('value');
            const { programme, dossier } = await creerHistorique(immat);

            const base = '/index.php/maintenance_';
            const pages = [
                base + 'programmes',
                base + 'programmes/view/' + programme,
                base + 'dossiers',
                base + 'dossiers/view/' + dossier,
                base + 'operations',
                base + 'bulletins/index/' + immat,
            ];
            for (const url of pages) {
                await attendreAcces(page, url);
                await expect(page.locator('#body'), url).toContainText(code);
                await expect(page.locator(ACTIONS).first(), url).toBeVisible();
            }

            await page.goto('/index.php/auth/logout');
            await login(page, CA_USER);
            await switchToPlaneurSection(page);
            for (const url of pages) {
                await attendreAcces(page, url);
                await expect(page.locator('#body'), url).toContainText(code);
                await expect(page.locator(ACTIONS), url).toHaveCount(0);
            }
        });
    });
});
