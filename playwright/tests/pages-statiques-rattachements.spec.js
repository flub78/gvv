/**
 * @feature Pages statiques
 *
 * Rattachements des pages : entrée de menu, carte de tableau de bord,
 * recherche du menu pour une page placée nulle part, écran des
 * rattachements de l'administrateur.
 *
 * Les pages sont créées avant les tests et supprimées après, avec leurs
 * rattachements.
 *
 * Usage:
 *   npx playwright test tests/pages-statiques-rattachements.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const suffixe = Date.now().toString(36);
const PAGES = {
    // Réservée au conseil d'administration, placée au menu Membres et sur
    // l'espace personnel
    reservee: { slug: `pw-rattach-ca-${suffixe}`, titre: `Consignes CA ${suffixe}`,
        etat: 'publiee', acces: 'roles', roles: ['ca'],
        menu: `Consignes du conseil ${suffixe}`, carte: `Carte conseil ${suffixe}` },
    // Publique, placée nulle part : seule la recherche la trouve
    orpheline: { slug: `pw-rattach-libre-${suffixe}`, titre: `Aide-mémoire hangar ${suffixe}`,
        etat: 'publiee', acces: 'connectes' },
    // Créée sans rattachement, placée par l'administrateur pendant le test
    admin: { slug: `pw-rattach-admin-${suffixe}`, titre: `Page à placer ${suffixe}`,
        etat: 'publiee', acces: 'connectes' },
};

async function connecter(page, login) {
    const l = new LoginPage(page);
    await l.open();
    await l.login(login, 'password');
}

test.describe.configure({ mode: 'serial' });

test.describe('Pages statiques : rattachements', () => {

    test.beforeAll(async () => {
        const db = await mysql.createConnection({ ...DB_CONFIG, charset: 'utf8mb4' });
        try {
            for (const p of Object.values(PAGES)) {
                const [r] = await db.query(
                    'INSERT INTO pages (slug, titre, markdown, etat, acces, created_at, updated_at)'
                    + ' VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                    [p.slug, p.titre, `Contenu de ${p.titre}`, p.etat, p.acces]);
                p.id = r.insertId;
                for (const role of p.roles || []) {
                    await db.query('INSERT INTO pages_roles (page_id, role) VALUES (?, ?)', [p.id, role]);
                }
            }
            const r = PAGES.reservee;
            await db.query(
                "INSERT INTO pages_emplacements (page_id, type, menu, libelle, icone, couleur, ordre)"
                + " VALUES (?, 'menu', 'membres', ?, 'fa-book', 'text-success', 0)", [r.id, r.menu]);
            await db.query(
                "INSERT INTO pages_emplacements (page_id, type, tableau_de_bord, rubrique, libelle, ordre)"
                + " VALUES (?, 'tableau_de_bord', 'user', NULL, ?, 0)", [r.id, r.carte]);
        } finally {
            await db.end();
        }
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            for (const p of Object.values(PAGES)) {
                // Rôles et rattachements suivent la page
                if (p.id) await db.query('DELETE FROM pages WHERE id = ?', [p.id]);
            }
        } finally {
            await db.end();
        }
    });

    /**
     * Scénario: Une page réservée apparaît au menu et sur le tableau de bord de ceux qui peuvent la lire
     *   Étant donné une page réservée au conseil d'administration
     *   Et placée dans le menu Membres et sur l'espace personnel
     *   Quand un membre du conseil se connecte
     *   Alors le menu Membres lui propose la page
     *   Et son espace personnel affiche une carte qui mène à la page
     */
    test('placed page shows in menu and dashboard for an allowed role', async ({ page }) => {
        await connecter(page, 'testca');

        const entree = page.locator('#mynavbar a.dropdown-item', { hasText: PAGES.reservee.menu });
        await expect(entree).toHaveCount(1);
        await expect(entree).toHaveAttribute('href', new RegExp(`pages/${PAGES.reservee.slug}$`));

        await page.goto('/index.php/welcome/section/user');
        const carte = page.locator('.sub-card', { hasText: PAGES.reservee.carte });
        await expect(carte).toBeVisible();
        await carte.locator('a').click();
        await expect(page.locator('h2', { hasText: PAGES.reservee.titre })).toBeVisible();
    });

    /**
     * Scénario: Une page réservée n'apparaît pas pour un membre qui ne peut pas la lire
     *   Étant donné la même page réservée au conseil d'administration
     *   Quand un membre qui n'en fait pas partie se connecte
     *   Alors ni son menu ni son espace personnel ne mentionnent la page
     */
    test('placed page is hidden from a member without the role', async ({ page }) => {
        await connecter(page, 'testuser');

        await expect(page.locator('#mynavbar a.dropdown-item', { hasText: PAGES.reservee.menu })).toHaveCount(0);
        await page.goto('/index.php/welcome/section/user');
        await expect(page.locator('.sub-card', { hasText: PAGES.reservee.carte })).toHaveCount(0);
    });

    /**
     * Scénario: Une page placée nulle part est trouvée par la recherche du menu
     *   Étant donné une page publiée, ouverte aux membres, sans entrée de menu ni carte
     *   Quand un membre cherche son titre dans la recherche du menu
     *   Alors la page est proposée, rangée sous « Pages »
     *   Et le résultat mène à la page
     */
    test('unplaced page is found by the menu search', async ({ page }) => {
        await connecter(page, 'testuser');

        await page.locator('#menu-search input').fill(`hangar ${suffixe}`);
        const resultat = page.locator('#menu-search .menu-search-results a',
            { hasText: PAGES.orpheline.titre });
        await expect(resultat).toBeVisible();
        await expect(resultat).toContainText('Pages');
        await resultat.click();
        await expect(page.locator('h2', { hasText: PAGES.orpheline.titre })).toBeVisible();
    });

    /**
     * Scénario: L'administrateur place une page dans un menu réservé, puis la retire
     *   Étant donné une page publiée placée nulle part
     *   Quand l'administrateur choisit de la placer dans le menu Gestion
     *   Alors il est prévenu que ce menu n'est pas affiché à tous les membres
     *   Et après l'enregistrement, un message confirme l'emplacement et rappelle cette limite
     *   Et l'entrée apparaît dans son menu
     *   Quand il modifie le libellé de cet emplacement
     *   Alors un message le confirme et le menu affiche le nouveau libellé, une seule fois
     *   Quand il retire la page de cet emplacement
     *   Alors un message le confirme et l'entrée disparaît du menu
     */
    test('admin places a page in a restricted menu, edits it, then removes it', async ({ page }) => {
        const libelle = `Entrée gestion ${suffixe}`;
        await connecter(page, 'testadmin');
        await page.goto(`/index.php/pages_admin/edit/${PAGES.admin.id}`);

        const form = page.locator('#form-emplacement');
        await expect(page.locator('#rattachements')).toContainText('placée nulle part');
        await form.locator('#type-menu').check();
        await form.locator('#emplacement-menu').selectOption('gestion');
        await expect(page.locator('#avertissement-menu')).toBeVisible();
        await expect(page.locator('#avertissement-menu')).toContainText('conseil d\'administration');
        await form.locator('#emplacement-libelle').fill(libelle);
        await form.locator('#enregistrer-emplacement').click();

        const succes = page.locator('#rattachements .alert-success');
        await expect(succes).toContainText('Page placée');
        await expect(succes).toContainText('Les autres membres ne verront pas la page');
        await expect(page.locator('#liste-emplacements')).toContainText(libelle);
        await expect(page.locator('#mynavbar a.dropdown-item', { hasText: libelle })).toHaveCount(1);

        const nouveau = `Entrée renommée ${suffixe}`;
        await page.locator('#liste-emplacements a[href*="emplacement="]').click();
        await expect(form.locator('#emplacement-libelle')).toHaveValue(libelle);
        await form.locator('#emplacement-libelle').fill(nouveau);
        await form.locator('#enregistrer-emplacement').click();
        await expect(page.locator('#rattachements .alert-success')).toContainText('Emplacement enregistré');
        await expect(page.locator('#liste-emplacements tbody tr')).toHaveCount(1);
        await expect(page.locator('#liste-emplacements')).toContainText(nouveau);
        await expect(page.locator('#mynavbar a.dropdown-item', { hasText: nouveau })).toHaveCount(1);
        await expect(page.locator('#mynavbar a.dropdown-item', { hasText: libelle })).toHaveCount(0);

        page.once('dialog', d => d.accept());
        await page.locator('#liste-emplacements a.btn-danger').click();
        await expect(page.locator('#rattachements .alert-success')).toContainText('Page retirée');
        await expect(page.locator('#liste-emplacements')).toHaveCount(0);
        await expect(page.locator('#mynavbar a.dropdown-item', { hasText: nouveau })).toHaveCount(0);
    });

    /**
     * Scénario: Un emplacement incomplet est refusé avec un message
     *   Étant donné une page publiée placée nulle part
     *   Quand l'administrateur enregistre une carte de tableau de bord sans libellé
     *   Alors un message lui demande le libellé
     *   Et la page reste placée nulle part
     */
    test('placement without label is rejected with a message', async ({ page }) => {
        await connecter(page, 'testadmin');
        await page.goto(`/index.php/pages_admin/edit/${PAGES.admin.id}`);

        const form = page.locator('#form-emplacement');
        await form.locator('#type-tableau_de_bord').check();
        await form.locator('#emplacement-tableau').selectOption('formation');
        await form.locator('#emplacement-libelle').fill('');
        // Contourne la vérification du navigateur pour tester celle du serveur
        await form.evaluate(f => f.noValidate = true);
        await form.locator('#enregistrer-emplacement').click();

        await expect(page.locator('#rattachements .alert-danger')).toContainText('libellé est obligatoire');
        await expect(page.locator('#liste-emplacements')).toHaveCount(0);
        await expect(page.locator('#type-tableau_de_bord')).toBeChecked();
    });
});
