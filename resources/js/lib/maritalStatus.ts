export interface MaritalStatusOption {
    label: string;
    value: string;
}

export const maritalStatusOptions: MaritalStatusOption[] = [
    { label: 'Unmarried (Never Married)', value: 'unmarried' },
    { label: 'Married', value: 'married' },
    { label: 'Divorced (Previously Married)', value: 'divorced' },
    { label: 'Widowed (Previously Married)', value: 'widowed' },
    { label: 'Separated', value: 'separated' },
];

export function normalizeMaritalStatusValue(
    raw?: string | null,
): string | null {
    const cleaned = (raw ?? '')
        .trim()
        .toLowerCase()
        .replace(/[\s-]+/g, '_');

    if (!cleaned) {
        return null;
    }

    if (cleaned === 'single' || cleaned === 'never_married') {
        return 'unmarried';
    }

    return cleaned;
}
