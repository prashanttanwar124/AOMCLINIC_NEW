export type ImprovementTone = 'rose' | 'orange' | 'amber' | 'emerald' | 'teal';

export type ImprovementMeta = {
    label: string;
    shortLabel: string;
    tone: ImprovementTone;
    color: string;
    bg: string;
    border: string;
    text: string;
};

export const IMPROVEMENT_MILESTONES = [
    { value: 0, label: '0%', hint: 'No relief' },
    { value: 25, label: '25%', hint: 'Slight' },
    { value: 50, label: '50%', hint: 'Halfway' },
    { value: 75, label: '75%', hint: 'Much better' },
    { value: 100, label: '100%', hint: 'Fully better' },
] as const;

export function getImprovementMeta(
    value: number | null | undefined,
): ImprovementMeta | null {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return null;
    }

    const pct = Math.max(0, Math.min(100, Math.round(Number(value))));

    if (pct === 0) {
        return {
            label: 'No Relief',
            shortLabel: 'No relief',
            tone: 'rose',
            color: '#ef4444',
            bg: '#fef2f2',
            border: '#fecaca',
            text: '#b91c1c',
        };
    }

    if (pct <= 30) {
        return {
            label: 'Slight Relief',
            shortLabel: 'Slight',
            tone: 'orange',
            color: '#f97316',
            bg: '#fff7ed',
            border: '#fed7aa',
            text: '#c2410c',
        };
    }

    if (pct <= 60) {
        return {
            label: 'Moderate Relief',
            shortLabel: 'Moderate',
            tone: 'amber',
            color: '#d97706',
            bg: '#fffbeb',
            border: '#fde68a',
            text: '#b45309',
        };
    }

    if (pct <= 85) {
        return {
            label: 'Much Better',
            shortLabel: 'Much better',
            tone: 'emerald',
            color: '#10b981',
            bg: '#ecfdf5',
            border: '#a7f3d0',
            text: '#047857',
        };
    }

    return {
        label: pct === 100 ? 'Fully Better' : 'Almost Better',
        shortLabel: pct === 100 ? 'Fully better' : 'Almost better',
        tone: 'teal',
        color: '#0f766e',
        bg: '#f0fdfa',
        border: '#99f6e4',
        text: '#0f766e',
    };
}
