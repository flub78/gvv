const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

const STOP_WORDS = new Set([
    'BALANCE', 'COMPTES', 'COMPTE', 'SECTION', 'GENERAL', 'GENERALE', 'TOUS',
    'DEBITEURS', 'CREDITEURS', 'SOLDE', 'SOLDES', 'ZERO', 'FILTRE', 'RECHERCHER',
    'CREER', 'TOUT', 'DEVELOPPER', 'REDUIRE', 'EXCEL', 'PDF', 'DATE',
    'ASSOCIATIF', 'DEBITEUR', 'CREDITEUR', 'RESULTAT', 'PAR', 'SECTIONS'
]);

async function loginAndOpenBalance(page) {
    // Section Général quand le club l'a, sinon celle proposée
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login('testadmin', 'password', '4');

    await page.goto('/index.php/comptes/balance');
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(1500);

    const balanceAccordion = page.locator('#balanceAccordion');
    await balanceAccordion.scrollIntoViewIfNeeded();
    await page.waitForTimeout(500);
}

async function getVisibleAccordionTexts(page) {
    return page.evaluate(() => {
        const items = Array.from(document.querySelectorAll('#balanceAccordion .accordion-item'));
        return items
            .filter((item) => window.getComputedStyle(item).display !== 'none')
            .map((item) => (item.textContent || '').replace(/\s+/g, ' ').trim())
            .filter(Boolean);
    });
}

async function getVisibleUserWordsFrom411(page) {
    const itemTexts = await page.evaluate(() => {
        const items = Array.from(document.querySelectorAll('#balanceAccordion .accordion-item'));
        const visibleItems = items.filter((item) => window.getComputedStyle(item).display !== 'none');

        return visibleItems
            .map((item) => item.textContent || '')
            .map((text) => text.replace(/\s+/g, ' ').trim())
            .filter((text) => text.includes('(411)'));
    });

    const words = [];
    for (const text of itemTexts) {
        const normalized = text
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toUpperCase();

        const chunks = normalized.split('(411)').slice(1);
        for (const chunk of chunks) {
            const tokens = (chunk.match(/[A-Z]{3,}/g) || []).filter((w) => !STOP_WORDS.has(w));
            if (tokens.length > 0) {
                words.push(tokens[0]);
            }
        }
    }

    return words;
}

function extractWords(text) {
    return text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toUpperCase()
        .match(/[A-Z]{3,}/g) || [];
}

function buildDynamicSearchTerms(words, maxTerms = 2) {
    const terms = [];
    for (const word of words) {
        if (!word || word.length < 3) continue;
        const term = word.slice(0, 3);
        if (term.length < 3) continue;
        if (!terms.some((t) => t.term === term)) {
            terms.push({ term, expectedWord: word });
        }
        if (terms.length >= maxTerms) break;
    }

    return terms;
}

/**
 * Test to verify that balance search works correctly
 * Uses terms extracted from the currently displayed balance data
 * so it remains valid with the active database state.
 */
test.describe('Balance Search Bug Fix', () => {
    test('should filter balance using users from current database', async ({ page }) => {
        await loginAndOpenBalance(page);

        const searchInput = page.locator('#accordion-search');
        await expect(searchInput).toBeVisible({ timeout: 10000 });

        const expandAllButton = page.getByRole('button', { name: /Tout développer/i });
        if (await expandAllButton.count() > 0) {
            await expandAllButton.first().click();
            await page.waitForTimeout(1200);
        }

        const initialTexts = await getVisibleAccordionTexts(page);
        expect(initialTexts.length).toBeGreaterThan(0);

        const userWords = await getVisibleUserWordsFrom411(page);
        const dynamicTerms = buildDynamicSearchTerms(userWords, 2);
        expect(dynamicTerms.length).toBeGreaterThan(0);

        let validatedTerms = 0;

        for (const { term, expectedWord } of dynamicTerms) {
            await searchInput.fill(term);
            await searchInput.dispatchEvent('input');
            await searchInput.dispatchEvent('keyup');
            await page.waitForTimeout(1200);

            const filteredTexts = await getVisibleAccordionTexts(page);

            console.log(`Term "${term}" (from "${expectedWord}") -> ${filteredTexts.length} visible items (initial: ${initialTexts.length})`);

            // Verify search filtered the results (fewer items than the full list)
            // and that at least some items are still visible (search is not broken)
            if (filteredTexts.length > 0 && filteredTexts.length < initialTexts.length) {
                validatedTerms++;
            }
        }

        expect(validatedTerms).toBeGreaterThan(0);
    });

    test('should clear search results when input is empty', async ({ page }) => {
        await loginAndOpenBalance(page);

        const searchInput = page.locator('#accordion-search');
        await expect(searchInput).toBeVisible();

        // First count all items before search
        const accordionItems = page.locator('#balanceAccordion .accordion-item');
        const allItems = await accordionItems.evaluateAll(items => items.length);

        console.log(`Total accordion items: ${allItems}`);

        // Search for something specific
        await searchInput.fill('PEI');
        await page.waitForTimeout(1000);

        const filteredItems = await accordionItems.evaluateAll(items => 
            items.filter(item => item.style.display !== 'none').length
        );

        console.log(`Items after PEI search: ${filteredItems}`);

        // Clear the search
        await searchInput.fill('');
        await page.waitForTimeout(1000);

        const itemsAfterClear = await accordionItems.evaluateAll(items => 
            items.filter(item => item.style.display !== 'none').length
        );

        console.log(`Items after clearing search: ${itemsAfterClear}`);

        // Should show all items again
        expect(itemsAfterClear).toBe(allItems);

        console.log('✓ Search clear test completed');
    });

    /**
     * @feature Comptabilité
     * Scénario: La recherche dans la balance ouvre le groupe du compte trouvé, puis le referme
     *   Étant donné la balance des comptes, dont des groupes sont fermés
     *   Quand on recherche le nom d'un compte rangé dans un groupe fermé
     *   Alors ce groupe s'ouvre et ne montre que les comptes correspondants
     *   Et les groupes sans compte correspondant sont masqués
     *   Quand on efface la recherche
     *   Alors tous les groupes réapparaissent, ouverts ou fermés comme avant la recherche
     */
    test('should open the group of a found account and restore groups afterwards', async ({ page }) => {
        await loginAndOpenBalance(page);

        // Comptes de chaque groupe, et groupes ouverts
        const lireGroupes = () => page.evaluate(() =>
            Array.from(document.querySelectorAll('#balanceAccordion .accordion-item')).map((item) => ({
                titre: item.querySelector('.accordion-button').textContent.toLowerCase(),
                ouvert: item.querySelector('.accordion-collapse').classList.contains('show'),
                visible: window.getComputedStyle(item).display !== 'none',
                comptes: Array.from(item.querySelectorAll('.accordion-body table tbody tr'))
                    .filter((tr) => window.getComputedStyle(tr).display !== 'none')
                    .map((tr) => tr.textContent.replace(/\s+/g, ' ').trim().toLowerCase())
                    // Ligne ajoutée au bas du groupe pendant une recherche
                    .filter((texte) => !texte.startsWith('total')),
            })));

        // Un compte d'un groupe fermé d'au moins deux comptes, dont un mot
        // ne figure ni dans un titre de groupe, ni dans un autre compte
        const avant = await lireGroupes();
        const tous = avant.flatMap((g) => g.comptes);
        let cible = null;
        avant.forEach((groupe, i) => {
            if (cible || groupe.ouvert || groupe.comptes.length < 2) return;
            for (const compte of groupe.comptes) {
                const mot = (compte.match(/[a-z]{5,}/g) || []).find((m) =>
                    tous.filter((c) => c.includes(m)).length === 1
                    && !avant.some((g) => g.titre.includes(m)));
                if (mot) { cible = { i, mot }; return; }
            }
        });
        expect(cible, 'un compte reconnaissable dans un groupe fermé').not.toBeNull();

        const searchInput = page.locator('#accordion-search');
        await searchInput.fill(cible.mot);
        await expect.poll(async () => (await lireGroupes())[cible.i].comptes.length).toBe(1);
        const pendant = await lireGroupes();
        expect(pendant[cible.i].ouvert).toBe(true);
        expect(pendant[cible.i].comptes[0]).toContain(cible.mot);
        expect(pendant.filter((g) => g.visible).length).toBe(1);

        await searchInput.fill('');
        await expect.poll(async () => (await lireGroupes()).map(
            ({ ouvert, visible, comptes }) => ({ ouvert, visible, n: comptes.length }))
        ).toEqual(avant.map((g) => ({ ouvert: g.ouvert, visible: true, n: g.comptes.length })));
    });
});
