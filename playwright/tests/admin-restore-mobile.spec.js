// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const { clubPath } = require('./helpers/gvvPaths');

/**
 * @feature Sauvegarde et migrations
 *
 * Liste des sauvegardes de la page de restauration, consultée sur téléphone.
 */

const LOGIN_URL = '/index.php/auth/login';
const ADMIN = { username: 'testadmin', password: 'password' };
// Format des sauvegardes réelles : gvv2_backup_AAAAMMJJ_HHMMSS_migration_NNN.zip
const NOM = 'gvv2_backup_20261220_235959_migration_999.zip';

test.describe('Restauration — affichage sur téléphone', () => {
    const fichier = clubPath('backups', NOM);

    test.beforeAll(() => {
        if (fs.existsSync(fichier)) {
            throw new Error(`Fichier de test déjà présent : ${fichier}`);
        }
        fs.writeFileSync(fichier, 'sauvegarde factice');
    });

    test.afterAll(() => {
        if (fs.existsSync(fichier)) fs.unlinkSync(fichier);
    });

    /**
     * Scénario: Le nom d'une sauvegarde reste lisible sur téléphone
     *   Étant donné une sauvegarde portant un nom habituel, daté et numéroté
     *   Quand l'administrateur ouvre la page de restauration sur un téléphone
     *   Alors le nom de la sauvegarde tient sur deux lignes au plus
     *   Et il peut toujours restaurer ou supprimer cette sauvegarde
     */
    test('long backup name stays readable on a phone', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 800 });
        await page.goto(LOGIN_URL);
        await page.fill('input[name="username"]', ADMIN.username);
        await page.fill('input[name="password"]', ADMIN.password);
        await page.click('button[type="submit"], input[type="submit"]');
        await page.waitForLoadState('networkidle');

        await page.goto('/index.php/admin/restore');
        const ligne = page.locator('tr', {
            has: page.locator(`button.btn-restore[data-filename="${NOM}"]`),
        });
        const nom = ligne.locator('.backup-name');
        await expect(nom).toBeVisible();

        const lignes = await nom.evaluate((el) => {
            const hauteurs = new Set();
            for (const r of el.getClientRects()) hauteurs.add(Math.round(r.top));
            return hauteurs.size;
        });
        expect(lignes).toBeLessThanOrEqual(2);
        await expect(ligne.locator('button.btn-restore')).toBeVisible();
        await expect(ligne.locator('button.btn-delete')).toBeVisible();
    });
});
