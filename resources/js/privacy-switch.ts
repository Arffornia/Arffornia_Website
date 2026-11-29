/** The public/private switch (spec 019 Q4); it reverts when the site refuses the change. */
export function bindPrivacySwitches(root: ParentNode = document): void {
  for (const input of root.querySelectorAll<HTMLInputElement>('[data-privacy-switch]')) {
    input.addEventListener('change', async () => {
      const wanted = input.checked;
      input.disabled = true;
      try {
        const response = await fetch(input.dataset.url ?? '', {
          method: 'PUT',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': input.dataset.csrf ?? '' },
          body: JSON.stringify({ public: wanted }),
        });
        if (!response.ok) throw new Error(`PUT ${input.dataset.url}: ${response.status}`);
        input.checked = ((await response.json()) as { public: boolean }).public;
      } catch (error) {
        input.checked = !wanted;
        const hint = input.closest('.privacy-switch')?.querySelector('[data-privacy-hint]');
        if (hint && input.dataset.failed) hint.textContent = input.dataset.failed;
        console.error(error);
      } finally {
        input.disabled = false;
      }
    });
  }
}
