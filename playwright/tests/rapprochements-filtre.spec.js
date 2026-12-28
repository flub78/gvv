/**
 * Filtre des opérations d'un relevé bancaire importé.
 */
const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');
const RapprochementsPage = require('./helpers/RapprochementsPage');

const filtrer = page => page
  .getByRole('button', { name: 'Filtrer', exact: true }).click();

test.beforeEach(async ({ page }) => {
  const connexion = new LoginPage(page);
  await connexion.open();
  await connexion.login('testadmin', 'password');
  await new RapprochementsPage(page).uploadAndNavigate();
});

/**
 * @feature Comptabilité
 * Scénario: Ne voir que les opérations d'un type
 *   Étant donné un relevé contenant une remise de chèque et un virement reçu
 *   Quand le trésorier ne demande que les virements reçus
 *   Alors seul le virement est affiché et un critère est annoncé
 *   Quand il réinitialise le filtre
 *   Alors les deux opérations sont affichées
 */
test('statement operations are filtered by type', async ({ page }) => {
  const operations = page.locator('table.operations');
  await expect(operations).toHaveCount(2);

  await page.click('#filtre_titre');
  await page.selectOption('#type_selector', { label: 'Virement reçu' });
  await filtrer(page);
  await expect(page.locator('#filtre_titre')).toContainText('1 critère actif');
  await expect(operations).toHaveCount(1);
  await expect(operations).toContainText('OLIVIER MARTIN');

  await page.getByRole('button', { name: 'Réinitialiser' }).click();
  await expect(operations).toHaveCount(2);
});

/**
 * @feature Comptabilité
 * Scénario: Filtrer les écritures pendant un rapprochement manuel
 *   Étant donné un trésorier qui rapproche une opération à la main
 *   Quand il limite les écritures à une période qui exclut cette opération
 *   Alors il reste sur le rapprochement de cette opération
 *   Et la période choisie est affichée
 *   Quand il demande une période à l'envers
 *   Alors un message lui explique l'erreur
 */
test('manual reconciliation keeps its operation', async ({ page }) => {
  const adresse = await page.locator('[onclick*="rapprochement_manuel"]')
    .first().getAttribute('onclick');
  await page.goto(adresse.match(/'([^']+)'/)[1]);
  const operation = page.getByText('DE 1 CHQ 02846').first();
  await expect(operation).toBeVisible();

  await page.click('#filtre_titre');
  await page.fill('#startDate', '2024-01-01');
  await page.fill('#endDate', '2024-01-31');
  await filtrer(page);
  await expect(page).toHaveURL(/rapprochement_manuel\?line=/);
  await expect(operation).toBeVisible();
  await expect(page.locator('#startDate')).toHaveValue('2024-01-01');

  await page.fill('#startDate', '2024-02-01');
  await filtrer(page);
  await expect(page.getByText('doit être antérieure')).toBeVisible();
  await expect(operation).toBeVisible();
});
