import type { Page } from '@playwright/test';

export type TextRun = { text: string; element: string; ratio: number; need: number; ink: string; paper: string };
type Found = { text: string; element: string; colors: number[][]; opacity: number; need: number; rects: number[][] };

const HIDE_TEXT = `*, *::before, *::after { color: transparent !important; -webkit-text-fill-color: transparent !important;
  text-shadow: none !important; transition: none !important; caret-color: transparent !important; }
  ::placeholder { color: transparent !important; }
  text, tspan { fill: transparent !important; }
  [data-contrast-clip] { background-image: none !important; }`;

/**
 * WCAG contrast of every visible text of the page against the pixels really painted behind it (pictures, gradients
 * and scenes included): the text is read from the DOM, then hidden, and the page is photographed.
 */
export async function measureContrast(page: Page, within = 'body'): Promise<TextRun[]> {
  const found = await page.evaluate(collectTexts, within);
  const style = await page.addStyleTag({ content: HIDE_TEXT });
  const photo = await page.screenshot({ fullPage: true, animations: 'disabled' });
  await style.evaluate((element) => (element as Element).remove());

  const blank = await page.context().newPage();
  try {
    return await blank.evaluate(compareWithPhoto, { url: `data:image/png;base64,${photo.toString('base64')}`, found });
  } finally {
    await blank.close();
  }
}

function collectTexts(within: string): Found[] {
  const channels = (color: string): number[] => {
    const parts = (color.match(/[\d.]+/g) ?? []).map(Number);
    const scale = color.startsWith('color(srgb') ? 255 : 1;
    return [parts[0] * scale, parts[1] * scale, parts[2] * scale, parts[3] ?? 1];
  };
  const isCutOff = (element: Element, [x, y, width, height]: number[]): boolean => {
    for (let parent: Element | null = element; parent && parent !== document.body; parent = parent.parentElement) {
      if (!/(hidden|clip|auto|scroll)/.test(getComputedStyle(parent).overflow)) continue;
      const box = parent.getBoundingClientRect();
      if (x > box.right - 2 || x + width < box.left + 2 || y > box.bottom - 2 || y + height < box.top + 2) return true;
    }
    return false;
  };

  // The graph slides under its floating panels: there the photo shows the panel, not what is behind the caption.
  const panels = [...document.querySelectorAll('.arf-pg__legend, .arf-pg__tools, .arf-pg__notice')].map((panel) => panel.getBoundingClientRect());
  const isUnderPanel = (element: Element, [x, y, width, height]: number[]): boolean =>
    !!element.closest('.arf-pg__world') && panels.some((p) => x < p.right && x + width > p.left && y < p.bottom && y + height > p.top);

  const found: Found[] = [];
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    const element = node.parentElement;
    const text = (node.textContent ?? '').trim().replace(/\s+/g, ' ');
    if (!text || !element || /^(SCRIPT|STYLE|NOSCRIPT|OPTION|TEMPLATE)$/.test(element.tagName)) continue;
    if (!element.closest(within)) continue;
    if (element.closest('[disabled], [aria-disabled="true"], [inert]')) continue;
    if (!element.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;

    const style = getComputedStyle(element);
    const isSvg = element instanceof SVGElement;
    if (isSvg && !/^(rgb|color)/.test(style.fill)) continue;
    let colors = [channels(isSvg ? style.fill : style.webkitTextFillColor || style.color)];
    let opacity = 1;
    let clip: Element | null = null;
    for (let parent: Element | null = element; parent; parent = parent.parentElement) {
      const parentStyle = getComputedStyle(parent);
      opacity *= Number(parentStyle.opacity);
      if (!clip && parentStyle.webkitBackgroundClip.includes('text')) clip = parent;
    }
    if (clip) {
      // Text filled with a gradient: every stop has to be readable.
      const stops = getComputedStyle(clip).backgroundImage.match(/rgba?\([^)]*\)/g);
      if (colors[0][3] < 0.1) {
        if (!stops) continue;
        colors = stops.map(channels);
      }
      clip.setAttribute('data-contrast-clip', '');
    }

    const range = document.createRange();
    range.selectNodeContents(node);
    const boxes = [...range.getClientRects()].filter((box) => box.width > 2 && box.height > 4).map((box) => [box.x, box.y, box.width, box.height]);
    if (!boxes.length || isCutOff(element, boxes[0]) || isUnderPanel(element, boxes[0])) continue;

    const size = parseFloat(style.fontSize);
    const isLarge = size >= 24 || (size >= 18.66 && Number(style.fontWeight) >= 700);
    const name = (target: Element | null): string => (target ? [target.tagName.toLowerCase(), ...target.classList].join('.') : '');
    found.push({
      text: text.slice(0, 40),
      element: `${name(element.parentElement)} > ${name(element)}${element.closest('.arf-pg__node.is-locked') ? ' (locked)' : ''}`,
      colors,
      opacity,
      need: isLarge ? 3 : 4.5,
      rects: boxes.map(([x, y, width, height]) => [x + scrollX, y + scrollY, width, height]),
    });
  }

  // What a field shows is no text node of the page.
  for (const field of document.querySelectorAll<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>('input, textarea, select')) {
    if (/^(checkbox|radio|file|hidden|range|color|image)$/.test(field.type) || field.disabled || field.closest('[inert]')) continue;
    const placeholder = field.value || field instanceof HTMLSelectElement ? '' : field.placeholder;
    const text = placeholder || (field instanceof HTMLSelectElement ? field.selectedOptions[0]?.text : field.value);
    const box = field.getBoundingClientRect();
    if (!text || !field.closest(within) || !field.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
    if (box.width < 8 || box.height < 8 || isCutOff(field, [box.x, box.y, box.width, box.height])) continue;
    const style = getComputedStyle(field, placeholder ? '::placeholder' : null);
    let opacity = placeholder ? Number(style.opacity) : 1;
    for (let parent: Element | null = field; parent; parent = parent.parentElement) opacity *= Number(getComputedStyle(parent).opacity);
    found.push({
      text: text.slice(0, 40),
      element: `field ${field.name || field.className || field.tagName.toLowerCase()}`,
      colors: [channels(style.color)],
      opacity,
      need: 4.5,
      rects: [[box.x + scrollX + 3, box.y + scrollY + 3, box.width - 6, box.height - 6]],
    });
  }
  return found;
}

async function compareWithPhoto({ url, found }: { url: string; found: Found[] }): Promise<TextRun[]> {
  const image = await createImageBitmap(await (await fetch(url)).blob());
  const context = new OffscreenCanvas(image.width, image.height).getContext('2d', { willReadFrequently: true })!;
  context.drawImage(image, 0, 0);

  const linear = (value: number): number => (value / 255 <= 0.04045 ? value / 255 / 12.92 : ((value / 255 + 0.055) / 1.055) ** 2.4);
  const luminance = (color: number[]): number => 0.2126 * linear(color[0]) + 0.7152 * linear(color[1]) + 0.0722 * linear(color[2]);
  const hex = (color: number[]): string => `#${color.slice(0, 3).map((value) => Math.round(value).toString(16).padStart(2, '0')).join('')}`;

  const runs: TextRun[] = [];
  for (const { text, element, colors, opacity, need, rects } of found) {
    let worst: { ratio: number; ink: string; paper: string } | null = null;
    for (const [x, y, width, height] of rects) {
      if (x < 0 || y < 0 || x + width > image.width || y + height > image.height) continue;
      const pixels = context.getImageData(Math.floor(x), Math.floor(y), Math.max(1, Math.floor(width)), Math.max(1, Math.floor(height))).data;
      const step = Math.max(1, Math.floor(pixels.length / 4 / 1500)) * 4;
      for (const color of colors) {
        const alpha = color[3] * opacity;
        const samples = [];
        for (let i = 0; i < pixels.length; i += step) {
          const paper = [pixels[i], pixels[i + 1], pixels[i + 2]];
          const ink = paper.map((value, channel) => color[channel] * alpha + value * (1 - alpha));
          const [a, b] = [luminance(ink), luminance(paper)];
          samples.push({ ratio: (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05), ink: hex(ink), paper: hex(paper) });
        }
        // The worst tenth, not the worst pixel: a rivet of the scene behind one letter does not hide a word.
        samples.sort((a, b) => a.ratio - b.ratio);
        const sample = samples[Math.floor(samples.length * 0.1)];
        if (!worst || sample.ratio < worst.ratio) worst = sample;
      }
    }
    if (worst) runs.push({ text, element, need, ...worst });
  }
  return runs;
}
