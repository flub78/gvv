/**
 * Ouvre une page depuis le menu principal, comme un utilisateur : déplie les
 * menus qui contiennent l'entrée, puis clique dessus.
 */
async function ouvrirDepuisLeMenu(page, adresse) {
  const entree = page.locator(
    `nav a.dropdown-item[href$="/${adresse}"]`).first();
  // Menu, puis sous-menus éventuels, du plus large au plus précis
  const menus = entree.locator('xpath=ancestor::li[ul]/a');
  for (let i = 0, n = await menus.count(); i < n; i++) {
    await menus.nth(i).click();
  }
  await entree.click();
  await page.waitForLoadState('domcontentloaded');
}

module.exports = { ouvrirDepuisLeMenu };
