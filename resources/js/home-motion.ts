// Home page motion: the scroll reveals of each section ("S4 Mix", chosen on the motion mockups) and the count-up
// of the stat tiles that play the load entrance. The load entrance itself is CSS (public/css/pages/home-motion.css,
// `.motion-ok`) so it starts with the first paint.
//
// Rules: nothing is hidden by CSS, so the page reads the same without JavaScript. An element animates when it comes
// up from below; it is armed (shown in its first frame) just before it enters the screen and plays when its top
// reaches TRIGGER_LINE. Once it has gone back below the screen, past the arming margin, it plays again the next time
// it comes up: the margin keeps an element hovering at the bottom edge from replaying. A fast scroll, a jump or the
// End/Home keys finish everything at once. Reduced motion turns everything off. Only transform, opacity and
// clip-path move.

import { createScrollSpeed, parseCount, staggerDelay } from './home-motion-core.ts';

const TRIGGER_LINE = 0.78;
const SKIP_ABOVE = 0.4;
const FAST_HOLD_MS = 350;
const IDLE_MS = 200;
const STEP = 85;
const MAX_STAGGER = 300;
const SECTION_BUDGET = 1000;
const EASE = 'cubic-bezier(.16,1,.3,1)';
const EASE_BELT = 'cubic-bezier(.2,.9,.25,1)';
const ISO = (k: number): string => `translate(${-44 * k}px, ${25 * k}px)`;

type Role = 'tile' | 'head' | 'pillar' | 'tree' | 'fmod' | 'more' | 'post' | 'podium' | 'streaks' | 'hi';
const ROLES: [string, Role][] = [
  ['.home-stats > .ui-tile', 'tile'],
  ['.home-why > div:first-child', 'head'],
  ['.ui-sec .ui-sec-h', 'head'],
  ['.home-pillar', 'pillar'],
  ['.home-tree', 'tree'],
  ['.home-fmod', 'fmod'],
  ['.home-morelink', 'more'],
  ['.home-post', 'post'],
  ['.home-podium', 'podium'],
  ['.home-streaks', 'streaks'],
  ['.home-hi', 'hi'],
];
// Longest span of each role, so the stagger keeps a section within its budget.
const SPANS: Partial<Record<Role, number>> = { head: 820, podium: 760, streaks: 820 };

interface Armed {
  animations: Animation[];
  later: ((extraDelay: number) => void)[];
}

export function initHomeMotion(root: HTMLElement): void {
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
  if (reduceMotion.matches || !('animate' in Element.prototype)) return;
  const locale = document.documentElement.lang || 'en';

  const targets: HTMLElement[] = [];
  for (const [selector, role] of ROLES) {
    root.querySelectorAll<HTMLElement>(selector).forEach((el) => {
      el.dataset.motion = role;
      targets.push(el);
    });
  }
  targets.sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
  const order = new Map(targets.map((el, i) => [el, i]));
  const sectionOf = (el: HTMLElement): Element => el.closest('.ui-sec, .home-stats') ?? root;

  // ---------- primitives ----------
  let collecting: Armed | null = null;
  const running = new Set<Animation>();
  const counts = new Map<Element, () => void>();

  const play = (el: Element, keyframes: Keyframe[], duration: number, delay = 0, easing = EASE): void => {
    const animation = el.animate(keyframes, { duration, delay, easing, fill: 'backwards' });
    running.add(animation);
    const forget = (): void => { running.delete(animation); };
    animation.addEventListener('finish', forget);
    animation.addEventListener('cancel', forget);
    if (collecting) {
      animation.pause();
      collecting.animations.push(animation);
    }
  };
  const later = (fn: (extraDelay: number) => void): void => {
    if (collecting) collecting.later.push(fn);
    else fn(0);
  };
  const finalTexts = new WeakMap<Element, string>();
  const countUp = (el: Element | null, delay: number, duration: number): void => {
    if (!el) return;
    // Read once: a replayed reveal must not take a number caught mid-count for the final one.
    if (!finalTexts.has(el)) finalTexts.set(el, el.textContent ?? '');
    const finalText = finalTexts.get(el) ?? '';
    const count = parseCount(finalText, locale);
    if (!count) return;
    later((extra) => {
      counts.get(el)?.();
      const start = performance.now() + delay + extra;
      let frame = 0;
      const done = (): void => { cancelAnimationFrame(frame); el.textContent = finalText; counts.delete(el); };
      counts.set(el, done);
      el.textContent = count.format(0);
      const tick = (now: number): void => {
        const t = Math.min(1, Math.max(0, (now - start) / duration));
        el.textContent = count.format(Math.round(count.target * (1 - (1 - t) ** 3)));
        if (t < 1) frame = requestAnimationFrame(tick);
        else done();
      };
      frame = requestAnimationFrame(tick);
    });
  };
  const temporary = (node: Element, lifetime: number): void => {
    later((extra) => window.setTimeout(() => node.remove(), lifetime + extra));
  };

  // ---------- entrances ----------
  const beltIn = (el: Element, delay: number, duration = 590): number => {
    play(el, [{ transform: ISO(1), opacity: 0 }, { transform: 'translate(3px, -2px)', opacity: 1, offset: 0.8 }, { transform: 'none', opacity: 1 }], duration, delay, EASE_BELT);
    return duration;
  };
  const riseSoft = (el: Element, delay: number): number => {
    play(el, [{ transform: 'translateY(32px)', opacity: 0 }, { transform: 'none', opacity: 1 }], 500, delay);
    return 500;
  };
  const blockDrop = (el: Element, delay: number): number => {
    play(el, [
      { transform: 'translateY(-30px) scale(1.03)', opacity: 0 },
      { transform: 'translateY(3px) scale(.99)', opacity: 1, offset: 0.7 },
      { transform: 'none', opacity: 1 },
    ], 530, delay, 'cubic-bezier(.5,0,.6,1)');
    return 530;
  };
  const head = (el: Element, delay: number): number => {
    const parts = [...el.querySelectorAll(':scope > div > *, :scope > .ui-more, :scope > .ui-eyebrow, :scope > h2, :scope > p')];
    parts.forEach((part, i) => play(part, [{ transform: ISO(0.9), opacity: 0 }, { transform: 'none', opacity: 1 }], 560, delay + i * 85, EASE_BELT));
    return 560 + Math.max(0, parts.length - 1) * 85;
  };
  const unfold = (el: HTMLElement, delay: number): number => {
    const cut = `${parseFloat(getComputedStyle(el).getPropertyValue('--ui-cut')) || 12}px`;
    const corner = Array(4).fill(`${cut} 0`).concat(Array(4).fill(`0 ${cut}`)).join(', ');
    const open = [`${cut} 0`, `calc(100% - ${cut}) 0`, `100% ${cut}`, `100% calc(100% - ${cut})`, `calc(100% - ${cut}) 100%`, `${cut} 100%`, `0 calc(100% - ${cut})`, `0 ${cut}`].join(', ');
    play(el, [{ clipPath: `polygon(${corner})`, opacity: 0.2 }, { clipPath: `polygon(${open})`, opacity: 1 }], 590, delay, 'cubic-bezier(.6,0,.25,1)');
    return 590;
  };
  const tapeLine = (el: Element, delay: number): void => {
    const tape = document.createElement('span');
    tape.className = 'home-motion-tape';
    tape.setAttribute('aria-hidden', 'true');
    el.appendChild(tape);
    play(tape, [{ transform: 'scaleX(0)', opacity: 1 }, { transform: 'scaleX(1)', opacity: 1, offset: 0.6 }, { transform: 'scaleX(1)', opacity: 0 }], 630, delay, 'cubic-bezier(.5,0,.2,1)');
    temporary(tape, delay + 680);
  };
  const bars = (el: Element, delay: number): void => {
    const list = el.querySelectorAll('.ui-bar > i');
    const step = Math.min(85, 200 / Math.max(1, list.length - 1));
    list.forEach((bar, i) => play(bar, [{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], 480, delay + 140 + i * step));
  };
  const podiumStack = (el: Element, delay: number): void => {
    const slide = el.querySelector('[data-podium-slide]:not([hidden])') ?? el;
    slide.querySelectorAll('.home-pl').forEach((pl, t) => {
      const blocks = [...pl.querySelectorAll<HTMLElement>('.home-pl__block')]
        .sort((a, b) => parseFloat(getComputedStyle(a).bottom) - parseFloat(getComputedStyle(b).bottom));
      blocks.forEach((block, i) => {
        play(block, [
          { transform: 'translateY(-70px)', opacity: 0 },
          { transform: 'translateY(4px)', opacity: 1, offset: 0.75 },
          { transform: 'none', opacity: 1 },
        ], 310, delay + t * 40 + i * 100, 'cubic-bezier(.55,0,.75,1)');
      });
      const skinDelay = delay + Math.min(t * 40 + blocks.length * 100 + 85, 405);
      const skin = pl.querySelector('.home-pl__skin');
      if (skin) play(skin, [{ transform: 'translateY(-22px)', opacity: 0 }, { transform: 'none', opacity: 1 }], 220, skinDelay, 'cubic-bezier(.3,1.4,.5,1)');
      const plate = pl.querySelector('.home-pl__plate');
      if (plate) play(plate, [{ transform: 'translateY(10px)', opacity: 0 }, { transform: 'none', opacity: 1 }], 310, delay + 85 + t * 40);
    });
  };

  const ENTRANCES: Record<Role, (el: HTMLElement, delay: number) => number> = {
    head,
    pillar: blockDrop,
    fmod: (el, d) => beltIn(el, d, 530),
    more: riseSoft,
    tile: (el, d) => { countUp(el.querySelector('.ui-tile__value'), d + 110, 630); return beltIn(el, d); },
    tree: (el, d) => { el.querySelectorAll('.home-tree__counts b').forEach((b) => countUp(b, d + 140, 630)); return beltIn(el, d); },
    post: (el, d) => {
      riseSoft(el, d);
      const image = el.querySelector('.home-post__img');
      if (image) play(image, [{ transform: 'scale(1.12)' }, { transform: 'none' }], 630, d, 'cubic-bezier(.2,.6,.2,1)');
      const body = el.querySelector('.home-post__body');
      if (body) play(body, [{ transform: ISO(0.7), opacity: 0 }, { transform: 'none', opacity: 1 }], 500, d + 125, EASE_BELT);
      return 630;
    },
    podium: (el, d) => { riseSoft(el, d); podiumStack(el, d + 125); return 760; },
    streaks: (el, d) => { bars(el, d); return riseSoft(el, d); },
    hi: (el, d) => { tapeLine(el, d); return unfold(el, d); },
  };

  // ---------- arm, play, skip ----------
  const seen = new WeakSet<Element>();
  const armed = new Map<HTMLElement, Armed>();
  const speed = createScrollSpeed();
  let fastUntil = 0;
  let idleTimer = 0;
  const isFast = (): boolean => performance.now() < fastUntil;

  const arm = (el: HTMLElement): void => {
    collecting = { animations: [], later: [] };
    try { ENTRANCES[el.dataset.motion as Role](el, 0); } finally { armed.set(el, collecting); collecting = null; }
  };
  const showNow = (el: HTMLElement): void => {
    seen.add(el);
    const entry = armed.get(el);
    armed.delete(el);
    entry?.animations.forEach((a) => a.finish());
    el.querySelectorAll('.home-motion-tape').forEach((n) => n.remove());
  };
  // Gone below the screen: settle whatever it still plays, so the next entrance starts from a clean state.
  const rewind = (el: HTMLElement): void => {
    seen.delete(el);
    running.forEach((a) => {
      const target = (a.effect as KeyframeEffect | null)?.target;
      if (target && el.contains(target)) a.finish();
    });
    counts.forEach((done, node) => { if (el.contains(node)) done(); });
    el.querySelectorAll('.home-motion-tape').forEach((n) => n.remove());
    playObserver.observe(el);
  };
  const finishAll = (): void => {
    [...armed.keys()].forEach(showNow);
    running.forEach((a) => a.finish());
    [...counts.values()].forEach((done) => done());
    root.querySelectorAll('.home-motion-tape').forEach((n) => n.remove());
  };

  const armObserver = new IntersectionObserver((entries) => {
    for (const entry of entries) {
      const el = entry.target as HTMLElement;
      if (!entry.isIntersecting) {
        if (seen.has(el) && entry.boundingClientRect.top >= innerHeight) rewind(el);
        continue;
      }
      if (seen.has(el) || armed.has(el)) continue;
      // Arm only what is still below the screen: something already visible is never hidden again.
      if (isFast() || entry.boundingClientRect.top < innerHeight) {
        seen.add(el);
        playObserver.unobserve(el);
        continue;
      }
      arm(el);
      visibleObserver.observe(el);
    }
  }, { rootMargin: '0px 0px 15% 0px' });

  const trigger = (list: HTMLElement[]): void => {
    list.sort((a, b) => (order.get(a) ?? 0) - (order.get(b) ?? 0));
    const skip = (el: HTMLElement): boolean => isFast() || el.getBoundingClientRect().top < innerHeight * SKIP_ABOVE;
    const sizes = new Map<Element, number>();
    list.filter((el) => armed.has(el) && !skip(el)).forEach((el) => sizes.set(sectionOf(el), (sizes.get(sectionOf(el)) ?? 0) + 1));
    const positions = new Map<Element, number>();
    for (const el of list) {
      seen.add(el);
      playObserver.unobserve(el);
      visibleObserver.unobserve(el);
      const entry = armed.get(el);
      if (!entry) continue;
      // Already high on the screen (passed quickly): show it rather than animate behind the reader.
      if (skip(el)) { showNow(el); continue; }
      armed.delete(el);
      const section = sectionOf(el);
      const n = positions.get(section) ?? 0;
      positions.set(section, n + 1);
      const delay = staggerDelay(n, sizes.get(section) ?? 1, STEP, MAX_STAGGER, SECTION_BUDGET, SPANS[el.dataset.motion as Role] ?? 650);
      for (const animation of entry.animations) {
        animation.effect?.updateTiming({ delay: Number(animation.effect.getTiming().delay ?? 0) + delay });
        animation.play();
      }
      entry.later.forEach((fn) => fn(delay));
    }
  };
  const playObserver = new IntersectionObserver((entries) => {
    trigger(entries.filter((e) => e.isIntersecting && !seen.has(e.target)).map((e) => e.target as HTMLElement));
  }, { rootMargin: `0px 0px -${Math.round((1 - TRIGGER_LINE) * 100)}% 0px` });

  // When scrolling stops, whatever is armed on screen plays: nothing waits below the trigger line at rest.
  const onIdle = (): void => {
    trigger([...armed.keys()].filter((el) => el.getBoundingClientRect().top < innerHeight));
  };
  const scheduleIdle = (): void => {
    clearTimeout(idleTimer);
    idleTimer = window.setTimeout(onIdle, IDLE_MS);
  };
  // An armed element can also come on screen without a scroll (resize, a font or an image changing the layout):
  // the same idle check then plays it.
  const visibleObserver = new IntersectionObserver((entries) => {
    if (entries.some((e) => e.isIntersecting && armed.has(e.target as HTMLElement))) scheduleIdle();
  });
  addEventListener('resize', scheduleIdle, { passive: true });
  reduceMotion.addEventListener('change', () => {
    if (!reduceMotion.matches) return;
    finishAll();
    armObserver.disconnect();
    playObserver.disconnect();
    visibleObserver.disconnect();
  });

  addEventListener('scroll', () => {
    if (speed.sample(performance.now(), scrollY, innerHeight)) {
      if (!isFast()) finishAll();
      fastUntil = performance.now() + FAST_HOLD_MS;
    }
    scheduleIdle();
  }, { passive: true });
  addEventListener('keydown', (e) => {
    if (e.key === 'End' || e.key === 'Home') {
      fastUntil = performance.now() + FAST_HOLD_MS + 400;
      finishAll();
    }
  });

  // Elements already on screen stay still; the stat tiles that played the CSS load entrance only count up,
  // and only if the page has just been drawn (a late script must not reset numbers the reader already saw).
  speed.reset(scrollY);
  const fresh = scrollY < 10 && performance.now() < 1500;
  for (const el of targets) {
    armObserver.observe(el);
    if (el.getBoundingClientRect().top < innerHeight) {
      seen.add(el);
      if (fresh && el.dataset.motion === 'tile' && document.documentElement.classList.contains('motion-ok') && matchMedia('(min-width: 861px)').matches) {
        countUp(el.querySelector('.ui-tile__value'), 0, 300);
      }
      continue;
    }
    playObserver.observe(el);
  }
}
