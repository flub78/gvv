/**
 * Accès aux outils de développeur et aux pages protégées.
 *
 * Ces pages contrôlaient la connexion sauf quand une variable
 * d'environnement du serveur était définie, et deux outils de développeur
 * (import, couverture de tests) ne la contrôlaient plus du tout.
 *
 * @feature Authentification et autorisations
 */
const { test, expect } = require('@playwright/test');

const LOGIN_URL = '/index.php/auth/login';
const NON_DEV_USER = { username: 'abraracourcix', password: 'password' };

const PAGES_PROTEGEES = [
    'import', 'coverage', 'coverage/reset_coverage', 'dbchecks', 'calendar',
    'presences', 'reservations', 'FFVV', 'authorization', 'gestion_roles',
];

async function loginAs(page, user) {
    await page.goto(LOGIN_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

/**
 * @feature Authentification et autorisations
 * Scénario: Les pages protégées demandent une connexion
 *   Étant donné un visiteur qui n'est pas connecté
 *   Quand il ouvre une page réservée aux membres ou un outil de développeur
 *   Alors il est renvoyé vers la page de connexion
 *   Et la page demandée n'est pas exécutée
 */
test('protected pages redirect anonymous visitors to login', async ({ request }) => {
    for (const chemin of PAGES_PROTEGEES) {
        const resp = await request.get('/index.php/' + chemin, { maxRedirects: 0 });
        expect(resp.status(), chemin).toBe(302);
        expect(resp.headers()['location'] || '', chemin).toContain('auth/login');
    }
});

/**
 * @feature Authentification et autorisations
 * Scénario: Les outils de développeur sont refusés aux autres membres
 *   Étant donné un membre connecté qui n'est pas développeur
 *   Quand il ouvre l'import de données ou la couverture des tests
 *   Alors l'accès lui est refusé
 */
test('developer tools are refused to non-developer members', async ({ page }) => {
    await loginAs(page, NON_DEV_USER);
    for (const chemin of ['import', 'coverage', 'coverage/reset_coverage']) {
        const resp = await page.request.get('/index.php/' + chemin, { maxRedirects: 0 });
        expect(resp.status(), chemin).toBe(403);
    }
    await page.goto('/index.php/auth/logout');
});
