import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// Serial on purpose: the outfit of E2E_Gold is shared state, so the journey puts back what it found (title chosen, no hat).
test('a player finds the wardrobe from the shop, chooses a hat with the keyboard and takes it off', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'user', 'fr');
  await page.goto('/shop');
  await page.getByRole('link', { name: 'Ma garde-robe' }).click();
  await expect(page).toHaveURL(/\/wardrobe$/);
  await expect(page.locator('[data-wardrobe-notice]')).toContainText('personne ne la voit');
  await proof(page, testInfo, 'wardrobe-fr', true);

  const hats = page.getByRole('region', { name: /^Chapeau/ });
  await expect(hats).toContainText('Rien de choisi');
  await hats.getByRole('button', { name: 'Choisir : Casque de chantier' }).press('Enter');

  await expect(hats).toContainText('Ton choix : Casque de chantier');
  await expect(hats).toBeFocused();
  await expect(hats).toBeInViewport();
  await expect(hats.getByRole('button', { name: /^Enlever/ })).toHaveCount(1);
  await expect(page.locator('.arf-toast')).toContainText('Il ne se voit pas encore en jeu.');
  await expect(page.getByRole('region', { name: /^Titre/ })).toContainText('Ton choix : Bricoleur');

  await page.keyboard.press('Tab');
  await expect(hats.getByRole('button').first()).toBeFocused();
  await hats.getByRole('button', { name: 'Enlever : Casque de chantier' }).press('Enter');

  await expect(hats).toContainText('Rien de choisi');
});

test('a player who owns nothing learns what cosmetics are and how to earn them', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/_e2e/login/E2E_Bronze');
  await page.goto('/wardrobe');

  await expect(page.locator('[data-wardrobe-empty]')).toContainText('You earn them by playing');
  await expect(page.getByRole('link', { name: 'See my Path' })).toHaveAttribute('href', /\/profile#profile-path-title$/);
  await page.getByRole('link', { name: 'See the shop' }).click();
  await expect(page).toHaveURL(/\/shop$/);
});
