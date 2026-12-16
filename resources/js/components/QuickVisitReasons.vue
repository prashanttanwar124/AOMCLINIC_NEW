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
                :rows="compact ? 2 : 2"
                :placeholder="placeholder"
                :disabled="disabled"
                :invalid="invalid"
                auto-resize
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
    gap: 0.65rem;
}

.quick-visit-reasons__bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.quick-visit-reasons__hint {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    color: var(--text-color-secondary, #435751);
}

.quick-visit-reasons__hint i {
    font-size: 0.75rem;
    color: var(--p-primary-600, #0f766e);
}

.quick-visit-reasons__meta {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
}

.quick-visit-reasons__count {
    font-size: 0.76rem;
    font-weight: 700;
    padding: 0.16rem 0.55rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--p-primary-500, #0f766e) 12%,
        transparent
    );
    color: var(--p-primary-700, #0f766e);
}

.quick-visit-reasons__clear {
    border: none;
    background: transparent;
    padding: 0.12rem 0.2rem;
    font-family: inherit;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-color-secondary, #64748b);
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 2px;
    transition: color 0.14s ease;
}

.quick-visit-reasons__clear:hover:not(:disabled) {
    color: #dc2626;
}

.quick-visit-reasons__clear:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.quick-visit-reasons__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.55rem;
}

.quick-reason-card {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    width: 100%;
    padding: 0.68rem 0.78rem;
    border-radius: 12px;
    border: 1.5px solid var(--surface-border, #d4e6de);
    background: var(--surface-card, #ffffff);
    color: var(--text-color, #13221e);
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        box-shadow 0.15s ease,
        transform 0.12s ease;
    -webkit-tap-highlight-color: transparent;
}

.quick-reason-card--other {
    grid-column: 1 / -1;
    align-items: center;
}

.quick-reason-card:hover:not(:disabled):not(.is-active) {
    border-color: var(--p-primary-400, #14b8a6);
    background: color-mix(
        in srgb,
        var(--p-primary-500, #0f766e) 5%,
        var(--surface-card, #ffffff)
    );
}

.quick-reason-card:active:not(:disabled) {
    transform: scale(0.99);
}

.quick-reason-card:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.quick-reason-card.is-active {
    border-color: var(--p-primary-500, #0f766e);
    background: color-mix(
        in srgb,
        var(--p-primary-500, #0f766e) 11%,
        var(--surface-card, #ffffff)
    );
    box-shadow: 0 4px 12px -8px
        color-mix(in srgb, var(--p-primary-600, #0f766e) 65%, transparent);
}

.quick-reason-card__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.55rem;
    height: 1.55rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--p-primary-500, #0f766e) 12%,
        var(--surface-ground, #f2f8f5)
    );
    color: var(--p-primary-700, #0f766e);
    font-size: 0.78rem;
    font-weight: 800;
    flex-shrink: 0;
    margin-top: 0.06rem;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.quick-reason-card--other .quick-reason-card__badge {
    margin-top: 0;
}

.quick-reason-card.is-active .quick-reason-card__badge {
    background: var(--p-primary-500, #0f766e);
    color: #ffffff;
}

.quick-reason-card__badge i {
    font-size: 0.72rem;
    font-weight: 900;
}

.quick-reason-card__copy {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
    min-width: 0;
}

.quick-reason-card__title {
    font-size: 0.88rem;
    font-weight: 700;
    line-height: 1.25;
    color: var(--text-color, #13221e);
}

.quick-reason-card.is-active .quick-reason-card__title {
    color: var(--p-primary-700, #0f766e);
}

.quick-reason-card__sub {
    font-size: 0.78rem;
    font-weight: 500;
    line-height: 1.35;
    color: var(--text-color-secondary, #475569);
}

/* Patient portal variant: crisp contrast matching the unified patient Care Space scale */
.quick-visit-reasons--patient .quick-visit-reasons__hint {
    font-size: 0.78rem;
    color: #3f5750;
}

.quick-visit-reasons--patient .quick-reason-card {
    border-color: #d4e6de;
    background: #f8fbf9;
    padding: 0.68rem 0.78rem;
}

.quick-visit-reasons--patient .quick-reason-card:hover:not(:disabled):not(.is-active) {
    border-color: #0f766e;
    background: #eff7f4;
}

.quick-visit-reasons--patient .quick-reason-card.is-active {
    border-color: #0f766e;
    background: #e5f5f0;
}

.quick-visit-reasons--patient .quick-reason-card__badge {
    background: #e2f1ea;
    color: #0f766e;
}

.quick-visit-reasons--patient .quick-reason-card.is-active .quick-reason-card__badge {
    background: #0f766e;
    color: #ffffff;
}

.quick-visit-reasons--patient .quick-reason-card__title {
    font-size: 0.88rem;
    color: #13221e;
}

.quick-visit-reasons--patient .quick-reason-card.is-active .quick-reason-card__title {
    color: #0f766e;
}

.quick-visit-reasons--patient .quick-reason-card__sub {
    font-size: 0.78rem;
    color: #435751;
}

/* Compact variant (for edit modal) */
.quick-visit-reasons--compact .quick-reason-card {
    padding: 0.55rem 0.68rem;
    border-radius: 10px;
}

.quick-visit-reasons--compact .quick-reason-card__title {
    font-size: 0.84rem;
}

.quick-visit-reasons--compact .quick-reason-card__sub {
    font-size: 0.76rem;
}

@media (max-width: 640px) {
    .quick-visit-reasons__grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 0.45rem;
    }

    .quick-reason-card {
        padding: 0.62rem 0.72rem;
    }

    .quick-visit-reasons--patient .quick-reason-card {
        padding: 0.64rem 0.74rem;
    }

    .quick-visit-reasons--patient .quick-reason-card__title {
        font-size: 0.86rem;
    }

    .quick-visit-reasons--patient .quick-reason-card__sub {
        font-size: 0.75rem;
    }
}
</style>
