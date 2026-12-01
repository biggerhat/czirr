/**
 * Helpers for rich text fields. The server stores either the editor's sanitised HTML
 * or, for older records, plain text (see App\Support\RichText). Anything shown with
 * v-html must come from the server; plain text is escaped here.
 */

const TAG_START = /^\s*<[a-z!/]/i;

export const isHtml = (value: string | null | undefined): boolean =>
    !!value && TAG_START.test(value);

const escapeHtml = (s: string): string =>
    s
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

/** HTML for display/editing from either rich or legacy plain text. */
export function asHtml(value: string | null | undefined): string {
    if (!value) return '';
    if (isHtml(value)) return value;

    return value
        .trim()
        .split(/\n{2,}/)
        .map((p) => `<p>${escapeHtml(p).replace(/\n/g, '<br>')}</p>`)
        .join('');
}

/** An editor with nothing typed in it. */
export function isEmptyHtml(html: string | null | undefined): boolean {
    if (!html) return true;

    const doc = new DOMParser().parseFromString(html, 'text/html');

    return (
        !doc.body.querySelector('hr,img') &&
        (doc.body.textContent ?? '').trim() === ''
    );
}

/** Plain text of some HTML (for previews, truncation, search). */
export function htmlToText(value: string | null | undefined): string {
    if (!value) return '';
    if (!isHtml(value)) return value.trim();

    const doc = new DOMParser().parseFromString(value, 'text/html');
    doc.querySelectorAll('br').forEach((br) => br.replaceWith('\n'));
    doc.querySelectorAll('p,li,h2,h3,blockquote').forEach((el) =>
        el.append('\n'),
    );

    return (doc.body.textContent ?? '').replace(/\n{3,}/g, '\n\n').trim();
}

/** One action per entry: list items, else paragraphs, else lines — for cooking mode. */
export function stepsFromHtml(value: string | null | undefined): string[] {
    const html = asHtml(value);
    if (!html) return [];

    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('br').forEach((br) => br.replaceWith('\n'));
    const text = (el: Element) => (el.textContent ?? '').trim();

    const items = [...doc.body.querySelectorAll('li')].filter(
        (li) => !li.querySelector('li'),
    );
    let steps = items.length
        ? items.map(text)
        : [...doc.body.children].map(text);
    if (steps.length === 1) steps = steps[0].split(/\n+/);

    return steps.map((s) => s.trim()).filter(Boolean);
}

/** Recipe instructions as numbered-step HTML; legacy plain text becomes an ordered list. */
export function instructionsHtml(value: string | null | undefined): string {
    if (!value) return '';
    if (isHtml(value)) return value;

    return `<ol>${stepsFromHtml(value)
        .map((s) => `<li><p>${escapeHtml(s)}</p></li>`)
        .join('')}</ol>`;
}
