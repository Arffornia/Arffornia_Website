import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// Database text in the visitor's locale (Arffornia_Website#100); E2ESeeder writes the news and the item in both.
const text = {
  en: { news: 'E2E news title', item: 'E2E Team cake' },
  fr: { news: "Titre de l'actualité E2E", item: 'Gâteau d’équipe E2E' },
} as const;

for (const locale of ['en', 'fr'] as const) {
  const other = locale === 'en' ? 'fr' : 'en';

  test(`news is shown in ${locale}`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'guest', locale);
    await page.goto('/news');

    await expect(page.getByText(text[locale].news)).toBeVisible();
    await expect(page.getByText(text[other].news)).toHaveCount(0);
    await proof(page, testInfo, `news-${locale}`, true);
  });

  test(`shop items are shown in ${locale}`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'guest', locale);
    await page.goto('/shop');

    await expect(page.locator('.item-title', { hasText: text[locale].item }).first()).toBeVisible();
    await expect(page.getByText(text[other].item)).toHaveCount(0);
    // The details panel reads /api/shop/item/{id}, which takes the locale from the site cookie.
    await page.locator('.shop-item').first().click();
    await expect(page.locator('#details-name')).toHaveText(text[locale].item);
    await expect(page.locator('#details-description')).toHaveText(locale === 'fr' ? 'Un gâteau à partager' : 'A cake to share');
    await proof(page, testInfo, `shop-${locale}`, true);
  });

  test(`admin news form shows both languages side by side (${locale} UI)`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'admin', locale);
    await page.goto('/admin/news');
    await page.getByRole('link', { name: locale === 'fr' ? 'Modifier' : 'Edit', exact: true }).first().click();

    await expect(page.locator('#title')).toHaveValue(text.en.news);
    await expect(page.locator('#title_fr')).toHaveValue(text.fr.news);
    await proof(page, testInfo, `admin-news-form-${locale}`, true);
  });
}
