/**
 * Espace personnel : cartes de compte et d'approvisionnement par section.
 *
 * Chaque carte « Mon compte - section » et « Approvisionner mon compte section »
 * bascule la section active sur celle du compte avant d'ouvrir la page, pour
 * que le relevé, ses liens et le paiement concernent bien ce compte.
 *
 * Utilisateurs de test (bin/create_test_users.sh) :
 *   - asterix  : membre (rôle user) en Planeur (1) et Général (4)
 *   - goudurix : trésorier en Avion (3) et Général (4)
 * Les écritures et le compte ULM d'asterix sont créés par le test et supprimés à la fin.
 *
 * Usage:
 *   npx playwright test tests/dashboard-comptes-par-section.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const { sansSections } = require('./helpers/clubDonnees');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const PASSWORD = 'password';
const SECTIONS = { Planeur: 1, ULM: 2, Avion: 3, 'Général': 4 };

// Ces tests modifient les comptes d'asterix et de goudurix : pas en parallèle.
test.describe.configure({ mode: 'serial' });

async function login(page, username, section) {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(username, PASSWORD, String(section));
    await loginPage.verifyLoggedIn();
}

async function openPersonalSpace(page) {
    await page.goto('/index.php/welcome/section/user');
    await page.waitForLoadState('domcontentloaded');
}

/** La carte de l'espace personnel dont le titre est exactement `title`. */
function card(page, title) {
    return page.locator('.sub-card').filter({
        has: page.locator('.card-title', { hasText: new RegExp(`^\\s*${title}\\s*$`) }),
    });
}

async function activeSection(page) {
    return page.locator('select[name="section"]').first().inputValue();
}

async function compte411(db, pilote, club) {
    const [rows] = await db.query(
        "SELECT id FROM comptes WHERE pilote = ? AND codec = '411' AND club = ? AND actif = 1 AND masked = 0",
        [pilote, club]);
    expect(rows.length, `compte 411 de ${pilote} en section ${club}`).toBe(1);
    return rows[0].id;
}

async function compteProduit(db, club) {
    const [rows] = await db.query(
        "SELECT id, nom FROM comptes WHERE club = ? AND codec LIKE '7%' AND actif = 1 ORDER BY id LIMIT 1",
        [club]);
    expect(rows.length, `un compte de produit en section ${club}`).toBe(1);
    return rows[0];
}

/** Écriture qui débite `debite` (solde négatif pour un 411) au profit de `credite`. */
async function insertEcriture(db, club, debite, credite, montant, description) {
    const today = new Date().toISOString().slice(0, 10);
    const [res] = await db.query(
        `INSERT INTO ecritures (annee_exercise, date_creation, date_op, compte1, compte2, montant,
            description, saisie_par, gel, club, categorie, created_by, created_at, updated_by, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'testadmin', 0, ?, 0, 'testadmin', NOW(), 'testadmin', NOW())`,
        [Number(today.slice(0, 4)), today, today, debite, credite, montant, description, club]);
    return res.insertId;
}

/** Compte 411 d'asterix dans une section où il n'est pas actif (supprimé par l'appelant). */
async function createFormerMemberAccount(db, club) {
    const [existing] = await db.query(
        "SELECT COUNT(*) AS n FROM comptes WHERE pilote = 'asterix' AND codec = '411' AND club = ?", [club]);
    expect(existing[0].n, 'asterix has no account in this section before the test').toBe(0);
    const [res] = await db.query(
        `INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par,
            created_by, created_at, updated_by, updated_at)
         VALUES ('(411) Asterix Le Gaulois', 'asterix', 'playwright ancien compte', '411', 1, 0, 0, ?,
            'testadmin', 'testadmin', NOW(), 'testadmin', NOW())`, [club]);
    return res.insertId;
}

test.describe('Espace personnel - comptes par section', () => {
    test.beforeAll(async () => {
        test.skip(...await sansSections('Planeur', 'ULM', 'Avion', 'Général'));
    });

    /**
     * @feature Tableau de bord
     * Scénario: Chaque carte de compte mène au relevé du compte de sa section
     *   Étant donné un membre qui a un compte dans les sections Planeur et Général
     *   Et qui est connecté dans la section Planeur
     *   Quand il ouvre la carte de son compte Général depuis son espace personnel
     *   Alors il voit le relevé de son compte Général
     *   Et la section active est devenue Général
     *   Quand il revient à son espace personnel et ouvre la carte de son compte Planeur
     *   Alors il voit le relevé de son compte Planeur
     *   Et la section active est redevenue Planeur
     */
    test('member card of each section opens the right account', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            await login(page, 'asterix', SECTIONS.Planeur);
            for (const name of ['Général', 'Planeur']) {
                const accountId = await compte411(db, 'asterix', SECTIONS[name]);
                await openPersonalSpace(page);
                await card(page, `Mon compte - ${name}`).getByRole('link').click();
                await page.waitForLoadState('domcontentloaded');

                expect(page.url()).toContain('compta/mon_compte');
                expect(await activeSection(page)).toBe(String(SECTIONS[name]));
                await expect(page.locator('body')).toContainText(`Section: ${name}`);
                expect(await page.content()).toContain(`datatable_journal_compte/${accountId}`);
            }
        } finally {
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Approvisionner le compte d'une autre section que la section active
     *   Étant donné un membre qui a un compte dans les sections Planeur et Général
     *   Et qui est connecté dans la section Planeur
     *   Quand il choisit d'approvisionner son compte Général depuis son espace personnel
     *   Alors la page de paiement concerne la section Général
     *   Et la section active est devenue Général
     */
    test('provision card of a non active section opens payment for that section', async ({ page }) => {
        await login(page, 'asterix', SECTIONS.Planeur);
        await openPersonalSpace(page);
        await expect(card(page, 'Approvisionner mon compte Planeur \\(CB\\)')).toHaveCount(1);
        await card(page, 'Approvisionner mon compte Général \\(CB\\)').getByRole('link').click();
        await page.waitForLoadState('domcontentloaded');

        expect(page.url()).toContain('paiements_en_ligne/demande');
        await expect(page.locator('body')).toContainText('Section : Général');
        expect(await activeSection(page)).toBe(String(SECTIONS['Général']));
    });

    /**
     * @feature Tableau de bord
     * Scénario: Payer sa cotisation proposée par une autre section que la section active
     *   Étant donné un membre des sections Planeur et Général
     *   Et une cotisation proposée par la section Général
     *   Et un membre qui n'a pas encore payé sa cotisation de l'année à venir
     *   Et qui est connecté dans la section Planeur
     *   Quand il ouvre son espace personnel
     *   Alors on lui propose de payer sa cotisation dans la section Général
     *   Quand il choisit de la payer
     *   Alors la page de paiement lui propose la cotisation de la section Général
     *   Et la section active est devenue Général
     */
    test('cotisation card of a non active section opens the cotisation payment', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        const club = SECTIONS['Général'];
        const now = new Date();
        const targetYear = now.getMonth() === 11 ? now.getFullYear() + 1 : now.getFullYear();
        const today = now.toISOString().slice(0, 10);
        const label = 'Cotisation playwright tableau de bord';
        let produitId = null;
        let tarifId = null;
        let savedLicences = [];
        try {
            // Cotisation de l'année cible déjà payée : mise de côté, restaurée à la fin
            [savedLicences] = await db.query(
                "SELECT * FROM licences WHERE pilote = 'asterix' AND year = ? AND type = 0", [targetYear]);
            await db.query("DELETE FROM licences WHERE pilote = 'asterix' AND year = ? AND type = 0", [targetYear]);

            const compte = await compteProduit(db, club);
            const [p] = await db.query(
                `INSERT INTO produits (reference, description, compte, club, is_cotisation, nb_personnes_max, public,
                    created_by, created_at, updated_by, updated_at)
                 VALUES ('pw_cotis_dashboard', ?, ?, ?, 1, 1, 1, 'testadmin', NOW(), 'testadmin', NOW())`,
                [label, compte.id, club]);
            produitId = p.insertId;
            const [t] = await db.query(
                `INSERT INTO tarifs (produit_id, date, prix, nb_tickets, created_by, created_at, updated_by, updated_at)
                 VALUES (?, ?, 12.34, 0, 'testadmin', NOW(), 'testadmin', NOW())`, [produitId, today]);
            tarifId = t.insertId;

            await login(page, 'asterix', SECTIONS.Planeur);
            await openPersonalSpace(page);
            const cotisationCard = card(page, 'Prendre ma cotisation').filter({ hasText: 'Général' });
            await expect(cotisationCard).toHaveCount(1);
            await cotisationCard.getByRole('link').click();
            await page.waitForLoadState('domcontentloaded');

            expect(page.url()).toContain('paiements_en_ligne/cotisation');
            expect(await activeSection(page)).toBe(String(club));
            await expect(page.locator('body')).toContainText(label);
        } finally {
            if (tarifId) await db.query('DELETE FROM tarifs WHERE id = ?', [tarifId]);
            if (produitId) await db.query('DELETE FROM produits WHERE id = ?', [produitId]);
            for (const row of savedLicences) {
                await db.query('INSERT INTO licences SET ?', [row]);
            }
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Un simple membre ne voit pas de liens vers les comptes d'en face
     *   Étant donné un membre sans responsabilité de trésorier
     *   Et une opération sur son compte Général
     *   Quand il ouvre le relevé de son compte Général depuis son espace personnel
     *   Alors il voit le nom du compte d'en face
     *   Mais ce nom n'est pas un lien
     */
    test('plain member sees the other account as text, not a link', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        let entryId = null;
        try {
            const club = SECTIONS['Général'];
            const own = await compte411(db, 'asterix', club);
            const produit = await compteProduit(db, club);
            entryId = await insertEcriture(db, club, own, produit.id, 1.00, 'playwright carte compte membre');

            await login(page, 'asterix', SECTIONS.Planeur);
            await openPersonalSpace(page);
            await card(page, 'Mon compte - Général').getByRole('link').click();
            await page.waitForLoadState('domcontentloaded');

            const row = page.locator('tr', { hasText: 'playwright carte compte membre' });
            await expect(row).toContainText(produit.nom);
            await expect(row.locator('a', { hasText: produit.nom })).toHaveCount(0);
        } finally {
            if (entryId) await db.query('DELETE FROM ecritures WHERE id = ?', [entryId]);
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Un trésorier suit le lien du compte d'en face depuis son relevé d'une autre section
     *   Étant donné un trésorier des sections Avion et Général
     *   Et une opération sur son compte Avion
     *   Et qui est connecté dans la section Général
     *   Quand il ouvre le relevé de son compte Avion depuis son espace personnel
     *   Et qu'il clique sur le compte d'en face de cette opération
     *   Alors il voit le relevé de ce compte d'en face, dans la section Avion
     *   Et l'opération y figure
     */
    test('treasurer follows the other account link to the right account', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        let entryId = null;
        try {
            const club = SECTIONS.Avion;
            const own = await compte411(db, 'goudurix', club);
            const produit = await compteProduit(db, club);
            entryId = await insertEcriture(db, club, own, produit.id, 1.00, 'playwright carte compte tresorier');

            await login(page, 'goudurix', SECTIONS['Général']);
            await openPersonalSpace(page);
            await card(page, 'Mon compte - Avion').getByRole('link').click();
            await page.waitForLoadState('domcontentloaded');
            expect(await activeSection(page)).toBe(String(club));

            const row = page.locator('tr', { hasText: 'playwright carte compte tresorier' });
            await row.locator('a', { hasText: produit.nom }).click();
            await page.waitForLoadState('domcontentloaded');

            expect(page.url()).toContain(`compta/journal_compte/${produit.id}`);
            expect(await page.content()).toContain(`datatable_journal_compte/${produit.id}`);
            await expect(page.locator('body')).toContainText('Section: Avion');
            await expect(page.locator('#journal-table tbody')).toContainText('playwright carte compte tresorier');
        } finally {
            if (entryId) await db.query('DELETE FROM ecritures WHERE id = ?', [entryId]);
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Un ancien membre d'une section n'y voit son compte que s'il reste un solde
     *   Étant donné un membre qui a gardé un compte dans la section ULM où il n'est plus actif
     *   Et ce compte est soldé
     *   Quand il ouvre son espace personnel
     *   Alors il ne voit ni la carte de ce compte ni la proposition de l'approvisionner
     *   Quand ce compte devient créditeur
     *   Alors il voit la carte de ce compte
     *   Mais on ne lui propose pas de l'approvisionner
     *   Quand il ouvre la carte de ce compte
     *   Alors il voit le relevé de son compte ULM
     *   Et il reste dans sa section active
     */
    test('former member sees an inactive section account only when it is not settled', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        let compteId = null;
        let entryId = null;
        try {
            const club = SECTIONS.ULM;
            compteId = await createFormerMemberAccount(db, club);

            await login(page, 'asterix', SECTIONS.Planeur);
            await openPersonalSpace(page);
            await expect(card(page, 'Mon compte - Planeur')).toHaveCount(1);
            await expect(card(page, 'Mon compte - ULM')).toHaveCount(0);
            await expect(card(page, 'Approvisionner mon compte ULM \\(CB\\)')).toHaveCount(0);

            const produit = await compteProduit(db, club);
            entryId = await insertEcriture(db, club, produit.id, compteId, 50.00, 'playwright avoir ancien membre');

            await openPersonalSpace(page);
            await expect(card(page, 'Approvisionner mon compte ULM \\(CB\\)')).toHaveCount(0);
            await card(page, 'Mon compte - ULM').getByRole('link').click();
            await page.waitForLoadState('domcontentloaded');

            expect(page.url()).toContain(`compta/mon_compte/${club}`);
            await expect(page.locator('body')).toContainText('Section: ULM');
            expect(await page.content()).toContain(`datatable_journal_compte/${compteId}`);
            expect(await activeSection(page)).toBe(String(SECTIONS.Planeur));
        } finally {
            if (entryId) await db.query('DELETE FROM ecritures WHERE id = ?', [entryId]);
            if (compteId) await db.query('DELETE FROM comptes WHERE id = ?', [compteId]);
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Un ancien membre débiteur d'une section peut approvisionner ce compte
     *   Étant donné un membre qui a gardé un compte débiteur dans la section ULM où il n'est plus actif
     *   Et qui est connecté dans la section Planeur
     *   Quand il ouvre son espace personnel
     *   Alors on lui propose d'approvisionner son compte ULM
     *   Quand il choisit de l'approvisionner
     *   Alors la page de paiement concerne la section ULM
     *   Et il reste connecté dans la section Planeur
     *   Quand il saisit un montant refusé
     *   Alors le formulaire lui est représenté avec l'erreur, toujours pour la section ULM
     */
    test('former member in debt can provision the inactive section account', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        let compteId = null;
        let entryId = null;
        try {
            const club = SECTIONS.ULM;
            compteId = await createFormerMemberAccount(db, club);
            const produit = await compteProduit(db, club);
            entryId = await insertEcriture(db, club, compteId, produit.id, 50.00, 'playwright dette ancien membre');

            await login(page, 'asterix', SECTIONS.Planeur);
            await openPersonalSpace(page);
            await card(page, 'Approvisionner mon compte ULM \\(CB\\)').getByRole('link').click();
            await page.waitForLoadState('domcontentloaded');

            expect(page.url()).toContain(`paiements_en_ligne/demande/${club}`);
            await expect(page.locator('body')).toContainText('Section : ULM');
            expect(await activeSection(page)).toBe(String(SECTIONS.Planeur));

            // Montant au-delà du maximum : refusé par le serveur, sans paiement créé
            const max = Number(await page.locator('#montant').getAttribute('max'));
            await page.locator('#montant').evaluate(el => { el.removeAttribute('max'); el.removeAttribute('min'); });
            await page.fill('#montant', String(max + 1000));
            await page.click('button[name="button"][value="valider"]');
            await page.waitForLoadState('domcontentloaded');

            expect(page.url()).toContain(`paiements_en_ligne/demande/${club}`);
            await expect(page.locator('.alert-danger')).toBeVisible();
            await expect(page.locator('body')).toContainText('Section : ULM');
            expect(await page.locator('form[name="saisie"]').getAttribute('action')).toContain(`demande/${club}`);
        } finally {
            if (entryId) await db.query('DELETE FROM ecritures WHERE id = ?', [entryId]);
            if (compteId) await db.query('DELETE FROM comptes WHERE id = ?', [compteId]);
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Un ancien membre ne peut pas approvisionner un compte soldé d'une section
     *   Étant donné un membre qui a gardé un compte soldé dans la section ULM où il n'est plus actif
     *   Quand il demande la page de paiement de ce compte
     *   Alors il revient à son espace personnel avec un message expliquant pourquoi
     */
    test('former member cannot provision a settled inactive section account', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        let compteId = null;
        try {
            compteId = await createFormerMemberAccount(db, SECTIONS.ULM);

            await login(page, 'asterix', SECTIONS.Planeur);
            await page.goto(`/index.php/paiements_en_ligne/demande/${SECTIONS.ULM}`);
            await page.waitForLoadState('domcontentloaded');

            expect(page.url()).toContain('welcome/section/user');
            await expect(page.locator('.alert-danger')).toContainText('plus actif dans cette section');
        } finally {
            if (compteId) await db.query('DELETE FROM comptes WHERE id = ?', [compteId]);
            await db.end();
        }
    });

    /**
     * @feature Tableau de bord
     * Scénario: Impossible de basculer vers une section où l'on n'a pas de compte
     *   Étant donné un membre qui n'a pas de compte dans la section Avion
     *   Quand il demande à ouvrir son compte dans la section Avion
     *   Alors il revient à l'accueil avec un message lui indiquant que le compte n'existe pas
     *   Et il reste connecté dans sa section active
     */
    test('switching to a section without account is refused with a message', async ({ page }) => {
        await login(page, 'asterix', SECTIONS.Planeur);
        await expectSwitchRefused(page, SECTIONS.Avion);
    });

    /**
     * @feature Tableau de bord
     * Scénario: Impossible de basculer vers une section où l'on n'est plus actif
     *   Étant donné un membre qui a gardé un compte dans la section ULM où il n'est plus actif
     *   Quand il demande à ouvrir son compte en passant dans la section ULM
     *   Alors il revient à l'accueil avec un message
     *   Et il reste connecté dans sa section active
     */
    test('switching to a section where the member is not active is refused', async ({ page }) => {
        const db = await mysql.createConnection(DB_CONFIG);
        let compteId = null;
        try {
            compteId = await createFormerMemberAccount(db, SECTIONS.ULM);

            await login(page, 'asterix', SECTIONS.Planeur);
            await expectSwitchRefused(page, SECTIONS.ULM);
        } finally {
            if (compteId) await db.query('DELETE FROM comptes WHERE id = ?', [compteId]);
            await db.end();
        }
    });
});

/** Demande la bascule vers `section` (POST avec jeton) et vérifie le refus visible. */
async function expectSwitchRefused(page, section) {
    await openPersonalSpace(page);
    await page.evaluate((target) => {
        const form = document.createElement('form');
        form.method = 'post';
        form.action = `/index.php/compta/aller_section/${target}/compte`;
        document.body.appendChild(form);
        form.submit();
    }, section);
    await page.waitForURL(/welcome/);
    await expect(page.locator('.alert-danger')).toContainText("Le compte n'existe pas");
    expect(await activeSection(page)).toBe(String(SECTIONS.Planeur));
}
