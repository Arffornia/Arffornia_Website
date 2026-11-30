import { expect, test, type Page } from '@playwright/test';
import { proof, signIn } from './proof';

// Site notifications (x-ui.toasts, resources/js/toasts.ts): flashed by the server or raised by scripts through
// window.arfToast. With E2E_PROOF_DIR set, the shots are kept for a human review.

type ToastInput = { type?: string; title?: string; message: string; icon?: string; duration?: number };

async function raise(page: Page, ...toasts: ToastInput[]): Promise<void> {
  await page.evaluate((list) => list.forEach((t) => (window as unknown as { arfToast: (o: unknown) => void }).arfToast(t)), toasts);
}

const stack = (page: Page) => page.locator('.arf-toasts__list > .arf-toast');

test('switching the language shows an info toast under the navbar, in the new language', async ({ page, baseURL }, testInfo) => {
  await page.context().addCookies([{ name: 'locale', value: 'fr', url: baseURL! }]);
  await page.goto('/news');

  await page.locator('.ui-lang button[value="en"]').filter({ visible: true }).first().click();

  const toast = stack(page).first();
  await expect(toast).toHaveClass(/arf-toast--info/);
  await expect(toast).toContainText('The site is now in English.');
  const nav = await page.locator('.ui-nav').boundingBox();
  const box = await toast.boundingBox();
  expect(box!.y).toBeGreaterThanOrEqual(nav!.y + nav!.height);
  await expect(page.locator('[data-arf-toasts-polite]')).toContainText('The site is now in English.');
  await proof(page, testInfo, 'toast-locale');
});

test('the stack shows three toasts, newest on top, and queues the rest', async ({ page }, testInfo) => {
  await page.goto('/');

  await raise(page, ...[1, 2, 3, 4, 5].map((n) => ({ type: 'info', message: `Message ${n}`, duration: 0 })));

  await expect(stack(page)).toHaveCount(3);
  await expect(stack(page).first()).toContainText('Message 3');
  await proof(page, testInfo, 'toast-stack');

  await stack(page).first().locator('.arf-toast__close').click();

  await expect(stack(page).first()).toContainText('Message 4');
  await expect(stack(page)).toHaveCount(3);
});

test('an identical message is counted instead of stacked twice', async ({ page }) => {
  await page.goto('/');

  await raise(page, { type: 'success', message: 'Saved' }, { type: 'success', message: 'Saved' });

  await expect(stack(page)).toHaveCount(1);
  await expect(stack(page).locator('.arf-toast__count')).toHaveText('×2');
});

test('a toast leaves by itself once its bar has run out', async ({ page }) => {
  await page.goto('/');

  await raise(page, { type: 'success', message: 'Quick one', duration: 600 });

  await expect(stack(page)).toHaveCount(1);
  await expect(stack(page)).toHaveCount(0, { timeout: 3000 });
});

test('hovering the stack pauses the countdown', async ({ page }) => {
  await page.goto('/');
  await raise(page, { type: 'info', message: 'Hold on', duration: 1200 });
  await stack(page).first().hover();

  await page.waitForTimeout(2000);

  await expect(stack(page)).toHaveCount(1);
  await page.mouse.move(5, 500);
  await expect(stack(page)).toHaveCount(0, { timeout: 4000 });
});

test('errors stay until closed and are announced assertively', async ({ page }) => {
  await page.goto('/');

  await raise(page, { type: 'error', message: 'Something broke' });

  const toast = stack(page).first();
  await expect(toast).toHaveClass(/is-sticky/);
  await expect(toast.locator('.arf-toast__bar')).toHaveCount(0);
  await expect(page.locator('[data-arf-toasts-assertive]')).toHaveText('Error. Something broke');
  await toast.locator('.arf-toast__close').click();
  await expect(stack(page)).toHaveCount(0);
});

test('F8 focuses the newest toast and Escape closes it', async ({ page }) => {
  await page.goto('/');
  await raise(page, { type: 'warning', message: 'First', duration: 0 }, { type: 'warning', message: 'Second', duration: 0 });
  await expect(stack(page)).toHaveCount(2);

  await page.keyboard.press('F8');
  await expect(stack(page).first()).toBeFocused();
  await page.keyboard.press('Escape');

  await expect(stack(page)).toHaveCount(1);
  await expect(stack(page).first()).toBeFocused();
});

test('a reward toast shows its icon and the dismissed toast slides out', async ({ page }, testInfo) => {
  await page.goto('/');

  await raise(page, { type: 'reward', title: 'Badge unlocked', message: 'First smelt', icon: 'trophy', duration: 0 });

  const toast = stack(page).first();
  await expect(toast.locator('.arf-toast__icon svg')).toBeVisible();
  await page.waitForTimeout(1700);
  await proof(toast, testInfo, 'toast-reward');
  await toast.locator('.arf-toast__close').click();
  await expect(toast).toHaveClass(/is-leaving/);
  expect(await toast.evaluate((el) => getComputedStyle(el).animationName)).toBe('arf-toast-out');
  await expect(stack(page)).toHaveCount(0);
});

test('with reduced motion the toasts only fade', async ({ browser }) => {
  const context = await browser.newContext({ reducedMotion: 'reduce' });
  const page = await context.newPage();
  await page.goto('/');

  await raise(page, { type: 'reward', message: 'Calm', duration: 0 });

  const toast = stack(page).first();
  await expect(toast).toBeVisible();
  expect(await toast.evaluate((el) => getComputedStyle(el).animationName)).toBe('arf-toast-fade');
  expect(await toast.evaluate((el) => getComputedStyle(el, '::before').content)).toBe('none');
  await context.close();
});

test('on a phone the stack sits at the bottom of the screen', async ({ browser }, testInfo) => {
  const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = await context.newPage();
  await page.goto('/');

  await raise(page, { type: 'success', message: 'Saved', duration: 0 }, { type: 'error', message: 'Refused' });

  await expect(stack(page)).toHaveCount(2);
  await expect(page.locator('.arf-toast.is-entering')).toHaveCount(0);
  const box = await stack(page).last().boundingBox();
  expect(box!.y + box!.height).toBeGreaterThan(844 - 40);
  expect(box!.width).toBeGreaterThan(390 - 30);
  await proof(page, testInfo, 'toast-phone');
  await context.close();
});

test('an admin form with errors shows an error toast', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/admin/news/create');

  await page.locator('form[action$="/admin/news"] button[type="submit"]').first().click();

  await expect(stack(page).first()).toHaveClass(/arf-toast--error/);
  await expect(stack(page).first()).toContainText('Some fields need fixing');
  await proof(page, testInfo, 'toast-admin-form-error');
});
