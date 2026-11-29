// Home page: the hero loop and scene switch, and the podium carousel.

interface Scene {
  key: string;
  name: string;
  base: string;
  wide: string;
  tall: string;
}
type Layout = 'wide' | 'tall';

// The hero shows a still (picture) and, unless motion is reduced, the matching loop over it: the 'tall' layout on
// phones, 'wide' behind the desktop copy, the smallest width that covers the box at the screen's pixel density,
// AV1 where the browser decodes it and H.264 otherwise. Files: config/site.php hero_widths.
const hero = document.querySelector<HTMLElement>('[data-hero]');
if (hero) {
  const scenes = JSON.parse(hero.dataset.scenes ?? '[]') as Scene[];
  const widths = JSON.parse(hero.dataset.widths ?? '{}') as Record<Layout, number[]>;
  const img = hero.querySelector<HTMLImageElement>('[data-hero-img]')!;
  const tallSource = hero.querySelector<HTMLSourceElement>('[data-hero-tall]')!;
  const video = hero.querySelector<HTMLVideoElement>('[data-hero-video]')!;
  const name = hero.querySelector<HTMLElement>('[data-hero-name]');
  const next = hero.querySelector<HTMLButtonElement>('[data-hero-next]');
  const phone = matchMedia('(max-width: 860px)');
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const aspect: Record<Layout, number> = { wide: 2.4, tall: 1.3 };
  let index = Math.max(0, scenes.findIndex((scene) => img.currentSrc.startsWith(scene.base + '/') || img.src.startsWith(scene.base + '/')));

  const loopUrl = (scene: Scene): string => {
    const layout: Layout = phone.matches ? 'tall' : 'wide';
    const box = hero.querySelector<HTMLElement>('.home-hero__media')!.getBoundingClientRect();
    const need = Math.max(box.width, box.height * aspect[layout]) * devicePixelRatio;
    const sizes = widths[layout];
    const width = sizes.find((w) => w >= need * 0.9) ?? sizes[sizes.length - 1];
    const av1 = video.canPlayType(`video/webm; codecs="av01.0.${width > 2048 ? '12' : '08'}M.08"`) !== '';
    return `${scene.base}/${layout}-${width}.${av1 ? 'webm' : 'mp4'}`;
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
    if (video.src.endsWith('.webm')) {
      video.src = video.src.replace(/\.webm$/, '.mp4');
      video.play().catch(() => undefined);
    }
  });
  phone.addEventListener('change', play);
  reduceMotion.addEventListener('change', play);
  play();

  next?.addEventListener('click', () => {
    index = (index + 1) % scenes.length;
    const scene = scenes[index];
    tallSource.srcset = scene.tall;
    img.srcset = scene.wide;
    img.src = `${scene.base}/wide-${widths.wide[0]}.webp`;
    if (name) name.textContent = scene.name;
    play();
  });
}

const podium = document.querySelector<HTMLElement>('[data-podium]');
const slides = podium ? [...podium.querySelectorAll<HTMLElement>('[data-podium-slide]')] : [];
if (podium && slides.length > 1) {
  const dots = [...podium.querySelectorAll<HTMLButtonElement>('[data-podium-dot]')];
  const title = podium.querySelector<HTMLElement>('[data-podium-title]')!;
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let current = 0;
  let timer: number | undefined;

  const show = (n: number): void => {
    current = (n + slides.length) % slides.length;
    slides.forEach((slide, i) => {
      slide.hidden = i !== current;
      slide.classList.toggle('is-on', i === current);
    });
    dots.forEach((dot, i) => {
      dot.classList.toggle('is-on', i === current);
      dot.setAttribute('aria-pressed', String(i === current));
    });
    title.textContent = slides[current].dataset.title ?? '';
  };
  const stop = (): void => window.clearInterval(timer);
  const start = (): void => {
    stop();
    if (!reduceMotion) timer = window.setInterval(() => show(current + 1), 6000);
  };

  podium.querySelector('[data-podium-prev]')?.addEventListener('click', () => { show(current - 1); start(); });
  podium.querySelector('[data-podium-next]')?.addEventListener('click', () => { show(current + 1); start(); });
  dots.forEach((dot, i) => dot.addEventListener('click', () => { show(i); start(); }));
  podium.addEventListener('mouseenter', stop);
  podium.addEventListener('mouseleave', start);
  podium.addEventListener('focusin', stop);
  start();
}
