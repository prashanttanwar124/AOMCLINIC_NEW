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
    gap: 0.72rem;
    padding: 0.9rem 1rem;
    border-radius: 14px;
    border: 1.5px solid #d4e6de;
    background: linear-gradient(180deg, #fafdfb 0%, #f3f9f6 100%);
    transition: border-color 0.16s ease;
}

.improvement-bar--admin {
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    padding: 0.8rem 0.9rem;
}

.improvement-bar.is-invalid {
    border-color: #dc2626;
}

.improvement-bar__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.improvement-bar__title-wrap {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
}

.improvement-bar__label {
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    flex-wrap: wrap;
    font-size: 0.9rem;
    font-weight: 800;
    color: #13221e;
}

.improvement-bar--admin .improvement-bar__label {
    color: var(--text-color);
    font-size: 0.84rem;
}

.improvement-bar__label i {
    color: #0f766e;
    font-size: 0.88rem;
}

.improvement-bar__req {
    color: #dc2626;
    font-weight: 800;
}

.improvement-bar__opt {
    font-size: 0.7rem;
    font-weight: 700;
    padding: 0.12rem 0.5rem;
    border-radius: 999px;
    background: #e6efeb;
    color: #475569;
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.2;
}

.improvement-bar__sub {
    margin: 0;
    font-size: 0.78rem;
    color: #546b64;
}

.improvement-bar--admin .improvement-bar__sub {
    color: var(--text-color-secondary);
}

.improvement-bar__readout {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.improvement-bar__badge {
    display: inline-flex;
    align-items: center;
    gap: 0.36rem;
    padding: 0.24rem 0.68rem;
    border-radius: 999px;
    border: 1px solid transparent;
    font-size: 0.8rem;
    font-weight: 700;
    white-space: nowrap;
}

.improvement-bar__badge strong {
    font-size: 0.9rem;
    font-weight: 900;
    font-variant-numeric: tabular-nums;
}

.improvement-bar__clear {
    width: 1.7rem;
    height: 1.7rem;
    border-radius: 999px;
    border: 1px solid #d4e6de;
    background: #ffffff;
    color: #64748b;
    display: grid;
    place-items: center;
    font-size: 0.68rem;
    cursor: pointer;
    transition: all 0.14s ease;
}

.improvement-bar__clear:hover {
    border-color: #ef4444;
    color: #dc2626;
    background: #fef2f2;
}

.improvement-bar__placeholder {
    font-size: 0.76rem;
    font-weight: 700;
    color: #64748b;
    padding: 0.24rem 0.65rem;
    border-radius: 999px;
    background: #ffffff;
    border: 1px dashed #cbd5e1;
    white-space: nowrap;
    flex-shrink: 0;
    line-height: 1.2;
}

/* Tactile Slider Shell */
.improvement-bar__slider-shell {
    position: relative;
    height: 1.75rem;
    display: flex;
    align-items: center;
}

.improvement-bar__track {
    position: absolute;
    left: 0;
    right: 0;
    height: 0.62rem;
    border-radius: 999px;
    background: #e2ece8;
    overflow: hidden;
    box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.08);
    pointer-events: none;
}

.improvement-bar--admin .improvement-bar__track {
    background: color-mix(in srgb, var(--surface-border) 85%, transparent);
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
    height: 1.75rem;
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
    height: 0.62rem;
    background: transparent;
}

.improvement-bar__range::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 1.45rem;
    height: 1.45rem;
    margin-top: -0.42rem;
    border-radius: 999px;
    background: #ffffff;
    border: 3px solid var(--thumb-color, #0f766e);
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.2);
    transition:
        transform 0.12s ease,
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.improvement-bar__range:hover::-webkit-slider-thumb,
.improvement-bar__range:active::-webkit-slider-thumb {
    transform: scale(1.1);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.25);
}

.improvement-bar__range:focus-visible::-webkit-slider-thumb {
    box-shadow: 0 0 0 4px rgba(15, 118, 110, 0.24);
}

.improvement-bar__range::-moz-range-track {
    height: 0.62rem;
    background: transparent;
    border: none;
}

.improvement-bar__range::-moz-range-thumb {
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 999px;
    background: #ffffff;
    border: 3px solid var(--thumb-color, #0f766e);
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.2);
    transition: transform 0.12s ease;
}

.improvement-bar.is-unset .improvement-bar__range::-webkit-slider-thumb {
    opacity: 0.72;
}

.improvement-bar.is-unset .improvement-bar__range::-moz-range-thumb {
    opacity: 0.72;
}

/* Quick-Tap Milestone Chips */
.improvement-bar__milestones {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.4rem;
    width: 100%;
}

.improvement-milestone {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.08rem;
    width: 100%;
    min-width: 0;
    overflow: hidden;
    padding: 0.45rem 0.25rem;
    border-radius: 10px;
    border: 1.5px solid #d6e6df;
    background: #ffffff;
    color: #334155;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.14s ease;
}

.improvement-bar--admin .improvement-milestone {
    border-color: var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    border-radius: 8px;
}

.improvement-milestone strong {
    font-size: 0.84rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    line-height: 1.2;
}

.improvement-milestone small {
    font-size: 0.67rem;
    font-weight: 600;
    color: #64748b;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.improvement-milestone:hover {
    border-color: #0f766e;
    color: #0f766e;
}

.improvement-milestone.is-active {
    border-color: #0f766e;
    background: #0f766e;
    color: #ffffff;
    box-shadow: 0 4px 10px -6px rgba(15, 118, 110, 0.6);
}

.improvement-milestone.is-active small {
    color: rgba(255, 255, 255, 0.88);
}

@media (max-width: 520px) {
    .improvement-bar {
        padding: 0.8rem 0.82rem;
    }

    .improvement-milestone small {
        display: none;
    }

    .improvement-milestone {
        padding: 0.45rem 0.2rem;
    }
}
</style>
