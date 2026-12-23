/**
 * In the game, a Ctrl key the browser still believes held turns every wheel turn into a page zoom. The page has one
 * size, set by the game's GUI scale, so such a turn only scrolls what is under the mouse.
 */
export function keepPageSize(target: Pick<Window, 'addEventListener'>): void {
  target.addEventListener('wheel', onWheel, { passive: false });
}

function onWheel(event: WheelEvent): void {
  if (!event.ctrlKey || event.defaultPrevented) return;
  event.preventDefault();
  for (let el = event.target as Element | null; el; el = el.parentElement) {
    if (el.scrollHeight > el.clientHeight && /auto|scroll/.test(getComputedStyle(el).overflowY)) {
      el.scrollBy(0, event.deltaY);
      return;
    }
  }
}
