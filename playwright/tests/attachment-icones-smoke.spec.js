/**
 * @feature Pièces jointes
 */
const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

async function connecter(page) {
  const login = new LoginPage(page);
  await login.open();
  await login.login('testadmin', 'password', '1');
}

/**
 * Scénario: Un justificatif déposé par erreur peut être retiré avant l'enregistrement
 *   Étant donné un trésorier qui saisit une écriture
 *   Quand il dépose un justificatif
 *   Alors une corbeille visible lui permet de le retirer
 *   Quand il clique dessus et confirme
 *   Alors le justificatif n'est plus dans la liste
 */
test('a dropped receipt shows a visible remove button', async ({ page }) => {
  await connecter(page);
  await page.goto('/compta/create');
  await page.locator('#fileInput').setInputFiles({
    name: 'justificatif-essai.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from('date;montant\n2026-01-01;10\n'),
  });
  const fichier = page.locator('#fileList .file-item', {
    hasText: 'justificatif-essai.csv',
  });
  const corbeille = fichier.locator('a .fa-trash');
  await expect(corbeille).toBeVisible();
  expect((await corbeille.boundingBox()).width).toBeGreaterThan(5);

  page.once('dialog', (dialogue) => dialogue.accept());
  await corbeille.click();
  await expect(fichier).toHaveCount(0);
});

/**
 * @feature Membres
 * Scénario: On peut écrire à un membre depuis sa fiche
 *   Étant donné un membre qui a une adresse e-mail et pas d'adresse de parents
 *   Quand un administrateur ouvre sa fiche
 *   Alors une enveloppe à côté de l'adresse permet de lui écrire
 *   Et il n'y en a pas à côté de l'adresse vide
 */
test('the member form offers to write to the member', async ({ page }) => {
  await connecter(page);
  await page.goto('/membre/edit/testuser');
  const adresse = await page.locator('input[name="memail"]').inputValue();
  expect(adresse).not.toBe('');
  const parents = await page.locator('input[name="memailparent"]').inputValue();
  expect(parents).toBe('');

  const enveloppes = page.locator('a[href^="mailto:"] .fa-envelope');
  await expect(enveloppes).toHaveCount(1);
  await expect(enveloppes).toBeVisible();
  await expect(page.locator(`a[href="mailto:${adresse}"]`)).toBeVisible();
});
