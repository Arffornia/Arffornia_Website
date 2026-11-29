// Steps through n items on a timer, forever, back to the first after the last. Any pause reason (hover, focus,
// hidden tab) holds it; with reduced motion it never moves on its own. Manual steps restart the wait.

export interface RotatorOptions {
  count: number;
  interval: number;
  onShow: (index: number) => void;
  autoplay?: boolean;
}

export class Rotator {
  current = 0;
  private readonly pauses = new Set<string>();
  private timer: ReturnType<typeof setTimeout> | undefined;
  private readonly options: RotatorOptions;

  constructor(options: RotatorOptions) {
    this.options = options;
    this.schedule();
  }

  show(index: number): void {
    const { count } = this.options;
    this.current = ((index % count) + count) % count;
    this.options.onShow(this.current);
    this.schedule();
  }

  pause(reason: string): void {
    this.pauses.add(reason);
    this.schedule();
  }

  resume(reason: string): void {
    this.pauses.delete(reason);
    this.schedule();
  }

  get running(): boolean {
    return this.timer !== undefined;
  }

  private schedule(): void {
    clearTimeout(this.timer);
    this.timer = undefined;
    if (this.options.autoplay === false || this.options.count < 2 || this.pauses.size > 0) return;
    this.timer = setTimeout(() => this.show(this.current + 1), this.options.interval);
  }
}

/** Pauses while a mouse is over the element, while it holds the focus, and while the tab is hidden. */
export function pauseOnInteraction(element: HTMLElement, rotator: Rotator): void {
  element.addEventListener('pointerenter', (event) => { if (event.pointerType === 'mouse') rotator.pause('hover'); });
  element.addEventListener('pointerleave', () => rotator.resume('hover'));
  element.addEventListener('focusin', () => rotator.pause('focus'));
  element.addEventListener('focusout', (event) => {
    if (!element.contains(event.relatedTarget as Node | null)) rotator.resume('focus');
  });
  const visibility = (): void => (document.hidden ? rotator.pause('hidden') : rotator.resume('hidden'));
  document.addEventListener('visibilitychange', visibility);
  visibility();
}

export const prefersReducedMotion = (): boolean => matchMedia('(prefers-reduced-motion: reduce)').matches;
