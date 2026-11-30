// Site notifications: one stack fed by the flashed toasts (x-ui.toasts) and by scripts, through
// window.arfToast({ type, title, message, icon }) or a `arf:toast` CustomEvent with the same detail.

export type ToastType = 'success' | 'info' | 'warning' | 'error' | 'reward';

export interface ToastOptions {
  type?: ToastType;
  title?: string;
  message: string;
  /** A pixel icon rendered by x-ui.toasts (star, trophy, vkey...) or an image URL. */
  icon?: string;
  /** Milliseconds before it leaves; 0 keeps it until dismissed. Errors always stay. */
  duration?: number;
}

interface Labels {
  types: Record<ToastType, string>;
  close: string;
}

interface Entry {
  key: string;
  options: Required<Pick<ToastOptions, 'type' | 'message'>> & ToastOptions;
  count: number;
  el?: HTMLLIElement;
}

const TYPES: ToastType[] = ['success', 'info', 'warning', 'error', 'reward'];
const DURATIONS: Record<ToastType, number> = { success: 5000, info: 6000, warning: 8000, error: 0, reward: 8000 };
const PHONE = matchMedia('(max-width: 640px)');
const REDUCED = matchMedia('(prefers-reduced-motion: reduce)');

class ToastStack {
  private readonly root: HTMLElement;
  private readonly list: HTMLOListElement;
  private readonly template: HTMLTemplateElement;
  private readonly labels: Labels;
  private readonly typeIcons: Record<ToastType, string>;
  private visible: Entry[] = [];
  private queue: Entry[] = [];
  private returnFocus: HTMLElement | null = null;

  constructor(root: HTMLElement) {
    this.root = root;
    this.list = root.querySelector('.arf-toasts__list') as HTMLOListElement;
    this.template = root.querySelector('[data-arf-toast-template]') as HTMLTemplateElement;
    this.labels = JSON.parse(root.dataset.labels ?? '{}') as Labels;
    this.typeIcons = JSON.parse(root.dataset.typeIcons ?? '{}') as Record<ToastType, string>;

    document.addEventListener('visibilitychange', () => root.toggleAttribute('data-paused', document.hidden));
    document.addEventListener('keydown', (event) => {
      if (event.key !== 'F8' || this.visible.length === 0) return;
      event.preventDefault();
      if (!root.contains(document.activeElement)) this.returnFocus = document.activeElement as HTMLElement | null;
      this.visible[0].el?.focus();
    });
    this.list.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      const entry = this.visible.find((e) => e.el?.contains(event.target as Node));
      if (entry) this.dismiss(entry, true);
    });
  }

  show(input: ToastOptions): void {
    const type = TYPES.includes(input.type as ToastType) ? (input.type as ToastType) : 'info';
    const message = String(input.message ?? '').trim();
    if (message === '') return;
    const options = { ...input, type, message };
    const key = [type, options.title ?? '', message].join('\u0000');

    const same = this.visible.find((e) => e.key === key) ?? this.queue.find((e) => e.key === key);
    if (same) {
      same.count += 1;
      if (same.el) this.bump(same);
      return;
    }

    const entry: Entry = { key, options, count: 1 };
    if (this.visible.length >= this.max()) this.queue.push(entry);
    else this.mount(entry);
  }

  private max(): number {
    return PHONE.matches ? 2 : 3;
  }

  private mount(entry: Entry): void {
    const el = this.render(entry);
    entry.el = el;
    this.visible.unshift(entry);
    this.flip(() => this.list.prepend(el));
    this.announce(entry);
  }

  private render(entry: Entry): HTMLLIElement {
    const { type, title, message, icon } = entry.options;
    const el = (this.template.content.firstElementChild as HTMLLIElement).cloneNode(true) as HTMLLIElement;
    el.classList.add(`arf-toast--${type}`, 'is-entering');
    el.dataset.type = type;
    el.setAttribute('aria-label', [this.labels.types?.[type], title, message].filter(Boolean).join(' · '));

    (el.querySelector('[data-arf-toast-type]') as HTMLElement).textContent = this.labels.types?.[type] ?? type;
    const titleEl = el.querySelector('.arf-toast__title') as HTMLElement;
    if (title) {
      titleEl.textContent = title;
      titleEl.hidden = false;
    }
    (el.querySelector('.arf-toast__message') as HTMLElement).textContent = message;
    el.querySelector('.arf-toast__icon')?.append(this.icon(icon ?? this.typeIcons[type]));

    const close = el.querySelector('.arf-toast__close') as HTMLButtonElement;
    close.setAttribute('aria-label', this.labels.close ?? 'Close');
    close.title = this.labels.close ?? 'Close';
    close.addEventListener('click', () => this.dismiss(entry, el.contains(document.activeElement)));

    const duration = type === 'error' ? 0 : entry.options.duration ?? DURATIONS[type];
    const bar = el.querySelector('.arf-toast__bar') as HTMLElement;
    if (duration > 0) {
      el.style.setProperty('--arf-toast-duration', `${duration}ms`);
      bar.addEventListener('animationend', () => this.dismiss(entry, false));
    } else {
      el.classList.add('is-sticky');
      bar.remove();
    }
    el.addEventListener('animationend', (event) => {
      if (event.target !== el || el.classList.contains('is-leaving')) return;
      if (el.getAnimations().every((a) => a.playState === 'finished')) el.classList.remove('is-entering', 'is-bumped');
    });
    return el;
  }

  private icon(name: string): Node {
    const url = /^(https?:)?\//.test(name) ? imageUrl(name) : null;
    if (url) {
      const img = document.createElement('img');
      img.src = url;
      img.alt = '';
      img.decoding = 'async';
      return img;
    }
    const tpl = this.root.querySelector<HTMLTemplateElement>(`template[data-arf-toast-icon="${CSS.escape(name)}"]`)
      ?? this.root.querySelector<HTMLTemplateElement>('template[data-arf-toast-icon="star"]');
    return tpl ? tpl.content.cloneNode(true) : document.createTextNode('');
  }

  private bump(entry: Entry): void {
    const el = entry.el as HTMLLIElement;
    const count = el.querySelector('.arf-toast__count') as HTMLElement;
    count.textContent = `×${entry.count}`;
    count.hidden = false;
    // Restart the countdown and the attention pulse.
    const bar = el.querySelector<HTMLElement>('.arf-toast__bar');
    for (const node of [el, bar]) {
      if (!node) continue;
      node.style.animation = 'none';
      void node.offsetWidth;
      node.style.animation = '';
    }
    el.classList.remove('is-entering');
    el.classList.add('is-bumped');
    this.announce(entry);
  }

  private dismiss(entry: Entry, keepFocus: boolean): void {
    const el = entry.el;
    if (!el || el.classList.contains('is-leaving')) return;
    const index = this.visible.indexOf(entry);
    this.visible.splice(index, 1);
    const next = this.visible[Math.min(index, this.visible.length - 1)]?.el;

    const remove = () => {
      this.flip(() => el.remove());
      const queued = this.queue.shift();
      if (queued) this.mount(queued);
      if (keepFocus) (next ?? this.visible[0]?.el ?? this.returnFocus)?.focus();
    };
    el.classList.remove('is-entering', 'is-bumped');
    el.classList.add('is-leaving');
    const onEnd = (event: AnimationEvent) => {
      if (event.target !== el) return;
      el.removeEventListener('animationend', onEnd);
      remove();
    };
    el.addEventListener('animationend', onEnd);
  }

  /** Moves the other toasts smoothly to their new place when one comes in or leaves. */
  private flip(mutate: () => void): void {
    if (REDUCED.matches) {
      mutate();
      return;
    }
    const before = new Map(this.visible.map((e) => [e.el, e.el?.getBoundingClientRect().top ?? 0]));
    mutate();
    for (const [el, top] of before) {
      if (!el || !el.isConnected || el.classList.contains('is-entering')) continue;
      const delta = top - el.getBoundingClientRect().top;
      if (Math.abs(delta) < 1) continue;
      el.animate([{ transform: `translateY(${delta}px)` }, { transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2,.8,.2,1)' });
    }
  }

  private announce(entry: Entry): void {
    const { type, title, message } = entry.options;
    const region = this.root.querySelector<HTMLElement>(type === 'error' ? '[data-arf-toasts-assertive]' : '[data-arf-toasts-polite]');
    if (!region) return;
    region.textContent = '';
    // A fresh text node after a tick, so a repeated message is read again.
    setTimeout(() => {
      region.textContent = [this.labels.types?.[type], title, message].filter(Boolean).join('. ');
    }, 60);
  }
}

/** Only http(s) images: an icon must never become a javascript: or data: URL. */
function imageUrl(raw: string): string | null {
  try {
    const url = new URL(raw, window.location.href);
    return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
  } catch {
    return null;
  }
}

let stack: ToastStack | null = null;
const early: ToastOptions[] = [];

export function toast(options: ToastOptions): void {
  if (stack) stack.show(options);
  else early.push(options);
}

declare global {
  interface Window {
    arfToast: (options: ToastOptions) => void;
  }
}

window.arfToast = toast;
window.addEventListener('arf:toast', (event) => toast((event as CustomEvent<ToastOptions>).detail));

function boot(): void {
  const root = document.querySelector<HTMLElement>('[data-arf-toasts]');
  if (!root) return;
  stack = new ToastStack(root);
  const initial = root.querySelector('[data-arf-toasts-initial]');
  const flashed = initial ? (JSON.parse(initial.textContent ?? '[]') as ToastOptions[]) : [];
  [...flashed, ...early.splice(0)].forEach((options, i) => setTimeout(() => stack?.show(options), REDUCED.matches ? 0 : 120 + i * 140));
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
else boot();
