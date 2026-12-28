// Evening journal (/admin/journal): one copy button per language.

for (const button of document.querySelectorAll<HTMLButtonElement>('[data-journal-copy]')) {
  const text = document.querySelector<HTMLElement>(`[data-journal="${button.dataset.journalCopy}"]`);
  const label = button.textContent;
  if (!text) continue;
  button.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(text.textContent ?? '');
    } catch {
      // No clipboard access: select the text so that Ctrl+C works.
      getSelection()?.selectAllChildren(text);
      return;
    }
    button.textContent = button.dataset.copied ?? label;
    setTimeout(() => (button.textContent = label), 1600);
  });
}
