/**
 * Playwright smoke tests – Newsletter de veille (P1)
 *
 * Scenarios:
 *   1. Public subscribe form: fills name + email → success message displayed
 *   2. Confirm subscription via the token stored in the DB; the latest issue
 *      (a test edition whose PDF is missing, so no email is sent) is reported
 *      as not delivered
 *   3. Public unsubscribe via the unsubscribe token
 *   4. A logged-in member can access the newsletter archive
 *   5. A club-admin can access the admin page and the publish form
 *   6. A non-admin member cannot access newsletter_admin (redirected/403)
 *
 * Prerequisites: test users asterix (member), panoramix (club-admin),
 *   migration 181, feature flag veille = true.
 * The test creates its own subscriber row and removes it in afterAll.
 *
 * @feature Newsletter
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

test.describe.configure({ mode: 'serial' });

const MEMBER = { username: 'asterix',    password: 'password' };
const ADMIN  = { username: 'panoramix',  password: 'password' };
const TEST_EMAIL = 'zztest_playwright_newsletter@example.test';

let db;
let confirmToken;
let unsubToken;

async function login(page, user) {
    await page.goto('/index.php/auth/login');
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function cleanup(db) {
    await db.query("DELETE FROM newsletter_sendings WHERE subscriber_id IN (SELECT id FROM newsletter_subscribers WHERE email = ?)", [TEST_EMAIL]);
    await db.query('DELETE FROM newsletter_subscribers WHERE email = ?', [TEST_EMAIL]);
    await db.query("DELETE FROM newsletters WHERE title LIKE 'ZZTest Playwright%'");
}

test.beforeAll(async () => {
    db = await mysql.createConnection(DB_CONFIG);
    await cleanup(db);
});

test.afterAll(async () => {
    await cleanup(db);
    await db.end();
});

// ─── Test 1 : formulaire d'abonnement public ──────────────────────────────────
/**
 * Scénario: Un visiteur demande son abonnement à la newsletter
 *   Étant donné une adresse qui n'est pas abonnée
 *   Quand un visiteur saisit son nom et son adresse sur la page d'abonnement
 *   Alors un message confirme la demande et rappelle son adresse
 *   Et sa demande attend sa confirmation
 */
test('subscribe form shows success message', async ({ page }) => {
    await page.goto('/index.php/newsletter_public/subscribe');
    await expect(page.locator('h3')).toContainText("S'abonner");

    await page.fill('input[name="first_name"]', 'PlaywrightTest');
    await page.fill('input[name="last_name"]',  'User');
    await page.fill('input[name="email"]',       TEST_EMAIL);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');

    // Le message flash de succès doit contenir l'email
    await expect(page.locator('.alert-success')).toContainText(TEST_EMAIL);

    // Le token de confirmation doit exister en base
    const [rows] = await db.query('SELECT confirmation_token, unsubscribe_token FROM newsletter_subscribers WHERE email = ?', [TEST_EMAIL]);
    expect(rows.length).toBe(1);
    confirmToken = rows[0].confirmation_token;
    unsubToken   = rows[0].unsubscribe_token;
    expect(confirmToken).toBeTruthy();
});

// ─── Test 2 : confirmation de l'abonnement et envoi du dernier numéro ────────
/**
 * Scénario: Un abonné est prévenu si le dernier numéro n'a pas pu lui être envoyé
 *   Étant donné une demande d'abonnement en attente
 *   Et un dernier numéro dont le document est introuvable
 *   Quand le visiteur confirme son abonnement
 *   Alors son abonnement est actif
 *   Et il est informé que l'envoi du dernier numéro a échoué et sera repris
 */
test('confirm subscription via token reports the latest issue sending', async ({ page }) => {
    // Dernier numéro paru : édition de test publiée dans le futur, PDF absent
    const now = new Date().toISOString().slice(0, 19).replace('T', ' ');
    const [ins] = await db.query(
        `INSERT INTO newsletters (title, period_start, period_end, status, review_iteration, pdf_path, published_at,
                                  created_at, updated_at, created_by, updated_by)
         VALUES ('ZZTest Playwright dernier numéro', '2099-01-01', '2099-01-31', 'published', 0,
                 './uploads/newsletters/zztest_playwright_absent.pdf', '2099-02-01 10:00:00', ?, ?, 'playwright', 'playwright')`,
        [now, now]);

    await page.goto('/index.php/newsletter_public/confirm/' + confirmToken);
    await expect(page.locator('.alert-warning')).toContainText("l'envoi du dernier numéro paru a échoué ; il vous sera renvoyé");

    const [rows] = await db.query('SELECT id, confirmed FROM newsletter_subscribers WHERE email = ?', [TEST_EMAIL]);
    expect(Number(rows[0].confirmed)).toBe(1);
    const [sent] = await db.query('SELECT COUNT(*) AS n FROM newsletter_sendings WHERE newsletter_id = ? AND subscriber_id = ?',
                                  [ins.insertId, rows[0].id]);
    expect(Number(sent[0].n)).toBe(0);
    await db.query('DELETE FROM newsletters WHERE id = ?', [ins.insertId]);
});

// ─── Test 3 : soumission du formulaire d'abonnement pour un email déjà abonné ─
/**
 * Scénario: Une personne déjà abonnée en est informée
 *   Étant donné une adresse déjà abonnée à la newsletter
 *   Quand un visiteur demande un abonnement avec cette adresse
 *   Alors un avertissement s'affiche
 */
test('re-subscribe confirmed email returns already-subscribed message', async ({ page }) => {
    await page.goto('/index.php/newsletter_public/subscribe');
    await page.fill('input[name="first_name"]', 'PlaywrightTest');
    await page.fill('input[name="last_name"]',  'User');
    await page.fill('input[name="email"]',       TEST_EMAIL);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await expect(page.locator('.alert-warning')).toBeVisible();
});

// ─── Test 4 : désinscription via le token ─────────────────────────────────────
/**
 * Scénario: Se désabonner depuis le lien reçu
 *   Étant donné une personne abonnée à la newsletter
 *   Quand elle suit son lien de désinscription et confirme
 *   Alors un message confirme la désinscription
 *   Et elle n'est plus abonnée
 */
test('unsubscribe via token shows success', async ({ page }) => {
    await page.goto('/index.php/newsletter_public/unsubscribe/' + unsubToken);
    // Page de confirmation avec bouton
    await expect(page.locator('button[type="submit"]')).toBeVisible();
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await expect(page.locator('.alert-success')).toBeVisible();

    const [rows] = await db.query('SELECT unsubscribed_at FROM newsletter_subscribers WHERE email = ?', [TEST_EMAIL]);
    expect(rows[0].unsubscribed_at).not.toBeNull();
});

// ─── Test 5 : archive membres (connexion requise) ─────────────────────────────
/**
 * Scénario: Un membre consulte l'archive des newsletters
 *   Étant donné un membre connecté
 *   Quand il ouvre l'archive des newsletters
 *   Alors la page s'affiche
 */
test('member can access newsletter archive', async ({ page }) => {
    await login(page, MEMBER);
    await page.goto('/index.php/newsletter');
    await expect(page.locator('h3')).toContainText('Newsletters');
    // Pas d'erreur 500 ni redirection
    await expect(page).toHaveURL(/newsletter/);
});

// ─── Test 6 : accès admin (club-admin) ───────────────────────────────────────
/**
 * Scénario: L'administrateur du club gère les abonnés et les réglages de la newsletter
 *   Étant donné un administrateur du club
 *   Quand il ouvre la gestion de la newsletter
 *   Alors il voit la liste des abonnements, sans bouton de publication
 *   Et l'ancienne adresse des réglages de la newsletter le conduit à l'onglet Newsletter de la configuration
 *   Et il y trouve les réglages et les tests de la newsletter
 */
test('club-admin can access newsletter_admin', async ({ page }) => {
    await login(page, ADMIN);
    await page.goto('/index.php/newsletter_admin');
    await expect(page.locator('h3')).toContainText('Abonnement à la newsletter');
    await expect(page.locator('a:has-text("Publier une newsletter")')).toHaveCount(0);

    await page.goto('/index.php/newsletter_admin/configuration');
    await expect(page).toHaveURL(/parametres\/index\/newsletter/);
    await expect(page.locator('[data-param="newsletter_imap_host"]')).toBeVisible();
    await expect(page.locator('#parametres-save')).toBeVisible();
    await expect(page.locator('[data-link="newsletter_admin/test_imap"] a')).toBeVisible();
});

// ─── Test 7 : accès admin refusé à un simple membre ──────────────────────────
/**
 * Scénario: Un simple membre n'accède pas à l'administration de la newsletter
 *   Étant donné un membre sans responsabilité
 *   Quand il tente d'ouvrir l'administration de la newsletter
 *   Alors l'accès lui est refusé
 */
test('plain member cannot access newsletter_admin', async ({ page }) => {
    await login(page, MEMBER);
    const response = await page.goto('/index.php/newsletter_admin');
    // Doit être redirigé ou retourner 403
    const status = response ? response.status() : 0;
    const url = page.url();
    const isBlocked = status === 403 || !url.includes('newsletter_admin') || await page.locator('h3:has-text("Abonnement à la newsletter")').count() === 0;
    expect(isBlocked).toBe(true);
});
