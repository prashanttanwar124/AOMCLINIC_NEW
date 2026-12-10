export type LegalBlock =
    | { type: 'heading'; text: string }
    | { type: 'list'; items: string[] }
    | { type: 'paragraph'; text: string };

/**
 * Parse plain-text legal content supporting `## Headings`, `- Bullet items`,
 * and regular paragraphs into safe structured render blocks (no raw HTML).
 */
export function parseLegalDocument(raw: string | null | undefined): LegalBlock[] {
    const content = (raw ?? '').replace(/\r\n/g, '\n').trim();

    if (!content) {
        return [];
    }

    const lines = content.split('\n');
    const blocks: LegalBlock[] = [];
    let pendingList: string[] = [];
    let pendingParagraph: string[] = [];

    const flushList = (): void => {
        if (pendingList.length > 0) {
            blocks.push({ type: 'list', items: [...pendingList] });
            pendingList = [];
        }
    };

    const flushParagraph = (): void => {
        if (pendingParagraph.length > 0) {
            blocks.push({
                type: 'paragraph',
                text: pendingParagraph.join(' '),
            });
            pendingParagraph = [];
        }
    };

    for (const rawLine of lines) {
        const line = rawLine.trim();

        if (!line) {
            flushList();
            flushParagraph();
            continue;
        }

        if (/^#{1,3}\s+/.test(line)) {
            flushList();
            flushParagraph();
            blocks.push({
                type: 'heading',
                text: line.replace(/^#{1,3}\s+/, '').trim(),
            });
            continue;
        }

        if (/^[-•*]\s+/.test(line)) {
            flushParagraph();
            pendingList.push(line.replace(/^[-•*]\s+/, '').trim());
            continue;
        }

        flushList();
        pendingParagraph.push(line);
    }

    flushList();
    flushParagraph();

    return blocks;
}
