import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { proof } from './proof';

// In a tutorial plot (spec 023) the in-game viewer shows the plot's own progression: the team may have done the goal
// already, or need other quantities in its world, and the step must still be possible.

const demo = JSON.parse(readFileSync(new URL('../../public/progression-fixture/state-demo.json', import.meta.url), 'utf8')) as { done: string[]; open_stage: number };
const goal = demo.done[0];

type Tour = { target: string | null; delivered: string[]; goals: { key: string; deliver: { item: string; count: number }[]; unlocks: string[] }[]; names?: Record<string, string> };
const tour: Tour = { target: null, delivered: [], goals: [{ key: goal, deliver: [{ item: 'create:andesite_alloy', count: 8 }], unlocks: ['create:hand_crank'] }] };

async function stubGame(page: Page, answer: Tour | null | 'unknown request') {
  await page.route('**/api/embed/progression/state', (route) =>
    route.fulfill({ json: { open_stage: demo.open_stage, target: null, player: { name: 'Alex' }, completed: demo.done.map((key) => ({ key })), stages: [] } }),
  );
  await page.addInitScript(
    ([initial, card]) => {
      const w = window as unknown as Record<string, unknown>;
      let current = initial as Tour | null | 'unknown request';
      w.__leaveTour = () => { current = null; };
      w.arfforniaQuery = (q: { request: string; onSuccess: (r: string) => void; onFailure: (c: number, m: string) => void }) => {
        const request = JSON.parse(q.request) as { type: string; milestone?: string };
        if (request.type === 'session') q.onSuccess(JSON.stringify({ token: 'pe1.test.token', expires_at: Date.now() / 1000 + 900 }));
        else if (request.type === 'highlight') q.onSuccess(JSON.stringify({ milestone: card }));
        else if (request.type === 'tour' && current !== 'unknown request') q.onSuccess(JSON.stringify({ tour: current }));
        else if (request.type === 'target' && current && current !== 'unknown request') {
          current.target = request.milestone ?? null;
          q.onSuccess('{"ok":true}');
        } else q.onFailure(400, 'unknown request');
        return 1;
      };
    },
    [answer, goal] as const,
  );
}

async function openGoal(page: Page) {
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator(`.arf-pg__node[data-key="${goal}"]`)).toHaveClass(/is-mark-tutorial/);
  await page.locator(`.arf-pg__node[data-key="${goal}"]`).click();
}

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
});

test("the tour's items carry the names the game sends", async ({ page }) => {
  await stubGame(page, { ...tour, names: { 'create:andesite_alloy': "Alliage d'andésite du jeu" } });

  await openGoal(page);

  await expect(page.locator('.arf-pg__panel')).toContainText("Alliage d'andésite du jeu");
});

test('a goal the team has done can be targeted in the tour, with the quantities of the tour', async ({ page }, testInfo) => {
  await stubGame(page, tour);
  await openGoal(page);

  const button = page.locator('.embed-target');
  await expect(button).toHaveText('Target this milestone');
  await expect(page.locator('.arf-pg__panel')).toContainText('8');
  await proof(page, testInfo, 'embed-tour');
  await button.click();

  await expect(button).toHaveText('Goal set. Press Esc to go back');
  await expect(button).toBeDisabled();
});

async function leaveTour(page: Page) {
  await page.evaluate(() => {
    (window as unknown as { __leaveTour: () => void }).__leaveTour();
    window.dispatchEvent(new Event('arffornia:shown'));
  });
}

test("the team's own progress is back when the graph opens after the tour", async ({ page }) => {
  await stubGame(page, tour);
  await openGoal(page);

  await leaveTour(page);

  await expect(page.locator('.embed-target')).toHaveText('Already done');
});

test('the progress of the tour does not stay on screen after it when the real one cannot be read', async ({ page }) => {
  await stubGame(page, tour);
  await openGoal(page);
  await page.route('**/api/embed/progression/state', (route) => route.fulfill({ status: 503, json: {} }));

  await leaveTour(page);

  await expect(page.locator('.embed-target')).toHaveCount(0);
  await expect(page.locator('.arf-pg__panel')).not.toContainText('Hand Crank');
});

for (const [name, answer] of [
  ['out of the tour', null],
  ['with a mod that does not know the request', 'unknown request'],
] as const) {
  test(`the team's own progress shows ${name}`, async ({ page }) => {
    await stubGame(page, answer);
    await openGoal(page);

    await expect(page.locator('.embed-target')).toHaveText('Already done');
  });
}
