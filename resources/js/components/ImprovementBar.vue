<script setup lang="ts">
import { computed } from 'vue';
import { getImprovementMeta, IMPROVEMENT_MILESTONES } from '@/lib/improvement';

const props = withDefaults(
    defineProps<{
        modelValue: number | null;
        label?: string;
        subtitle?: string;
        variant?: 'patient' | 'admin';
        inputId?: string;
        required?: boolean;
        invalid?: boolean;
    }>(),
    {
        label: 'How much better are you feeling?',
        subtitle:
            'Slide the bar or tap a quick percentage for ongoing medicine',
        variant: 'patient',
        inputId: 'improvement-percentage-slider',
        required: false,
        invalid: false,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: number | null];
}>();

const hasValue = computed(
    () =>
        props.modelValue !== null &&
        props.modelValue !== undefined &&
        !Number.isNaN(Number(props.modelValue)),
);

const numericValue = computed(() =>
    hasValue.value
        ? Math.max(0, Math.min(100, Math.round(Number(props.modelValue))))
        : 0,
);

const meta = computed(() =>
    hasValue.value ? getImprovementMeta(numericValue.value) : null,
);

const fillStyle = computed(() => {
    if (!hasValue.value || numericValue.value <= 0) {
        return { width: '0%' };
    }

    const alignedWidth =
        numericValue.value >= 100
            ? '100%'
            : `calc(${numericValue.value}% + ${((50 - numericValue.value) * 0.0145).toFixed(4)}rem)`;

    return {
        width: alignedWidth,
        background:
            numericValue.value <= 25
                ? 'linear-gradient(90deg, #ef4444 0%, #f97316 100%)'
                : numericValue.value <= 60
                  ? 'linear-gradient(90deg, #ef4444 0%, #f97316 45%, #eab308 100%)'
                  : 'linear-gradient(90deg, #f97316 0%, #eab308 38%, #10b981 74%, #0f766e 100%)',
    };
});

const thumbColor = computed(() => meta.value?.color ?? '#94a3b8');

const onSliderInput = (event: Event): void => {
    const target = event.target as HTMLInputElement;
    const parsed = Number(target.value);

    if (!Number.isNaN(parsed)) {
        emit('update:modelValue', Math.max(0, Math.min(100, parsed)));
    }
};

const selectMilestone = (val: number): void => {
    emit('update:modelValue', val);
};

const clearValue = (): void => {
    emit('update:modelValue', null);
};
</script>

<template>
    <div
        class="improvement-bar"
        :class="[
            `improvement-bar--${variant}`,
            { 'is-unset': !hasValue, 'is-invalid': invalid },
        ]"
    >
        <div class="improvement-bar__top">
            <div class="improvement-bar__title-wrap">
                <label :for="inputId" class="improvement-bar__label">
                    <i class="pi pi-chart-line"></i>
                    <span>{{ label }}</span>
                    <span
                        v-if="required"
                        class="improvement-bar__req"
                        aria-hidden="true"
                        >*</span
                    >
                    <span v-else class="improvement-bar__opt">Optional</span>
                </label>
                <p v-if="subtitle" class="improvement-bar__sub">
                    {{ subtitle }}
                </p>
            </div>

            <div class="improvement-bar__readout">
                <template v-if="hasValue && meta">
                    <span
                        class="improvement-bar__badge"
                        :style="{
                            background: meta.bg,
                            borderColor: meta.border,
                            color: meta.text,
                        }"
                    >
                        <strong>{{ numericValue }}%</strong>
                        <span>{{ meta.label }}</span>
                    </span>
                    <button
                        v-if="!required"
                        type="button"
                        class="improvement-bar__clear"
                        title="Clear percentage"
                        aria-label="Clear percentage"
                        @click="clearValue"
                    >
                        <i class="pi pi-times"></i>
                    </button>
                </template>
                <span v-else class="improvement-bar__placeholder">
                    Tap or slide %
                </span>
            </div>
        </div>

        <!-- Custom Color-Graded Slider Track -->
        <div
            class="improvement-bar__slider-shell"
            :style="{ '--thumb-color': thumbColor }"
        >
            <div class="improvement-bar__track" aria-hidden="true">
                <div class="improvement-bar__fill" :style="fillStyle"></div>
            </div>
            <input
                :id="inputId"
                type="range"
                min="0"
                max="100"
                step="5"
                :value="numericValue"
                class="improvement-bar__range"
                :aria-label="label"
                :aria-valuetext="
                    hasValue && meta
                        ? `${numericValue}% better (${meta.label})`
                        : 'Not specified'
                "
                @input="onSliderInput"
                @change="onSliderInput"
            />
        </div>

        <!-- Quick-Tap Milestone Chips -->
        <div
            class="improvement-bar__milestones"
            role="group"
            aria-label="Quick improvement percentage presets"
        >
            <button
                v-for="milestone in IMPROVEMENT_MILESTONES"
                :key="milestone.value"
                type="button"
                class="improvement-milestone"
                :class="{
                    'is-active': hasValue && numericValue === milestone.value,
                }"
                :style="
                    hasValue && numericValue === milestone.value && meta
                        ? {
                              background: meta.color,
                              borderColor: meta.color,
                              color: '#ffffff',
                          }
                        : undefined
                "
                @click="selectMilestone(milestone.value)"
            >
                <strong>{{ milestone.label }}</strong>
                <small>{{ milestone.hint }}</small>
            </button>
        </div>
    </div>
</template>

<style scoped>
.improvement-bar {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px 18px;
    border-radius: var(--mc-radius-inner, 14px);
    border: 1px solid var(--mc-line);
    background: var(--mc-glass-bg-subtle);
    transition: border-color 0.15s ease;
}

.improvement-bar.is-invalid {
    border-color: var(--mc-danger-ink, #b91c1c);
}

.improvement-bar__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}

.improvement-bar__title-wrap {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}

.improvement-bar__label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    font-size: 13px;
    font-weight: 600;
    color: var(--mc-ink);
}

.improvement-bar__label svg {
    color: var(--mc-brand);
    flex-shrink: 0;
}

.improvement-bar__req {
    color: var(--mc-danger-ink);
    font-weight: 700;
}

.improvement-bar__opt {
    font-size: 10.5px;
    font-weight: 600;
    padding: 2px 9px;
    border-radius: 999px;
    background: var(--mc-surface);
    border: 1px solid var(--mc-line);
    color: var(--mc-ink-2);
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.2;
}

.improvement-bar__sub {
    margin: 0;
    font-size: 12px;
    color: var(--mc-ink-3);
}

.improvement-bar__readout {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}

.improvement-bar__badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.improvement-bar__badge strong {
    font-size: 12.5px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.improvement-bar__clear {
    width: 26px;
    height: 26px;
    border-radius: 999px;
    border: 1px solid var(--mc-line-strong);
    background: var(--mc-surface);
    color: var(--mc-ink-3);
    display: grid;
    place-items: center;
    cursor: pointer;
    transition:
        border-color 0.14s ease,
        color 0.14s ease,
        background-color 0.14s ease;
}

.improvement-bar__clear:hover {
    border-color: var(--mc-danger-ink);
    color: var(--mc-danger-ink);
    background: var(--mc-danger-bg);
}

.improvement-bar__placeholder {
    font-size: 11.5px;
    font-weight: 600;
    color: var(--mc-ink-3);
    padding: 4px 10px;
    border-radius: 999px;
    background: var(--mc-surface);
    border: 1px dashed var(--mc-line-strong);
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.25;
}

/* Slider Track */
.improvement-bar__slider-shell {
    position: relative;
    height: 26px;
    display: flex;
    align-items: center;
}

.improvement-bar__track {
    position: absolute;
    left: 0;
    right: 0;
    height: 8px;
    border-radius: 999px;
    background: var(--mc-line-strong, rgba(15, 23, 26, 0.12));
    overflow: hidden;
    pointer-events: none;
}

.improvement-bar__fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.12s ease;
}

.improvement-bar__range {
    position: relative;
    z-index: 2;
    width: 100%;
    height: 26px;
    margin: 0;
    background: transparent;
    appearance: none;
    -webkit-appearance: none;
    cursor: pointer;
}

.improvement-bar__range:focus-visible {
    outline: none;
}

.improvement-bar__range::-webkit-slider-runnable-track {
    height: 8px;
    background: transparent;
}

.improvement-bar__range::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 20px;
    height: 20px;
    margin-top: -6px;
    border-radius: 999px;
    background: #ffffff;
    border: 3px solid var(--thumb-color, #0b6e5c);
    box-shadow: 0 2px 6px rgba(15, 23, 26, 0.22);
    transition:
        transform 0.12s ease,
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.improvement-bar__range:hover::-webkit-slider-thumb,
.improvement-bar__range:active::-webkit-slider-thumb {
    transform: scale(1.08);
    box-shadow: 0 3px 10px rgba(15, 23, 26, 0.26);
}

.improvement-bar__range:focus-visible::-webkit-slider-thumb {
    box-shadow: 0 0 0 4px rgba(11, 110, 92, 0.22);
}

.improvement-bar__range::-moz-range-track {
    height: 8px;
    background: transparent;
    border: none;
}

.improvement-bar__range::-moz-range-thumb {
    width: 20px;
    height: 20px;
    border-radius: 999px;
    background: #ffffff;
    border: 3px solid var(--thumb-color, #0b6e5c);
    box-shadow: 0 2px 6px rgba(15, 23, 26, 0.22);
    transition: transform 0.12s ease;
}

.improvement-bar.is-unset .improvement-bar__range::-webkit-slider-thumb,
.improvement-bar.is-unset .improvement-bar__range::-moz-range-thumb {
    opacity: 0.72;
}

/* Quick-Tap Milestone Presets */
.improvement-bar__milestones {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 6px;
    width: 100%;
}

.improvement-milestone {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1px;
    width: 100%;
    min-width: 0;
    overflow: hidden;
    padding: 8px 4px;
    border-radius: var(--mc-radius-control, 12px);
    border: 1px solid var(--mc-line);
    background: var(--mc-surface);
    color: var(--mc-ink);
    font-family: inherit;
    cursor: pointer;
    transition:
        border-color 0.14s ease,
        background-color 0.14s ease,
        color 0.14s ease;
}

.improvement-milestone strong {
    font-size: 12.5px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    line-height: 1.2;
}

.improvement-milestone small {
    font-size: 10.5px;
    font-weight: 500;
    color: var(--mc-ink-3);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.improvement-milestone:hover:not(.is-active) {
    border-color: var(--mc-brand);
    color: var(--mc-brand);
}

.improvement-milestone.is-active {
    border-color: var(--mc-pill-dark, #141c1f);
    background: var(--mc-pill-dark, #141c1f);
    color: var(--mc-pill-dark-ink, #ffffff);
}

.improvement-milestone.is-active small {
    color: color-mix(in srgb, var(--mc-pill-dark-ink, #ffffff) 78%, transparent);
}

@media (max-width: 520px) {
    .improvement-bar {
        padding: 12px;
    }

    .improvement-milestone small {
        display: none;
    }

    .improvement-milestone {
        padding: 8px 4px;
    }
}
</style>
