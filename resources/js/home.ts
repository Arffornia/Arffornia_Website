// Home page: the hero scene switch and the podium carousel.

interface Scene {
  key: string;
  name: string;
  src: string;
  still: string;
}

const hero = document.querySelector<HTMLElement>('[data-hero]');
const next = hero?.querySelector<HTMLButtonElement>('[data-hero-next]');
if (hero && next) {
  const scenes = JSON.parse(hero.dataset.scenes ?? '[]') as Scene[];
  const img = hero.querySelector<HTMLImageElement>('[data-hero-img]')!;
  const still = hero.querySelector<HTMLSourceElement>('[data-hero-still]')!;
  const name = hero.querySelector<HTMLElement>('[data-hero-name]')!;
  let index = Math.max(0, scenes.findIndex((scene) => img.getAttribute('src') === scene.src));
  next.addEventListener('click', () => {
    index = (index + 1) % scenes.length;
    const scene = scenes[index];
    still.srcset = scene.still;
    img.src = scene.src;
    name.textContent = scene.name;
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
