export type MedicineLabelInput =
    | string
    | {
          id?: string | number | null;
          label?: string | null;
          name?: string | null;
          category?: string | null;
          size?: string | null;
          sizeName?: string | null;
      };

export function hasDisplayPotency(category?: string | null): boolean {
    const trimmed = (category ?? '').trim();

    return trimmed !== '' && trimmed !== '0';
}

export function parseMedicineDisplay(raw: MedicineLabelInput): {
    name: string;
    category: string;
} {
    if (typeof raw === 'string') {
        const parts = raw.split('|').map((segment) => segment.trim());

        return {
            name: parts[0] || raw.trim(),
            category: parts[1] || '',
        };
    }

    const labelParts = String(raw.label ?? '')
        .split('|')
        .map((segment) => segment.trim());

    const name =
        (raw.name ?? '').trim() ||
        labelParts[0] ||
        String(raw.id ?? '').trim();
    const category = (raw.category ?? '').trim() || labelParts[1] || '';

    return { name, category };
}

/**
 * Format a medicine label for UI display without size (and omitting empty or "0" potency).
 *
 * Examples:
 * - "NUX V | 200 | 0" -> "NUX V | 200"
 * - "SL FOR 15 DAY | 0 | 0" -> "SL FOR 15 DAY"
 * - "ARS ALB | 30C | 2 dram" -> "ARS ALB | 30C"
 */
export function formatMedicineDisplayLabel(raw: MedicineLabelInput): string {
    const { name, category } = parseMedicineDisplay(raw);

    if (!name) {
        return '';
    }

    return hasDisplayPotency(category) ? `${name} | ${category}` : name;
}
