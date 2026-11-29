// Adapts the CSS 3D players (x-ui.mc-player) to their skin once the texture has loaded: old 64x32 skins have no
// left limbs or outer layer, slim skins have three-pixel arms, and an old skin whose hat area is fully opaque has
// no hat (the game ignores it, it is usually painted black).

export interface SkinTraits {
  legacy: boolean;
  slim: boolean;
  hat: boolean;
}

type Alpha = (x: number, y: number) => number;

// Steve, for a texture that cannot load (minotar answers 404 for an unknown name).
const FALLBACK = 'https://minotar.net/skin/MHF_Steve';

export function skinTraits(width: number, height: number, alpha: Alpha): SkinTraits {
  const legacy = height * 2 === width;
  const scale = width / 64;
  const at: Alpha = (x, y) => alpha(Math.floor(x * scale), Math.floor(y * scale));
  let hat = true;
  if (legacy) {
    hat = false;
    for (let y = 0; y < 16 && !hat; y++) for (let x = 32; x < 64 && !hat; x++) if (at(x, y) < 128) hat = true;
  }
  const slim = !legacy && at(54, 20) === 0 && at(55, 31) === 0;
  return { legacy, slim, hat };
}

function readTraits(url: string): Promise<SkinTraits | null> {
  return new Promise((resolve) => {
    const image = new Image();
    image.crossOrigin = 'anonymous';
    image.onload = () => {
      try {
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        const context = canvas.getContext('2d', { willReadFrequently: true })!;
        context.drawImage(image, 0, 0);
        const { data } = context.getImageData(0, 0, canvas.width, canvas.height);
        resolve(skinTraits(canvas.width, canvas.height, (x, y) => data[(y * canvas.width + x) * 4 + 3]));
      } catch {
        resolve({ legacy: image.naturalHeight * 2 === image.naturalWidth, slim: false, hat: true });
      }
    };
    image.onerror = () => resolve(null);
    image.src = url;
  });
}

export function adaptPlayers(root: ParentNode = document): void {
  const byUrl = new Map<string, HTMLElement[]>();
  root.querySelectorAll<HTMLElement>('[data-mc-skin]').forEach((element) => {
    const url = element.dataset.mcSkin!;
    byUrl.set(url, [...(byUrl.get(url) ?? []), element]);
  });
  byUrl.forEach(async (elements, url) => {
    const traits = await readTraits(url);
    for (const element of elements) {
      if (!traits) {
        element.style.setProperty('--skin', `url('${FALLBACK}')`);
        continue;
      }
      element.classList.toggle('is-legacy', traits.legacy);
      element.classList.toggle('is-slim', traits.slim);
      element.classList.toggle('is-nohat', !traits.hat);
    }
  });
}

if (typeof document !== 'undefined') adaptPlayers();
