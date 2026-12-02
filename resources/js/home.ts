// Home page: the hero loop and scene switch, the podium carousel, the rotating tip and the section reveals
// (home-motion.ts).

import { initHomeMotion } from './home-motion.ts';
import { pauseOnInteraction, prefersReducedMotion, Rotator } from './rotator';

type Theme = 'dark' | 'light';
type Themed = Record<Theme, string>;
interface Scene {
  key: string;
  name: string;
  base: Themed;
  wide: Themed;
  tall: Themed;
}
type Layout = 'wide' | 'tall';

// The hero shows a still (picture) and, unless motion is reduced, the matching loop over it: the 'tall' layout on
// phones, 'wide' behind the desktop copy, the smallest width that covers the box at the screen's pixel density,
// AV1 where the browser decodes it and H.264 otherwise. Files: config/site.php hero_widths.
// Each scene has a night loop for the dark theme and a day loop for the light one. Only the active theme's files are
// fetched (the blade sets the first still from the theme). Switching theme crossfades: the other theme's still goes
// under the playing loop, the loop fades out once that still is decoded, then the new loop fades in when it plays.
const hero = document.querySelector<HTMLElement>('[data-hero]');
if (hero) {
  const scenes = JSON.parse(hero.dataset.scenes ?? '[]') as Scene[];
  const widths = JSON.parse(hero.dataset.widths ?? '{}') as Record<Layout, number[]>;
  const version = hero.dataset.version ?? '';
  const img = hero.querySelector<HTMLImageElement>('[data-hero-img]')!;
  const tallSource = hero.querySelector<HTMLSourceElement>('[data-hero-tall]')!;
  const video = hero.querySelector<HTMLVideoElement>('[data-hero-video]')!;
  const name = hero.querySelector<HTMLElement>('[data-hero-name]');
  const next = hero.querySelector<HTMLButtonElement>('[data-hero-next]');
  const phone = matchMedia('(max-width: 860px)');
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const aspect: Record<Layout, number> = { wide: 2.4, tall: 1.3 };
  const theme = (): Theme => (document.documentElement.dataset.theme === 'light' ? 'light' : 'dark');
  let shown = theme();
  let index = Math.max(0, scenes.findIndex((scene) => img.currentSrc.startsWith(scene.base[shown] + '/') || img.src.startsWith(scene.base[shown] + '/')));

  const loopUrl = (scene: Scene): string => {
    const layout: Layout = phone.matches ? 'tall' : 'wide';
    const box = hero.querySelector<HTMLElement>('.home-hero__media')!.getBoundingClientRect();
    const need = Math.max(box.width, box.height * aspect[layout]) * devicePixelRatio;
    const sizes = widths[layout];
    const width = sizes.find((w) => w >= need * 0.9) ?? sizes[sizes.length - 1];
    const av1 = video.canPlayType(`video/webm; codecs="av01.0.${width > 2048 ? '12' : '08'}M.08"`) !== '';
    return `${scene.base[shown]}/${layout}-${width}.${av1 ? 'webm' : 'mp4'}${version}`;
  };
  const showStill = (): void => {
    const scene = scenes[index];
    tallSource.srcset = scene.tall[shown];
    img.srcset = scene.wide[shown];
    img.src = `${scene.base[shown]}/wide-${widths.wide[0]}.webp${version}`;
  };
  const play = (): void => {
    video.classList.remove('is-playing');
    if (reduceMotion.matches) {
      video.removeAttribute('src');
      video.load();
      return;
    }
    video.src = loopUrl(scenes[index]);
    video.play().catch(() => undefined);
  };
  video.addEventListener('playing', () => video.classList.add('is-playing'));
  // a WebM the browser claimed but cannot decode: fall back to the MP4 once
  video.addEventListener('error', () => {
    if (/\.webm(\?|$)/.test(video.src)) {
      video.src = video.src.replace(/\.webm(\?|$)/, '.mp4$1');
      video.play().catch(() => undefined);
    }
  });
  phone.addEventListener('change', play);
  reduceMotion.addEventListener('change', play);
  play();

  let switching = 0;
  window.addEventListener('arffornia:theme', () => {
    if (theme() === shown) return;
    shown = theme();
    const run = ++switching;
    showStill();
    img
      .decode()
      .catch(() => undefined)
      .then(() => {
        if (run !== switching) return;
        // the old loop fades out over the new still (the CSS opacity transition), then the new loop fades in
        video.classList.remove('is-playing');
        setTimeout(() => {
          if (run === switching) play();
        }, 400);
      });
  });

  next?.addEventListener('click', () => {
    index = (index + 1) % scenes.length;
    if (name) name.textContent = scenes[index].name;
    showStill();
    play();
  });
}

const podium = document.querySelector<HTMLElement>('[data-podium]');
const slides = podium ? [...podium.querySelectorAll<HTMLElement>('[data-podium-slide]')] : [];
if (podium && slides.length > 1) {
  const dots = [...podium.querySelectorAll<HTMLButtonElement>('[data-podium-dot]')];
  const title = podium.querySelector<HTMLElement>('[data-podium-title]')!;
  const carousel = new Rotator({
    count: slides.length,
    interval: 3500,
    autoplay: !prefersReducedMotion(),
    onShow: (current) => {
      slides.forEach((slide, i) => {
        slide.hidden = i !== current;
        slide.classList.toggle('is-on', i === current);
      });
      dots.forEach((dot, i) => {
        dot.classList.toggle('is-on', i === current);
        dot.setAttribute('aria-pressed', String(i === current));
      });
      title.textContent = slides[current].dataset.title ?? '';
      for (const link of podium.querySelectorAll<HTMLElement>('[data-podium-link]')) link.hidden = link.dataset.podiumLink !== slides[current].dataset.board;
    },
  });
  podium.querySelector('[data-podium-prev]')?.addEventListener('click', () => carousel.show(carousel.current - 1));
  podium.querySelector('[data-podium-next]')?.addEventListener('click', () => carousel.show(carousel.current + 1));
  dots.forEach((dot, i) => dot.addEventListener('click', () => carousel.show(i)));
  // Touch screens have no hover: this button is their way to stop the boards (WCAG 2.2.2).
  podium.querySelector('[data-podium-pause]')?.addEventListener('click', (event) => {
    const button = event.currentTarget as HTMLButtonElement;
    const paused = button.getAttribute('aria-pressed') !== 'true';
    button.setAttribute('aria-pressed', String(paused));
    if (paused) carousel.pause('user');
    else carousel.resume('user');
  });
  pauseOnInteraction(podium, carousel);
}

initHomeMotion(document.body);
