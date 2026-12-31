<script setup lang="ts">
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import { computed, watch } from 'vue';
import { sanitizePhoneInput } from '@/lib/sanitizePhone';

export type CountryOption = {
    code: string;
    name: string;
    dial: string;
    flag: string;
    searchLabel: string;
};

const COUNTRIES: CountryOption[] = [
    { code: 'IN', name: 'India', dial: '91', flag: '🇮🇳', searchLabel: 'India IN +91' },
    { code: 'CA', name: 'Canada', dial: '1', flag: '🇨🇦', searchLabel: 'Canada CA +1' },
    { code: 'US', name: 'United States', dial: '1', flag: '🇺🇸', searchLabel: 'United States USA US +1' },
    { code: 'GB', name: 'United Kingdom', dial: '44', flag: '🇬🇧', searchLabel: 'United Kingdom UK GB +44' },
    { code: 'AE', name: 'United Arab Emirates', dial: '971', flag: '🇦🇪', searchLabel: 'United Arab Emirates UAE AE +971' },
    { code: 'AU', name: 'Australia', dial: '61', flag: '🇦🇺', searchLabel: 'Australia AU +61' },
    { code: 'SG', name: 'Singapore', dial: '65', flag: '🇸🇬', searchLabel: 'Singapore SG +65' },
    { code: 'SA', name: 'Saudi Arabia', dial: '966', flag: '🇸🇦', searchLabel: 'Saudi Arabia SA +966' },
    { code: 'QA', name: 'Qatar', dial: '974', flag: '🇶🇦', searchLabel: 'Qatar QA +974' },
    { code: 'KW', name: 'Kuwait', dial: '965', flag: '🇰🇼', searchLabel: 'Kuwait KW +965' },
    { code: 'OM', name: 'Oman', dial: '968', flag: '🇴🇲', searchLabel: 'Oman OM +968' },
    { code: 'BH', name: 'Bahrain', dial: '973', flag: '🇧🇭', searchLabel: 'Bahrain BH +973' },
    { code: 'NZ', name: 'New Zealand', dial: '64', flag: '🇳🇿', searchLabel: 'New Zealand NZ +64' },
    { code: 'DE', name: 'Germany', dial: '49', flag: '🇩🇪', searchLabel: 'Germany DE +49' },
    { code: 'FR', name: 'France', dial: '33', flag: '🇫🇷', searchLabel: 'France FR +33' },
    { code: 'NL', name: 'Netherlands', dial: '31', flag: '🇳🇱', searchLabel: 'Netherlands NL +31' },
    { code: 'IE', name: 'Ireland', dial: '353', flag: '🇮🇪', searchLabel: 'Ireland IE +353' },
    { code: 'CH', name: 'Switzerland', dial: '41', flag: '🇨🇭', searchLabel: 'Switzerland CH +41' },
    { code: 'IT', name: 'Italy', dial: '39', flag: '🇮🇹', searchLabel: 'Italy IT +39' },
    { code: 'ES', name: 'Spain', dial: '34', flag: '🇪🇸', searchLabel: 'Spain ES +34' },
    { code: 'MY', name: 'Malaysia', dial: '60', flag: '🇲🇾', searchLabel: 'Malaysia MY +60' },
    { code: 'NP', name: 'Nepal', dial: '977', flag: '🇳🇵', searchLabel: 'Nepal NP +977' },
    { code: 'LK', name: 'Sri Lanka', dial: '94', flag: '🇱🇰', searchLabel: 'Sri Lanka LK +94' },
    { code: 'BD', name: 'Bangladesh', dial: '880', flag: '🇧🇩', searchLabel: 'Bangladesh BD +880' },
    { code: 'PK', name: 'Pakistan', dial: '92', flag: '🇵🇰', searchLabel: 'Pakistan PK +92' },
    { code: 'KE', name: 'Kenya', dial: '254', flag: '🇰🇪', searchLabel: 'Kenya KE +254' },
    { code: 'ZA', name: 'South Africa', dial: '27', flag: '🇿🇦', searchLabel: 'South Africa ZA +27' },
    { code: 'JP', name: 'Japan', dial: '81', flag: '🇯🇵', searchLabel: 'Japan JP +81' },
    { code: 'HK', name: 'Hong Kong', dial: '852', flag: '🇭🇰', searchLabel: 'Hong Kong HK +852' },
    { code: 'TH', name: 'Thailand', dial: '66', flag: '🇹🇭', searchLabel: 'Thailand TH +66' },
    { code: 'MU', name: 'Mauritius', dial: '230', flag: '🇲🇺', searchLabel: 'Mauritius MU +230' },
    { code: 'FJ', name: 'Fiji', dial: '679', flag: '🇫🇯', searchLabel: 'Fiji FJ +679' },
];

const COUNTRIES_BY_DIAL_DESC = [...COUNTRIES].sort(
    (a, b) => b.dial.length - a.dial.length,
);

const props = withDefaults(
    defineProps<{
        id?: string;
        placeholder?: string;
        required?: boolean;
        autofocus?: boolean;
        disabled?: boolean;
        invalid?: boolean;
    }>(),
    {
        id: 'phone',
        placeholder: '9876543210',
        required: false,
        autofocus: false,
        disabled: false,
        invalid: false,
    },
);

const phone = defineModel<string>('phone', { default: '' });
const countryCode = defineModel<string>('countryCode', { default: 'IN' });
const callingCode = defineModel<string>('callingCode', { default: '91' });

const selectedCountry = computed<CountryOption>(() => {
    const normalizedCode = (countryCode.value || '').trim().toUpperCase();
    const byCode = COUNTRIES.find((c) => c.code === normalizedCode);

    if (byCode) {
        return byCode;
    }

    const normalizedDial = (callingCode.value || '').replace(/\D+/g, '');
    const byDial = COUNTRIES.find((c) => c.dial === normalizedDial);

    return byDial ?? COUNTRIES[0];
});

const selectedCountryCode = computed<string>({
    get: () => selectedCountry.value.code,
    set: (nextCode: string) => {
        const match = COUNTRIES.find((c) => c.code === nextCode) ?? COUNTRIES[0];
        countryCode.value = match.code;
        callingCode.value = match.dial;
    },
});

watch(
    [countryCode, callingCode],
    ([nextCode, nextDial]) => {
        const normalizedCode = (nextCode || '').trim().toUpperCase();
        const normalizedDial = (nextDial || '').replace(/\D+/g, '');

        const matchByCode = COUNTRIES.find((c) => c.code === normalizedCode);

        if (matchByCode) {
            if (normalizedDial !== matchByCode.dial) {
                callingCode.value = matchByCode.dial;
            }

            return;
        }

        const matchByDial = COUNTRIES.find((c) => c.dial === normalizedDial);

        if (matchByDial) {
            countryCode.value = matchByDial.code;
            callingCode.value = matchByDial.dial;
        } else {
            countryCode.value = 'IN';
            callingCode.value = '91';
        }
    },
    { immediate: true },
);

function applySanitizedPhone(rawValue: string): string {
    const sanitized = sanitizePhoneInput(rawValue, true);
    const trimmed = sanitized.trim();

    if (trimmed.startsWith('+')) {
        const digits = trimmed.slice(1);
        const matched = COUNTRIES_BY_DIAL_DESC.find((country) =>
            digits.startsWith(country.dial),
        );

        if (matched) {
            const remainder = digits
                .slice(matched.dial.length)
                .replace(/^[\s\-()]+/, '');

            if (remainder.length >= 6) {
                // Keep CA/US distinction if user already picked one of the +1 countries
                if (
                    !(
                        matched.dial === '1' &&
                        (countryCode.value === 'CA' ||
                            countryCode.value === 'US')
                    )
                ) {
                    countryCode.value = matched.code;
                }

                callingCode.value = matched.dial;
                phone.value = remainder;

                return remainder;
            }
        }
    }

    phone.value = sanitized;

    return sanitized;
}

function handlePhoneUpdate(nextValue: string | undefined): void {
    applySanitizedPhone(nextValue ?? '');
}

function handlePhoneNativeInput(event: Event): void {
    const target = event.target as HTMLInputElement | null;

    if (!target) {
        return;
    }

    const sanitized = applySanitizedPhone(target.value);

    if (target.value !== sanitized) {
        target.value = sanitized;
    }
}
</script>

<template>
    <div
        class="phone-number-input"
        :class="{
            'is-invalid': props.invalid,
            'is-disabled': props.disabled,
        }"
    >
        <Select
            v-model="selectedCountryCode"
            :options="COUNTRIES"
            option-label="searchLabel"
            option-value="code"
            filter
            filter-placeholder="Country or +code"
            :disabled="props.disabled"
            class="phone-number-input__country"
            :aria-label="`Country code (+${selectedCountry.dial})`"
        >
            <template #value>
                <span class="phone-country-value">
                    <span class="phone-country-flag">{{ selectedCountry.flag }}</span>
                    <span class="phone-country-dial">+{{ selectedCountry.dial }}</span>
                </span>
            </template>
            <template #option="{ option }">
                <div class="phone-country-option">
                    <span class="phone-country-flag">{{ option.flag }}</span>
                    <span class="phone-country-name">{{ option.name }}</span>
                    <span class="phone-country-option-dial">+{{ option.dial }}</span>
                </div>
            </template>
        </Select>

        <InputText
            :id="props.id"
            :model-value="phone"
            type="tel"
            inputmode="tel"
            autocomplete="tel-national"
            :required="props.required"
            :autofocus="props.autofocus"
            :disabled="props.disabled"
            :placeholder="props.placeholder"
            :invalid="props.invalid"
            fluid
            class="phone-number-input__field"
            @input="handlePhoneNativeInput"
            @update:model-value="handlePhoneUpdate"
        />
    </div>
</template>

<style scoped>
.phone-number-input {
    display: flex;
    align-items: stretch;
    width: 100%;
    min-height: 2.6rem;
    border-radius: 12px;
    background: var(--mc-input-bg, #ffffff);
    box-shadow: 0 1px 2px rgba(15, 23, 26, 0.04);
    transition:
        box-shadow 0.16s ease,
        border-color 0.16s ease;
}

.phone-number-input:focus-within {
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--mc-brand) 15%, transparent);
}

.phone-number-input__country {
    width: 5.75rem;
    flex-shrink: 0;
}

.phone-number-input :deep(.phone-number-input__country.p-select) {
    min-height: 2.6rem;
    border-start-start-radius: 12px;
    border-end-start-radius: 12px;
    border-start-end-radius: 0;
    border-end-end-radius: 0;
    border-color: var(--mc-input-border, rgba(15, 23, 26, 0.17));
    border-right: 1px solid var(--mc-line);
    background: var(--mc-subtle);
    box-shadow: none !important;
}

.phone-number-input__country :deep(.p-select-label) {
    padding-inline: 0.55rem 0.15rem;
    display: flex;
    align-items: center;
}

.phone-number-input__country :deep(.p-select-dropdown) {
    width: 1.55rem;
}

.phone-number-input__field {
    flex: 1 1 auto;
    min-width: 0;
}

.phone-number-input :deep(.phone-number-input__field.p-inputtext) {
    min-height: 2.6rem;
    border-start-start-radius: 0;
    border-end-start-radius: 0;
    border-start-end-radius: 12px;
    border-end-end-radius: 12px;
    border-color: var(--mc-input-border, rgba(15, 23, 26, 0.17));
    border-left: 0;
    background: var(--mc-input-bg, #ffffff);
    box-shadow: none !important;
}

.phone-number-input:not(.is-disabled):hover :deep(.phone-number-input__country.p-select),
.phone-number-input:not(.is-disabled):hover :deep(.phone-number-input__field.p-inputtext) {
    border-color: var(--mc-input-border-hover, rgba(15, 23, 26, 0.3));
}

.phone-number-input:focus-within :deep(.phone-number-input__country.p-select),
.phone-number-input:focus-within :deep(.phone-number-input__field.p-inputtext) {
    border-color: var(--mc-brand);
    box-shadow: none !important;
    outline: none;
}

.phone-number-input:focus-within :deep(.phone-number-input__country.p-select) {
    border-right-color: var(--mc-line);
}

.phone-number-input.is-invalid :deep(.phone-number-input__country.p-select),
.phone-number-input.is-invalid :deep(.phone-number-input__field.p-inputtext) {
    border-color: var(--p-form-field-invalid-border-color, #dc2626);
}

.phone-country-value {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-weight: 600;
    font-size: 0.84rem;
    white-space: nowrap;
}

.phone-country-flag {
    font-size: 0.95rem;
    line-height: 1;
}

.phone-country-dial {
    color: var(--text-color);
    font-variant-numeric: tabular-nums;
}

.phone-country-option {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    width: 100%;
    font-size: 0.84rem;
}

.phone-country-name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.phone-country-option-dial {
    color: var(--text-color-secondary);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    margin-left: auto;
}
</style>
