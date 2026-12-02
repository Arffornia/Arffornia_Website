// Achievement admin (spec 024): live lint and badge preview of the JSON editor, and confirmations.

for (const form of document.querySelectorAll<HTMLFormElement>('form[data-confirm]')) {
  form.addEventListener('submit', (event) => {
    if (!confirm(form.dataset.confirm ?? '')) event.preventDefault();
  });
}

const editor = document.querySelector<HTMLElement>('[data-ach-editor]');
const json = editor?.querySelector<HTMLTextAreaElement>('[data-ach-json]');
const findings = editor?.querySelector<HTMLUListElement>('[data-ach-findings]');
const preview = editor?.querySelector<HTMLElement>('[data-ach-preview]');
const clean = editor?.querySelector<HTMLTemplateElement>('[data-ach-clean]');

interface Preview {
  findings: { severity: string; text: string }[];
  cards: { locale: string; html: string; name: string; description: string; tier: string }[];
}

if (editor && json && findings && preview && clean) {
  let timer: number | undefined;
  let sequence = 0;

  const refresh = async (): Promise<void> => {
    const mine = ++sequence;
    const body = new FormData();
    body.set('document', json.value);
    const response = await fetch(editor.dataset.previewUrl ?? '', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': editor.dataset.csrf ?? '' },
      body,
    });
    if (!response.ok || mine !== sequence) return;
    const data = (await response.json()) as Preview;

    findings.replaceChildren();
    if (data.findings.length === 0) findings.append(clean.content.cloneNode(true));
    for (const finding of data.findings) {
      const item = document.createElement('li');
      item.textContent = finding.text;
      item.classList.toggle('is-error', finding.severity === 'error');
      findings.append(item);
    }

    preview.replaceChildren();
    for (const card of data.cards) {
      const row = document.createElement('div');
      row.className = 'ach-admin__card';
      const medal = document.createElement('div');
      // Rendered by the server from the Blade badge component: trusted markup, the texts below are set as text.
      medal.innerHTML = card.html;
      const text = document.createElement('div');
      const name = document.createElement('b');
      name.textContent = `${card.locale.toUpperCase()} · ${card.name}`;
      const description = document.createElement('small');
      description.textContent = card.description;
      text.append(name, description);
      row.append(medal, text);
      preview.append(row);
    }
  };

  json.addEventListener('input', () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => void refresh(), 400);
  });
  void refresh();
}
