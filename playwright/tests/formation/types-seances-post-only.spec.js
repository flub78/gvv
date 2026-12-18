/**
 * Types de séances de formation : la désactivation et la suppression ne se
 * font que par les boutons de la liste, jamais en suivant un simple lien.
 *
 * Le test crée son propre type de séance et le supprime à la fin, même en
 * cas d'échec.
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('../helpers/LoginPage');
const { DB_CONFIG } = require('../helpers/gvv-config');

const NOM = `PW type post ${Date.now()}`;
const LISTE = '/index.php/formation_types_seances';

let db;
let typeId;

async function actif() {
    const [[t]] = await db.query('SELECT actif FROM formation_types_seance WHERE id = ?', [typeId]);
    return t ? t.actif : null;
}

test.describe('Types de séances — modifications par formulaire seulement', () => {
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
        const [r] = await db.query(
            "INSERT INTO formation_types_seance (nom, nature, actif) VALUES (?, 'vol', 1)", [NOM]);
        typeId = r.insertId;
    });

    test.afterAll(async () => {
        if (!db) {
            return;
        }
        await db.query('DELETE FROM formation_types_seance WHERE nom = ?', [NOM]);
        await db.end();
    });

    test.beforeEach(async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testadmin', 'password');
        await login.verifyLoggedIn();
        const reponse = await page.goto(LISTE);
        test.skip(reponse.status() === 404, 'gestion des formations désactivée pour ce club');
    });

    /**
     * @feature Formation
     * Scénario: Un simple lien ne désactive ni ne supprime un type de séance
     *   Étant donné un type de séance actif
     *   Quand un administrateur connecté suit un lien de désactivation ou de suppression de ce type
     *   Alors l'action est refusée avec un message explicite
     *   Et le type de séance reste actif et présent
     */
    test('a plain link neither deactivates nor deletes a session type', async ({ page }) => {
        for (const action of ['deactivate', 'delete']) {
            const reponse = await page.goto(`${LISTE}/${action}/${typeId}`);
            expect(reponse.status(), action).toBe(405);
            await expect(page.locator('body'), action)
                .toContainText('ne peut être lancée que depuis un bouton');
        }
        expect(await actif()).toBe(1);
    });

    /**
     * @feature Formation
     * Scénario: Le bouton de la liste désactive le type de séance
     *   Étant donné un type de séance actif dans la liste des types
     *   Quand l'administrateur clique sur son bouton de désactivation et confirme
     *   Alors le type de séance est désactivé
     */
    test('the list button deactivates the session type', async ({ page }) => {
        const bouton = page.locator(`a[href$="/deactivate/${typeId}"]`);
        await expect(bouton).toBeVisible();
        page.once('dialog', (dialog) => dialog.accept());
        await Promise.all([
            page.waitForLoadState('networkidle'),
            bouton.click(),
        ]);
        await expect.poll(actif).toBe(0);
    });

    /**
     * @feature Formation
     * Scénario: Le bouton de la liste supprime le type de séance
     *   Étant donné un type de séance qui n'est utilisé par aucune séance
     *   Quand l'administrateur clique sur son bouton de suppression et confirme
     *   Alors le type de séance n'existe plus
     *   Et un message confirme la suppression
     */
    test('the list button deletes the session type', async ({ page }) => {
        const bouton = page.locator(`a[href$="/delete/${typeId}"]`);
        await expect(bouton).toBeVisible();
        page.once('dialog', (dialog) => dialog.accept());
        await Promise.all([
            page.waitForLoadState('networkidle'),
            bouton.click(),
        ]);
        await expect.poll(actif).toBeNull();
        await expect(page.locator('body')).toContainText('Type de séance supprimé');
    });
});
