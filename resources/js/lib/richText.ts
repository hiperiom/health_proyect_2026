const ALLOWED_TAGS = new Set([
    'p',
    'br',
    'strong',
    'b',
    'em',
    'i',
    'u',
    'ul',
    'ol',
    'li',
    'h3',
    'h4',
    'blockquote',
    'hr',
]);

const DROP_TAGS_WITH_CONTENT = new Set([
    'script',
    'style',
    'iframe',
    'object',
    'embed',
    'svg',
    'math',
    'form',
    'input',
    'button',
    'textarea',
    'select',
    'template',
    'noscript',
    'head',
    'title',
    'meta',
    'link',
]);

const REMAP_TAGS: Record<string, string> = {
    h1: 'h3',
    h2: 'h3',
};

function escapeHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function plainTextToRichHtml(text: string): string {
    const trimmed = text.trim();

    if (trimmed === '') {
        return '';
    }

    return trimmed
        .split(/\r?\n\r?\n+/)
        .map((paragraph) => {
            const lines = paragraph
                .split(/\r?\n/)
                .map((line) => escapeHtml(line))
                .join('<br>');

            return `<p>${lines}</p>`;
        })
        .join('');
}

export function richTextToPlainText(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const trimmed = value.trim();

    if (trimmed === '') {
        return '';
    }

    const withSpacing = trimmed
        .replace(/<\/?(?:p|div|li|h[1-6]|blockquote|br|hr)\b[^>]*>/gi, ' ')
        .replace(/<[^>]+>/g, '');

    if (typeof document !== 'undefined') {
        const decoder = document.createElement('textarea');
        decoder.innerHTML = withSpacing;

        return decoder.value
            .replace(/\u00a0/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    return withSpacing
        .replace(/&nbsp;/gi, ' ')
        .replace(/&amp;/gi, '&')
        .replace(/&lt;/gi, '<')
        .replace(/&gt;/gi, '>')
        .replace(/&quot;/gi, '"')
        .replace(/&#39;/gi, "'")
        .replace(/\u00a0/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function isRichTextEmpty(value: string | null | undefined): boolean {
    if (!value) {
        return true;
    }

    if (/<hr\b/i.test(value)) {
        return false;
    }

    return richTextToPlainText(value) === '';
}

function sanitizeDomNode(doc: Document, parent: Element): void {
    const children = Array.from(parent.childNodes);

    for (const child of children) {
        if (child.nodeType === Node.TEXT_NODE) {
            continue;
        }

        if (child.nodeType !== Node.ELEMENT_NODE) {
            parent.removeChild(child);
            continue;
        }

        const el = child as Element;
        const tag = el.tagName.toLowerCase();

        if (DROP_TAGS_WITH_CONTENT.has(tag)) {
            parent.removeChild(el);
            continue;
        }

        const remappedTag = REMAP_TAGS[tag];

        if (remappedTag) {
            const replacement = doc.createElement(remappedTag);

            while (el.firstChild) {
                replacement.appendChild(el.firstChild);
            }

            parent.replaceChild(replacement, el);
            sanitizeDomNode(doc, replacement);
            continue;
        }

        if (ALLOWED_TAGS.has(tag)) {
            for (const attr of Array.from(el.attributes)) {
                el.removeAttribute(attr.name);
            }

            sanitizeDomNode(doc, el);
            continue;
        }

        sanitizeDomNode(doc, el);

        while (el.firstChild) {
            parent.insertBefore(el.firstChild, el);
        }

        parent.removeChild(el);
    }
}

export function sanitizeClientRichText(
    value: string | null | undefined,
): string {
    if (!value) {
        return '';
    }

    const trimmed = value.trim();

    if (trimmed === '') {
        return '';
    }

    if (!/<[a-z/!]/i.test(trimmed)) {
        return plainTextToRichHtml(trimmed);
    }

    if (typeof DOMParser === 'undefined') {
        const strippedDanger = trimmed.replace(
            /<\s*(script|style|iframe|object|embed|svg|math|form|input|button|textarea|select|template|noscript)\b[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/gi,
            '',
        );
        const plain = richTextToPlainText(strippedDanger);

        return plain !== '' ? `<p>${escapeHtml(plain)}</p>` : '';
    }

    const parser = new DOMParser();
    const doc = parser.parseFromString(`<div>${trimmed}</div>`, 'text/html');
    const root = doc.body.firstElementChild;

    if (!root) {
        return '';
    }

    sanitizeDomNode(doc, root);

    const sanitized = root.innerHTML.trim();

    if (isRichTextEmpty(sanitized)) {
        return '';
    }

    return sanitized;
}
