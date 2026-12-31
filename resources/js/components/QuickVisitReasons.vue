<script setup lang="ts">
import Textarea from 'primevue/textarea';
import { computed, nextTick, ref } from 'vue';

export type QuickVisitReasonOption = {
    id: string;
    number: string;
    title: string;
    subtitle: string;
    value: string;
    isOther?: boolean;
};

const QUICK_VISIT_REASONS: QuickVisitReasonOption[] = [
    {
        id: 'fever_cold_throat',
        number: '1',
        title: 'Fever, Cold & Throat',
        subtitle: 'Fever, cough, cold & throat pain',
        value: 'Fever, Cough, Cold & Throat Pain',
    },
    {
        id: 'stomach_digestion',
        number: '2',
        title: 'Stomach & Digestion',
        subtitle: 'Diarrhoea / watery stool, fever, abdominal pain & vomiting',
        value: 'Diarrhoea / Watery Stool, Fever, Abdominal Pain & Vomiting',
    },
    {
        id: 'body_joint_pain',
        number: '3',
        title: 'Body & Joint Pain',
        subtitle: 'Back, neck, shoulder, hand, hip, leg & foot pain',
        value: 'Back, Neck, Shoulder, Hand, Hip, Leg & Foot Pain',
    },
    {
        id: 'headache_vertigo_acidity',
        number: '4',
        title: 'Headache, Vertigo & Acidity',
        subtitle: 'Migraine, headache, vertigo & acidity',
        value: 'Migraine, Headache, Vertigo & Acidity',
    },
    {
        id: 'others',
        number: '5',
        title: 'Others',
        subtitle: 'Any other symptom, follow-up, or custom note',
        value: 'Others',
        isOther: true,
    },
];

const SEPARATOR = '; ';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        inputId?: string;
        placeholder?: string;
        disabled?: boolean;
        invalid?: boolean;
        variant?: 'patient' | 'admin';
        compact?: boolean;
    }>(),
    {
        inputId: 'reason_for_visit',
        placeholder:
            'Add any extra details or describe other symptoms (optional)...',
        disabled: false,
        invalid: false,
        variant: 'admin',
        compact: false,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const textareaContainerRef = ref<HTMLElement | null>(null);

const presetOrder = QUICK_VISIT_REASONS.filter((opt) => !opt.isOther).map(
    (opt) => opt.value,
);
const presetLookup = new Map(
    presetOrder.map((value) => [value.toLowerCase(), value]),
);

const parseSegments = (raw: string): string[] =>
    raw
        .split(';')
        .map((segment) => segment.trim())
        .filter(Boolean);

const activeSegments = computed(() => parseSegments(props.modelValue));

const isSelected = (option: QuickVisitReasonOption): boolean => {
    if (option.isOther) {
        return activeSegments.value.some(
            (segment) => !presetLookup.has(segment.toLowerCase()),
        );
    }

    return activeSegments.value.some(
        (segment) => segment.toLowerCase() === option.value.toLowerCase(),
    );
};

const selectedCount = computed(
    () => QUICK_VISIT_REASONS.filter((option) => isSelected(option)).length,
);

const hasAnyValue = computed(() => props.modelValue.trim().length > 0);

const buildNormalizedValue = (
    selectedPresets: Set<string>,
    customSegments: string[],
): string => {
    const orderedPresets = presetOrder.filter((value) =>
        selectedPresets.has(value.toLowerCase()),
    );

    return [...orderedPresets, ...customSegments].join(SEPARATOR);
};

const focusTextarea = (selectWord?: string): void => {
    void nextTick(() => {
        const textarea =
            textareaContainerRef.value?.querySelector('textarea') ?? null;

        if (!textarea) {
            return;
        }

        textarea.focus();

        if (selectWord) {
            const index = textarea.value.lastIndexOf(selectWord);

            if (index >= 0) {
                textarea.setSelectionRange(index, index + selectWord.length);
            }
        }
    });
};

const toggleOption = (option: QuickVisitReasonOption): void => {
    if (props.disabled) {
        return;
    }

    const segments = parseSegments(props.modelValue);
    const selectedPresets = new Set<string>();
    const customSegments: string[] = [];

    for (const segment of segments) {
        const lower = segment.toLowerCase();

        if (presetLookup.has(lower)) {
            selectedPresets.add(lower);
        } else {
            customSegments.push(segment);
        }
    }

    if (!option.isOther) {
        const key = option.value.toLowerCase();

        if (selectedPresets.has(key)) {
            selectedPresets.delete(key);
        } else {
            selectedPresets.add(key);
        }

        emit(
            'update:modelValue',
            buildNormalizedValue(selectedPresets, customSegments),
        );

        return;
    }

    const othersIndex = customSegments.findIndex(
        (segment) => segment.toLowerCase() === 'others',
    );

    if (othersIndex >= 0) {
        customSegments.splice(othersIndex, 1);
        emit(
            'update:modelValue',
            buildNormalizedValue(selectedPresets, customSegments),
        );

        return;
    }

    if (customSegments.length > 0) {
        focusTextarea();

        return;
    }

    customSegments.push('Others');
    emit(
        'update:modelValue',
        buildNormalizedValue(selectedPresets, customSegments),
    );
    focusTextarea('Others');
};

const clearReason = (): void => {
    if (props.disabled) {
        return;
    }

    emit('update:modelValue', '');
};

const handleTextareaUpdate = (value: string | undefined): void => {
    emit('update:modelValue', value ?? '');
};
</script>

<template>
    <div
        class="quick-visit-reasons"
        :class="[
            `quick-visit-reasons--${variant}`,
            { 'quick-visit-reasons--compact': compact },
        ]"
    >
        <div class="quick-visit-reasons__bar">
            <span class="quick-visit-reasons__hint">
                <i class="pi pi-bolt"></i>
                Quick Select Symptoms
            </span>
            <div v-if="hasAnyValue" class="quick-visit-reasons__meta">
                <span
                    v-if="selectedCount > 0"
                    class="quick-visit-reasons__count"
                >
                    {{ selectedCount }} selected
                </span>
                <button
                    type="button"
                    class="quick-visit-reasons__clear"
                    :disabled="disabled"
                    @click="clearReason"
                >
                    Clear
                </button>
            </div>
        </div>

        <div
            class="quick-visit-reasons__grid"
            role="group"
            aria-label="Quick reason for visit options"
        >
            <button
                v-for="option in QUICK_VISIT_REASONS"
                :key="option.id"
                type="button"
                class="quick-reason-card"
                :class="{
                    'is-active': isSelected(option),
                    'quick-reason-card--other': option.isOther,
                }"
                :aria-pressed="isSelected(option)"
                :disabled="disabled"
                @click="toggleOption(option)"
            >
                <span class="quick-reason-card__badge" aria-hidden="true">
                    <i v-if="isSelected(option)" class="pi pi-check"></i>
                    <span v-else>{{ option.number }}</span>
                </span>
                <span class="quick-reason-card__copy">
                    <strong class="quick-reason-card__title">
                        {{ option.title }}
                    </strong>
                    <span class="quick-reason-card__sub">
                        {{ option.subtitle }}
                    </span>
                </span>
            </button>
        </div>

        <div ref="textareaContainerRef" class="quick-visit-reasons__input">
            <Textarea
                :id="inputId"
                :model-value="modelValue"
                :rows="compact ? 2 : 3"
                :placeholder="placeholder"
                :disabled="disabled"
                :invalid="invalid"
                fluid
                @update:model-value="handleTextareaUpdate"
            />
        </div>
    </div>
</template>

<style scoped>
.quick-visit-reasons {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.quick-visit-reasons__bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}

.quick-visit-reasons__hint {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--mc-ink-3);
}

.quick-visit-reasons__hint svg {
    color: var(--mc-brand);
    flex-shrink: 0;
}

.quick-visit-reasons__meta {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}

.quick-visit-reasons__count {
    font-size: 11px;
    font-weight: 600;
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--mc-brand-soft);
    border: 1px solid var(--mc-brand-border);
    color: var(--mc-brand);
}

.quick-visit-reasons__clear {
    border: none;
    background: transparent;
    padding: 2px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    color: var(--mc-ink-3);
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 2px;
    transition: color 0.14s ease;
}

.quick-visit-reasons__clear:hover:not(:disabled) {
    color: var(--mc-danger-ink);
}

.quick-visit-reasons__clear:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.quick-visit-reasons__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

.quick-reason-card {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    width: 100%;
    padding: 12px 14px;
    border-radius: var(--mc-radius-inner, 14px);
    border: 1px solid var(--mc-line);
    background: var(--mc-surface);
    color: var(--mc-ink);
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease;
    -webkit-tap-highlight-color: transparent;
}

.quick-reason-card--other {
    grid-column: 1 / -1;
    align-items: center;
}

.quick-reason-card:hover:not(:disabled):not(.is-active) {
    border-color: var(--mc-brand-border);
    background: var(--mc-subtle);
}

.quick-reason-card:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.quick-reason-card.is-active {
    border-color: var(--mc-brand);
    background: var(--mc-brand-soft);
}

.quick-reason-card__check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    border-radius: 6px;
    border: 1.5px solid var(--mc-line-strong);
    background: var(--mc-surface);
    color: #ffffff;
    flex-shrink: 0;
    margin-top: 2px;
    transition:
        background-color 0.15s ease,
        border-color 0.15s ease;
}

.quick-reason-card--other .quick-reason-card__check {
    margin-top: 0;
}

.quick-reason-card.is-active .quick-reason-card__check {
    background: var(--mc-brand);
    border-color: var(--mc-brand);
}

.quick-reason-card__copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}

.quick-reason-card__title {
    font-size: 13px;
    font-weight: 600;
    line-height: 1.3;
    color: var(--mc-ink);
}

.quick-reason-card.is-active .quick-reason-card__title {
    color: var(--mc-brand);
}

.quick-reason-card__sub {
    font-size: 12px;
    font-weight: 400;
    line-height: 1.35;
    color: var(--mc-ink-2);
}

.quick-visit-reasons--compact .quick-reason-card {
    padding: 9px 11px;
}

.quick-visit-reasons--compact .quick-reason-card__title {
    font-size: 12.5px;
}

.quick-visit-reasons--compact .quick-reason-card__sub {
    font-size: 11.5px;
}

@media (max-width: 640px) {
    .quick-visit-reasons__grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 7px;
    }

    .quick-reason-card {
        padding: 10px 11px;
    }
}

.quick-reason-card__badge {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 8px;
    background: var(--mc-badge-mint-bg, #e6f7f1);
    color: var(--mc-badge-mint-ink, #0b6e5c);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.68rem;
    font-weight: 700;
    flex-shrink: 0;
}

.quick-reason-card.is-selected .quick-reason-card__badge {
    background: var(--mc-brand);
    color: #ffffff;
}
</style>
