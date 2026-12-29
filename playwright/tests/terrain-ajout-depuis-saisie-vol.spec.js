/**
 * Playwright — Ajout d'un aérodrome depuis la saisie de vol
 *
 * Fonctionnalité : à côté des sélecteurs d'aérodrome de décollage et
 * d'atterrissage des formulaires vols_avion/create et vols_planeur/create,
 * un bouton "+" ouvre une fenêtre modale de création rapide d'aérodrome.
 * Après validation, l'aérodrome est créé (AJAX terrains/ajax_create), ajouté
 * à tous les sélecteurs d'aérodrome de la page et sélectionné dans celui
 * d'où provient la demande, sans quitter le formulaire de saisie.
 *
 * Nettoyage : chaque test supprime l'aérodrome qu'il a créé (afterEach +
 * afterAll de sécurité). Les codes OACI générés sont préfixés "T" + horodatage
 * base36, ils ne peuvent pas entrer en collision avec des données réelles.
 *
 * Usage :
 *   cd playwright
 *   npx playwright test tests/terrain-ajout-depuis-saisie-vol.spec.js --reporter=line
 *
 * @feature Terrains
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

const LOGIN_URL = '/index.php/auth/login';
const CREATE_AVION = '/index.php/vols_avion/create';
const CREATE_PLANEUR = '/index.php/vols_planeur/create';

const ADMIN = { username: 'testadmin', password: 'password' };

const createdOaci = new Set();

/** Supprime de la base du club testé les aérodromes créés par ce fichier */
async function deleteCreatedTerrains() {
    if (createdOaci.size === 0) return;
    const connection = await mysql.createConnection(DB_CONFIG);
    try {
        await connection.query('DELETE FROM terrains WHERE oaci IN (?)',
            [[...createdOaci]]);
    } finally {
        await connection.end();
    }
}

/** Aérodromes enregistrés en base sous ce code OACI */
async function terrainsEnBase(oaci) {
    const connection = await mysql.createConnection(DB_CONFIG);
    try {
        const [rows] = await connection.query(
            'SELECT nom FROM terrains WHERE oaci = ?', [oaci]);
        return rows;
    } finally {
        await connection.end();
    }
}

function uniqueOaci() {
    const code = ('T' + Date.now().toString(36) + Math.floor(Math.random() * 36).toString(36)).toUpperCase().slice(0, 10);
    createdOaci.add(code);
    return code;
}

async function login(page, user) {
    await page.goto(LOGIN_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

/**
 * Ouvre la modale via le bouton "+" du sélecteur `target`, saisit le
 * terrain et valide. Retourne après fermeture de la modale.
 */
async function addTerrainViaModal(page, target, { oaci, nom, freq1 }) {
    await page.click(`button.js-add-terrain[data-target="${target}"]`);
    await expect(page.locator('#terrainModal')).toBeVisible();

    await page.fill('#terrainModalOaci', oaci);
    await page.fill('#terrainModalNom', nom);
    if (freq1 !== undefined) await page.fill('#terrainModalFreq1', freq1);

    await Promise.all([
        page.waitForResponse((r) => r.url().includes('/terrains/ajax_create')),
        page.click('#terrainModalSubmit'),
    ]);
}

test.afterEach(async () => {
    await deleteCreatedTerrains();
});

test.afterAll(async () => {
    await deleteCreatedTerrains();
    createdOaci.clear();
});

/**
 * Scénario: Ajouter un aérodrome pendant la saisie d'un vol planeur
 *   Étant donné un utilisateur qui saisit un vol planeur
 *   Quand il ajoute un aérodrome de décollage absent de la liste
 *   Alors l'aérodrome est enregistré
 *   Et il est choisi comme lieu de décollage et proposé pour l'atterrissage
 */
test('vols_planeur/create : le bouton + crée un aérodrome et le sélectionne', async ({ page }) => {
    const oaci = uniqueOaci();
    const nom = 'Terrain Playwright Planeur';

    await login(page, ADMIN);
    await page.goto(CREATE_PLANEUR);
    await page.locator('#vplieudeco').waitFor({ state: 'attached' });

    await addTerrainViaModal(page, 'vplieudeco', { oaci, nom, freq1: '122.500' });

    await expect(page.locator('#terrainModal')).toBeHidden();

    // L'option a été ajoutée aux deux sélecteurs d'aérodrome de la page…
    await expect(page.locator(`#vplieudeco option[value="${oaci}"]`)).toHaveCount(1);
    await expect(page.locator(`#vplieuatt option[value="${oaci}"]`)).toHaveCount(1);

    // …et sélectionnée dans celui d'où provient la demande.
    await expect(page.locator('#vplieudeco')).toHaveValue(oaci);

    // Persistance en base
    const rows = await terrainsEnBase(oaci);
    expect(rows.length).toBe(1);
    expect(rows[0].nom).toBe(nom);
});

/**
 * Scénario: Ajouter un aérodrome pendant la saisie d'un vol avion
 *   Étant donné un utilisateur qui saisit un vol avion
 *   Quand il ajoute un aérodrome d'atterrissage absent de la liste
 *   Alors l'aérodrome est choisi comme lieu d'atterrissage
 *   Et il est aussi proposé pour le décollage
 */
test('vols_avion/create : le bouton + crée un aérodrome et le sélectionne', async ({ page }) => {
    const oaci = uniqueOaci();
    const nom = 'Terrain Playwright Avion';

    await login(page, ADMIN);
    await page.goto(CREATE_AVION);
    await page.locator('#valieuatt').waitFor({ state: 'attached' });

    await addTerrainViaModal(page, 'valieuatt', { oaci, nom });

    await expect(page.locator('#terrainModal')).toBeHidden();
    await expect(page.locator(`#valieudeco option[value="${oaci}"]`)).toHaveCount(1);
    await expect(page.locator(`#valieuatt option[value="${oaci}"]`)).toHaveCount(1);
    await expect(page.locator('#valieuatt')).toHaveValue(oaci);
});

/**
 * Scénario: Un aérodrome déjà connu ne peut pas être ajouté une seconde fois
 *   Étant donné un aérodrome déjà enregistré
 *   Quand on veut en ajouter un autre avec le même code pendant la saisie d'un vol
 *   Alors l'ajout est refusé avec une explication
 *   Et l'aérodrome n'existe qu'une fois
 */
test('la modale refuse un code OACI déjà existant', async ({ page }) => {
    const oaci = uniqueOaci();
    const nom = 'Terrain Playwright Doublon';

    await login(page, ADMIN);
    await page.goto(CREATE_PLANEUR);
    await page.locator('#vplieudeco').waitFor({ state: 'attached' });

    // Première création : OK
    await addTerrainViaModal(page, 'vplieudeco', { oaci, nom });
    await expect(page.locator('#terrainModal')).toBeHidden();

    // Deuxième tentative avec le même code : erreur affichée, modale ouverte
    await addTerrainViaModal(page, 'vplieuatt', { oaci, nom: 'Autre nom' });
    await expect(page.locator('#terrainModal')).toBeVisible();
    await expect(page.locator('#terrainModalOaciError')).not.toBeEmpty();

    // Une seule ligne en base
    expect((await terrainsEnBase(oaci)).length).toBe(1);
});
