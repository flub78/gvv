/**
 * @feature Sauvegarde et migrations
 * Page de migration de la base : accès de l'administrateur, sans rien
 * migrer (lecture seule). Le parcours complet d'une ancienne sauvegarde
 * (restauration, adresses en double, migration) est couvert par
 * application/tests/mysql/RestaurationAncienneSauvegardeTest.php.
 */
const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

test.describe('Page de migration', () => {
  /**
   * Scénario: L'administrateur consulte la page de migration d'une base à jour
   *   Étant donné un administrateur du club connecté
   *   Et une base au niveau du programme
   *   Quand il ouvre la page de migration
   *   Alors il voit le niveau du programme et celui de la base
   *   Et la page indique que la base est à jour
   */
  test('admin sees the migration page of an up-to-date base',
    async ({ page }) => {
      const login = new LoginPage(page);
      await login.open();
      await login.login('testadmin', 'password');

      await page.goto('/index.php/migration');

      await expect(page.locator('#body')).toContainText('Niveau du programme');
      await expect(page.locator('#body')).toContainText('Niveau de la base');
      await expect(page.locator('#body'))
        .toContainText('La base de données est à jour');
    });

  /**
   * Scénario: Le choix des adresses en double ne s'ouvre pas sans migration
   *   Étant donné un administrateur du club connecté
   *   Quand il ouvre directement le choix des adresses en double
   *   Alors il revient sur la page de migration, sans rien modifier
   */
  test('duplicate email choice is not reachable by direct link',
    async ({ page }) => {
      const login = new LoginPage(page);
      await login.open();
      await login.login('testadmin', 'password');

      await page.goto('/index.php/migration/doublons_email');

      await expect(page).toHaveURL(/\/migration\/?$/);
      await expect(page.locator('#body')).toContainText('Niveau de la base');
    });
});
