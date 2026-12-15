/**
 * Tests du contrôle d'accès aux justificatifs pour les membres non trésoriers.
 *
 * Règles testées :
 *  - Un non-trésorier PEUT voir les justificatifs de ses propres écritures.
 *  - Un non-trésorier NE PEUT PAS créer de justificatifs (bouton "Créer" absent).
 *  - Un non-trésorier NE PEUT PAS accéder aux justificatifs d'un autre compte.
 *
 * Utilisateurs de test (mot de passe: "password") :
 *  - asterix  : rôle "user" uniquement (non trésorier) en sections Planeur(1) et Général(4)
 *  - panoramix: club-admin (trésorier de fait) dans toutes les sections
 *
 * Données de test : le test crée en base, dans la section du compte 411
 * d'asterix, un compte de produits et un compte 411 qui n'appartient à
 * personne, puis deux écritures : l'une sur le compte d'asterix, l'autre sur
 * le compte de personne. Il supprime le tout à la fin, même en cas d'échec.
 * Passant par la base et non par l'application, les écritures ne changent
 * pas les soldes des comptes.
 *
 * Usage :
 *   cd playwright && npx playwright test tests/compta-attachments-non-tresorier.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const MARQUE = `PW justif ${Date.now()}`;

let db;
let section;
let asterixEcritureId = null;
let autreEcritureId = null;

test.describe.configure({ mode: 'serial' });

/** Crée un compte de test dans la section ; renvoie son identifiant */
async function creerCompte(codec, nom) {
    const [r] = await db.query(
        `INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par)
         VALUES (?, '', ?, ?, 1, 0, 0, ?, 'testadmin')`,
        [nom, MARQUE, codec, section]);
    return r.insertId;
}

/** Crée une écriture de test ; renvoie son identifiant */
async function creerEcriture(compte1, compte2) {
    const annee = new Date().getFullYear();
    const [r] = await db.query(
        `INSERT INTO ecritures (annee_exercise, date_creation, date_op, compte1, compte2,
                                montant, description, type, saisie_par, gel, club, categorie)
         VALUES (?, CURDATE(), CURDATE(), ?, ?, 1.00, ?, 0, 'testadmin', 0, ?, 0)`,
        [annee, compte1, compte2, MARQUE, section]);
    return r.insertId;
}

test.describe('Justificatifs — accès non trésorier', () => {

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
        const [[asterix]] = await db.query(
            `SELECT id, club FROM comptes
              WHERE pilote = 'asterix' AND codec = '411' AND actif = 1
              ORDER BY club LIMIT 1`);
        expect(asterix, 'compte 411 d\'asterix (bin/create_test_users.sh)').toBeTruthy();
        section = asterix.club;
        const produits = await creerCompte('706', `${MARQUE} prod`);
        const personne = await creerCompte('411', `${MARQUE} autre`);
        asterixEcritureId = await creerEcriture(asterix.id, produits);
        autreEcritureId = await creerEcriture(personne, produits);
    });

    test.afterAll(async () => {
        if (db) {
            await db.query('DELETE FROM ecritures WHERE description = ?', [MARQUE]);
            await db.query('DELETE FROM comptes WHERE `desc` = ?', [MARQUE]);
            await db.end();
        }
    });

    /** Connexion d'asterix dans la section de son compte */
    async function connecterAsterix(page) {
        const loginPage = new LoginPage(page);
        await loginPage.open();
        await loginPage.login('asterix', 'password', String(section));
    }

    /**
     * @feature Comptabilité
     * Scénario: Un membre ne voit pas les justificatifs du compte d'un autre
     *   Étant donné un membre qui n'est pas trésorier
     *   Et une écriture qui ne concerne pas son compte
     *   Quand il demande les justificatifs de cette écriture
     *   Alors l'accès lui est refusé
     */
    test('refus accès aux justificatifs d\'un autre compte', async ({ page }) => {
        await connecterAsterix(page);

        await page.goto(`/index.php/compta/get_attachments_section/${autreEcritureId}`);
        await page.waitForLoadState('networkidle');

        const content = await page.content();
        expect(content).toContain('Accès non autorisé');
    });

    /**
     * @feature Comptabilité
     * Scénario: Un membre voit les justificatifs de ses propres écritures
     *   Étant donné un membre qui n'est pas trésorier
     *   Et une écriture sur son compte, sans justificatif
     *   Quand il demande les justificatifs de cette écriture
     *   Alors l'accès lui est accordé
     *   Et il lui est indiqué qu'il n'y a aucun justificatif
     */
    test('accès autorisé aux justificatifs de son propre compte', async ({ page }) => {
        await connecterAsterix(page);

        await page.goto(`/index.php/compta/get_attachments_section/${asterixEcritureId}`);
        await page.waitForLoadState('networkidle');

        const content = await page.content();

        // NE DOIT PAS afficher "Accès non autorisé"
        expect(content).not.toContain('Accès non autorisé');
        // DOIT afficher la section justificatifs (vide puisqu'aucun n'a été créé)
        expect(content).toContain('Aucun justificatif');
    });

    /**
     * @feature Comptabilité
     * Scénario: Un membre ne peut pas ajouter de justificatif
     *   Étant donné un membre qui n'est pas trésorier
     *   Et une écriture sur son compte
     *   Quand il consulte les justificatifs de cette écriture
     *   Alors aucun moyen d'en ajouter ne lui est proposé
     */
    test('bouton Créer absent pour un non-trésorier', async ({ page }) => {
        await connecterAsterix(page);

        await page.goto(`/index.php/compta/get_attachments_section/${asterixEcritureId}`);
        await page.waitForLoadState('networkidle');

        const content = await page.content();

        // Le bouton Créer ne doit pas apparaître pour un non-trésorier
        expect(content).not.toContain('showCreateForm');
        expect(content).not.toContain('id="showCreateForm"');
    });
});
