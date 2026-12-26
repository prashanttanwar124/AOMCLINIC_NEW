<script setup lang="ts">
import { Package, Search, Trash2 } from '@lucide/vue';
import AutoComplete from 'primevue/autocomplete';
import Tag from 'primevue/tag';
import { computed, ref } from 'vue';
import { search as searchMedicinesAction } from '@/actions/App/Http/Controllers/Admin/MedicineController';
import http from '@/lib/http';

export type MedicineSearchOption = {
    id: string;
    label: string;
    name: string;
    category: string;
    sizeName: string;
    stock?: number;
};

export type MedicineDisplayInput =
    | string
    | {
          id?: string | number | null;
          label?: string | null;
          name?: string | null;
          category?: string | null;
          size?: string | null;
          sizeName?: string | null;
      };

type NormalizedMedicineRow = {
    name: string;
    category: string;
    size: string;
};

type MedicineAutocompleteOption = MedicineSearchOption & {
    displayName: string;
    displayCategory: string;
    displayLabel: string;
};

const props = withDefaults(
    defineProps<{
        items: MedicineDisplayInput[];
        inputId?: string;
        placeholder?: string;
        emptyText?: string;
        invalid?: boolean;
        disabled?: boolean;
        variant?: 'panel' | 'field';
    }>(),
    {
        inputId: undefined,
        placeholder: 'Search & add medicine from inventory...',
        emptyText: 'No medicines added yet. Search above to add from inventory.',
        invalid: false,
        disabled: false,
        variant: 'field',
    },
);

const emit = defineEmits<{
    select: [option: MedicineSearchOption];
    remove: [index: number];
}>();

const searchInput = ref<MedicineAutocompleteOption | string | null>(null);
const suggestions = ref<MedicineAutocompleteOption[]>([]);
let searchSeq = 0;

function hasDisplayPotency(category?: string | null): boolean {
    const trimmed = (category ?? '').trim();

    return trimmed !== '' && trimmed !== '0';
}

function toAutocompleteOption(
    option: MedicineSearchOption,
): MedicineAutocompleteOption {
    const parts = (option.label ?? '')
        .split('|')
        .map((segment) => segment.trim());
    const displayName = (option.name || parts[0] || '').trim().toUpperCase();
    const displayCategory = (option.category || parts[1] || '').trim();
    const displayLabel = hasDisplayPotency(displayCategory)
        ? `${displayName} | ${displayCategory}`
        : displayName;

    return {
        ...option,
        displayName,
        displayCategory,
        displayLabel,
    };
}

function normalizeDisplayItem(
    raw: MedicineDisplayInput,
): NormalizedMedicineRow {
    if (typeof raw === 'string') {
        const parts = raw.split('|').map((segment) => segment.trim());

        return {
            name: parts[0] || raw.trim(),
            category: parts[1] || '',
            size: parts[2] || '',
        };
    }

    const labelParts = String(raw.label ?? '')
        .split('|')
        .map((segment) => segment.trim());

    return {
        name: (raw.name ?? '').trim() || labelParts[0] || '',
        category: (raw.category ?? '').trim() || labelParts[1] || '',
        size:
            (raw.size ?? raw.sizeName ?? '').trim() ||
            labelParts[2] ||
            '',
    };
}

const displayRows = computed<NormalizedMedicineRow[]>(() =>
    (props.items ?? []).map((item) => normalizeDisplayItem(item)),
);

async function handleComplete(event: { query: string }): Promise<void> {
    const seq = ++searchSeq;
    const query = event.query.trim();

    try {
        const { data } = await http.get<MedicineSearchOption[]>(
            searchMedicinesAction({ query: { query } }).url,
        );

        if (seq !== searchSeq) {
            return;
        }

        suggestions.value = Array.isArray(data)
            ? data.map((option) => toAutocompleteOption(option))
            : [];
    } catch {
        if (seq === searchSeq) {
            suggestions.value = [];
        }
    }
}

function handleOptionSelect(event: {
    value: MedicineAutocompleteOption;
}): void {
    const option = event.value;

    if (!option || typeof option !== 'object') {
        return;
    }

    emit('select', {
        id: option.id,
        label: option.label,
        name: option.name,
        category: option.category,
        sizeName: option.sizeName,
        stock: option.stock,
    });
    searchInput.value = null;
}

function handleRemove(index: number): void {
    if (props.disabled) {
        return;
    }

    emit('remove', index);
}
</script>

<template>
    <div
        class="med-sel"
        :class="[
            `med-sel--${variant}`,
            { 'is-invalid': invalid, 'is-disabled': disabled },
        ]"
    >
        <div class="med-sel__search-strip">
            <div class="med-sel__search-box">
                <Search
                    :size="15"
                    :stroke-width="1.65"
                    class="med-sel__search-icon"
                    aria-hidden="true"
                />
                <AutoComplete
                    :input-id="inputId"
                    v-model="searchInput"
                    :suggestions="suggestions"
                    option-label="displayLabel"
                    dropdown
                    fluid
                    :disabled="disabled"
                    :invalid="invalid"
                    :placeholder="placeholder"
                    class="med-sel__autocomplete"
                    @complete="handleComplete"
                    @option-select="handleOptionSelect"
                >
                    <template #option="slotProps">
                        <div class="med-sel__option">
                            <div class="med-sel__option-main">
                                <span class="med-sel__option-label">
                                    {{ slotProps.option.displayName }}
                                </span>
                                <span
                                    v-if="
                                        hasDisplayPotency(
                                            slotProps.option.displayCategory,
                                        )
                                    "
                                    class="med-sel__potency"
                                >
                                    {{ slotProps.option.displayCategory }}
                                </span>
                            </div>
                            <Tag
                                v-if="slotProps.option.stock !== undefined"
                                :value="`Stock: ${slotProps.option.stock}`"
                                :severity="
                                    slotProps.option.stock <= 0
                                        ? 'danger'
                                        : slotProps.option.stock < 10
                                          ? 'warn'
                                          : 'success'
                                "
                            />
                        </div>
                    </template>
                </AutoComplete>
            </div>
            <slot name="error" />
        </div>

        <div v-if="displayRows.length === 0" class="med-sel__empty">
            <Package :size="22" :stroke-width="1.5" aria-hidden="true" />
            <p>{{ emptyText }}</p>
        </div>

        <div v-else class="med-sel__list">
            <div
                v-for="(med, idx) in displayRows"
                :key="`${idx}-${med.name}-${med.category}-${med.size}`"
                class="med-sel__card"
            >
                <div class="med-sel__card-main">
                    <span class="med-sel__index">
                        {{ String(idx + 1).padStart(2, '0') }}
                    </span>
                    <div class="med-sel__details">
                        <strong class="med-sel__name">
                            {{ med.name }}
                        </strong>
                        <span
                            v-if="hasDisplayPotency(med.category)"
                            class="med-sel__potency"
                        >
                            {{ med.category }}
                        </span>
                    </div>
                </div>

                <button
                    v-if="!disabled"
                    type="button"
                    class="med-sel__remove"
                    title="Remove medicine"
                    aria-label="Remove medicine"
                    @click="handleRemove(idx)"
                >
                    <Trash2 :size="15" :stroke-width="1.65" />
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.med-sel {
    display: flex;
    flex-direction: column;
    width: 100%;
    min-width: 0;
}

.med-sel--field {
    border-radius: 12px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    overflow: hidden;
    transition: border-color 0.15s ease;
}

.med-sel--field.is-invalid {
    border-color: var(--p-red-500, #ef4444);
}

.med-sel__search-strip {
    padding: 0.9rem 1.25rem;
    border-bottom: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 45%,
        var(--surface-card)
    );
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.med-sel--field .med-sel__search-strip {
    padding: 0.7rem 0.85rem;
}

.med-sel__search-box {
    position: relative;
    width: 100%;
}

.med-sel__search-icon {
    position: absolute;
    left: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-secondary-color);
    pointer-events: none;
    z-index: 2;
}

.med-sel__autocomplete :deep(.p-autocomplete-input) {
    padding-left: 2.3rem !important;
}

.med-sel__option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    gap: 0.75rem;
}

.med-sel__option-main {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
    min-width: 0;
    flex: 1;
}

.med-sel__option-label {
    font-weight: 700;
    font-size: 0.85rem;
    word-break: break-word;
}

.med-sel__list {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 1rem 1.25rem;
    background: var(--surface-card);
}

.med-sel--field .med-sel__list {
    padding: 0.7rem 0.85rem;
    gap: 0.48rem;
}

.med-sel__card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
    padding: 0.78rem 0.95rem;
    border-radius: 12px;
    border: 1px solid var(--surface-border);
    background: color-mix(
        in srgb,
        var(--surface-ground) 35%,
        var(--surface-card)
    );
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.med-sel--field .med-sel__card {
    padding: 0.62rem 0.8rem;
    border-radius: 10px;
}

.med-sel__card:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 32%,
        var(--surface-border)
    );
    background: var(--surface-card);
}

.med-sel__card-main {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    flex: 1;
}

.med-sel__index {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 9px;
    background: color-mix(
        in srgb,
        var(--primary-color) 12%,
        var(--surface-card)
    );
    color: var(--primary-color);
    font-size: 0.74rem;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    font-variant-numeric: tabular-nums;
}

.med-sel--field .med-sel__index {
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 8px;
    font-size: 0.72rem;
}

.med-sel__details {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
    min-width: 0;
}

.med-sel__name {
    font-size: 0.95rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
    word-break: break-word;
}

.med-sel--field .med-sel__name {
    font-size: 0.88rem;
}

.med-sel__potency {
    display: inline-flex;
    align-items: center;
    padding: 0.14rem 0.55rem;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 24%, var(--surface-border));
    color: var(--primary-color);
}

.med-sel__remove {
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 9px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: all 0.15s ease;
}

.med-sel__remove:hover {
    background: color-mix(in srgb, #ef4444 10%, var(--surface-card));
    border-color: color-mix(in srgb, #ef4444 28%, transparent);
    color: #dc2626;
}

.med-sel__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 2rem 1.25rem;
    text-align: center;
    color: var(--text-secondary-color);
}

.med-sel--field .med-sel__empty {
    padding: 1.15rem 1rem;
    flex-direction: row;
    gap: 0.55rem;
}

.med-sel__empty p {
    margin: 0;
    font-size: 0.84rem;
    max-width: 24rem;
    line-height: 1.45;
}

.med-sel--field .med-sel__empty p {
    font-size: 0.8rem;
    max-width: none;
    text-align: left;
}
</style>
