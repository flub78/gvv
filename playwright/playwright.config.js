// @ts-check
import { defineConfig, devices } from '@playwright/test';
import { siteUrl, testedClub } from './tests/helpers/gvvPaths.js';

// Site testé : BASE_URL, ou l'adresse du club GVV_TENANT en hébergement
// commun, ou gvv.net. Fixé ici pour que les tests, et les commandes PHP
// qu'ils lancent, visent tous le même club.
process.env.BASE_URL = siteUrl();
if (testedClub() && !process.env.GVV_TENANT) {
  process.env.GVV_TENANT = testedClub();
}

/**
 * Read environment variables from file.
 * https://github.com/motdotla/dotenv
 */
// import dotenv from 'dotenv';
// import path from 'path';
// dotenv.config({ path: path.resolve(__dirname, '.env') });

/**
 * @see https://playwright.dev/docs/test-configuration
 */
export default defineConfig({
  testDir: './tests',
  globalSetup: './global-setup.js',
  globalTeardown: './global-teardown.js',
  /* Run tests in files in parallel */
  fullyParallel: true,
  /* Fail the build on CI if you accidentally left test.only in the source code. */
  forbidOnly: !!process.env.CI,
  /* Retry on CI only */
  retries: process.env.CI ? 2 : 0,
  /* Opt out of parallel tests on CI. */
  workers: process.env.CI ? 1 : undefined,
  /* Reporter to use. See https://playwright.dev/docs/test-reporters */
  reporter: [
    ['html'],
    ['junit', { outputFile: 'test-results/playwright-junit.xml' }],
  ],
  /* Global timeout for each test */
  timeout: 60000,
  /* Expect timeout for assertions */
  expect: {
    timeout: 10000,
  },
  /* Shared settings for all the projects below. See https://playwright.dev/docs/api/class-testoptions. */
  use: {
    /* Base URL to use in actions like `await page.goto('')`. */
    baseURL: process.env.BASE_URL,

    /* Collect trace when retrying the failed test. See https://playwright.dev/docs/trace-viewer */
    trace: 'on-first-retry',
    /* Take screenshot on failure */
    screenshot: 'only-on-failure',
    /* Action timeout */
    actionTimeout: 15000,
    /* Navigation timeout */
    navigationTimeout: 30000,
  },

  /* Configure projects for major browsers */
  projects: [
    /**
     * Tests destructeurs / modificateurs d'état global (base de données, sections).
     * Exécutés en premier, séquentiellement, avant tous les autres tests.
     * Inclure ici tout test qui :
     *   - exécute des migrations (downgrade/upgrade)
     *   - modifie des enregistrements partagés (sections, configuration)
     *   - effectue des backup/restore
     */
    {
      name: 'sequential',
      use: { ...devices['Desktop Chrome'] },
      testMatch: [
        '**/migration-test.spec.js',
        '**/categorie-seance-test.spec.js',
        '**/sections_menu_flags.spec.js',
      ],
      fullyParallel: false,
    },

    /**
     * Rapprochements bancaires : un seul worker. GVV garde le relevé importé
     * dans un répertoire de travail unique, que chaque import vide : deux
     * fichiers de tests en parallèle se retirent mutuellement leur relevé.
     * S'exécute en même temps que les autres projets.
     */
    {
      name: 'rapprochements',
      use: { ...devices['Desktop Chrome'] },
      testMatch: ['**/rapprochements-*.spec.js'],
      workers: 1,
    },

    /**
     * Hébergement multi-clubs : un seul worker. Ces tests changent les
     * déclarations des clubs, l'index des adresses et le mot de passe de la
     * console, communs à toute la plateforme, puis les rétablissent : en
     * parallèle, l'un rétablirait l'état que l'autre est en train d'examiner.
     */
    {
      name: 'multi-clubs',
      use: { ...devices['Desktop Chrome'] },
      testMatch: ['**/multi-clubs-*.spec.js'],
      workers: 1,
    },

    /**
     * Page Configuration : un seul worker. Ces tests changent les fichiers de
     * configuration du club puis les rétablissent en entier : en parallèle,
     * l'un effacerait les réglages que l'autre est en train d'examiner.
     */
    {
      name: 'configuration',
      use: { ...devices['Desktop Chrome'] },
      testMatch: ['**/parametres-*.spec.js', '**/banniere-*.spec.js'],
      workers: 1,
    },

    /**
     * Tous les autres tests : exécutés en parallèle.
     * Utiliser "npm test" ou "npm run test:all" pour exécuter sequential en premier.
     * Pour le développement quotidien : npx playwright test --project=chromium
     */
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
      testIgnore: [
        '**/migration-test.spec.js',
        '**/categorie-seance-test.spec.js',
        '**/sections_menu_flags.spec.js',
        '**/rapprochements-*.spec.js',
        '**/multi-clubs-*.spec.js',
        '**/parametres-*.spec.js',
        '**/banniere-*.spec.js',
      ],
    },
  ],

  /* Run your local dev server before starting the tests */
  // webServer: {
  //   command: 'npm run start',
  //   url: 'http://localhost:3000',
  //   reuseExistingServer: !process.env.CI,
  // },
});

