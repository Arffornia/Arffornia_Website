// Site-wide enhancements of the direction 6 components (resources/views/components/ui).

import './mc-skin';

// Progress bars below the fold fill in once when they first come into view (those already on screen at load
// are left alone, so they never flash). With reduced motion they simply show their value.
function revealBars(): void {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) return;
  const observer = new IntersectionObserver((entries) => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      observer.unobserve(entry.target);
      requestAnimationFrame(() => requestAnimationFrame(() => entry.target.classList.remove('is-pending')));
    }
  }, { threshold: 0.6 });
  document.querySelectorAll<HTMLElement>('.ui-bar').forEach((bar) => {
    if (bar.getBoundingClientRect().top < window.innerHeight) return;
    bar.classList.add('is-pending');
    observer.observe(bar);
  });
}

revealBars();
