import { bindPrivacySwitches } from './privacy-switch.ts';

bindPrivacySwitches();

for (const button of document.querySelectorAll<HTMLButtonElement>('[data-profile-share]')) {
  button.addEventListener('click', async () => {
    const url = button.dataset.url ?? location.href;
    if (navigator.share) {
      await navigator.share({ url }).catch(() => undefined);
      return;
    }
    await navigator.clipboard?.writeText(url);
    const label = button.textContent;
    button.textContent = button.dataset.copied ?? label;
    setTimeout(() => (button.textContent = label), 1600);
  });
}
