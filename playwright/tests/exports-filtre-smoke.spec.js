/**
 * Confirmation demandée avant l'export d'une liste filtrée.
 *
 * Usage:
 *   npx playwright test tests/exports-filtre-smoke.spec.js
 *
 * @feature Exports
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

test.describe('Export d\'une liste filtrée', () => {

  test.beforeEach(async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login('testadmin', 'password');
  });

  /** Clique et rend les messages affichés, les téléchargements lancés */
  async function exporter(page, bouton, accepter) {
    const messages = [];
    const telechargements = [];
    const dialogue = async (d) => {
      messages.push(d.message());
      await (accepter ? d.accept() : d.dismiss());
    };
    const telechargement = (d) => telechargements.push(d);
    page.on('dialog', dialogue);
    page.on('download', telechargement);
    await bouton.click();
    if (accepter) {
      await expect.poll(() => telechargements.length,
        { timeout: 20000 }).toBe(1);
    } else {
      await page.waitForTimeout(1500);
    }
    page.off('dialog', dialogue);
    page.off('download', telechargement);
    return { messages, telechargements };
  }

  /**
   * Scénario: Exporter une liste filtrée se confirme
   *   Étant donné un administrateur sur la liste des membres
   *   Quand un filtre est actif et qu'il demande un export
   *   Alors il est averti que seules les données filtrées seront exportées
   *   Quand il refuse
   *   Alors rien n'est téléchargé
   *   Quand il accepte
   *   Alors le fichier est téléchargé
   *   Quand il réinitialise le filtre et demande un export
   *   Alors le fichier est téléchargé sans question
   */
  test('liste des membres', async ({ page }) => {
    await page.goto('/index.php/membre/page');
    await page.selectOption('#filter_membre_actif', '2');
    await page.click('#filtre button[name="filtrer"]');
    const csv = page.locator('a[href*="membre/export/csv"]');

    const refus = await exporter(page, csv, false);
    expect(refus.messages).toHaveLength(1);
    expect(refus.messages[0]).toContain('seules les données filtrées');
    expect(refus.telechargements).toHaveLength(0);

    const accord = await exporter(page, csv, true);
    expect(accord.messages).toHaveLength(1);

    await page.click('#filtre button[name="ne_pas_filtrer"]');
    const complet = await exporter(page, csv, true);
    expect(complet.messages).toHaveLength(0);
  });

  /**
   * Scénario: Exporter le journal filtré se confirme
   *   Étant donné un trésorier sur le journal des écritures
   *   Quand un filtre est actif et qu'il demande un export
   *   Alors il est averti que seules les données filtrées seront exportées
   *   Quand il refuse
   *   Alors rien n'est téléchargé et il peut encore demander l'export
   *   Quand il accepte
   *   Alors le fichier est téléchargé
   */
  test('journal des écritures', async ({ page }) => {
    await page.goto('/index.php/compta/page');
    await page.click('#panel_filter_id, .accordion-button');
    await page.fill('input[name="montant_min"]', '1');
    await page.click('input[name="filtrer"]');
    const csv = page.locator('input[type="submit"][value="CSV"]');

    const refus = await exporter(page, csv, false);
    expect(refus.messages).toHaveLength(1);
    expect(refus.telechargements).toHaveLength(0);
    await expect(csv).toBeEnabled();

    const accord = await exporter(page, csv, true);
    expect(accord.messages).toHaveLength(1);
  });
});
