<script setup lang="ts">
import Password from 'primevue/password';
import { computed, ref, useAttrs } from 'vue';

defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        disableAutofill?: boolean;
        inputProps?: Record<string, unknown>;
    }>(),
    {
        disableAutofill: false,
        inputProps: undefined,
    },
);

const attrs = useAttrs();
const isAutofillUnlocked = ref(false);

const unlockInput = (event: Event): void => {
    isAutofillUnlocked.value = true;

    const target = event.target as HTMLInputElement | null;

    if (target?.hasAttribute('readonly')) {
        target.removeAttribute('readonly');
    }
};

const relockIfEmpty = (event: Event): void => {
    const target = event.target as HTMLInputElement | null;

    if (target && target.value === '') {
        isAutofillUnlocked.value = false;
    }
};

const resolvedInputProps = computed<Record<string, unknown> | undefined>(() => {
    if (!props.disableAutofill) {
        return props.inputProps;
    }

    return {
        autocomplete: 'new-password',
        'data-lpignore': 'true',
        'data-1p-ignore': 'true',
        'data-bwignore': 'true',
        readonly: !isAutofillUnlocked.value,
        onPointerdown: unlockInput,
        onTouchstart: unlockInput,
        onFocus: unlockInput,
        onBlur: relockIfEmpty,
        ...(props.inputProps ?? {}),
    };
});
</script>

<template>
    <Password
        v-bind="attrs"
        :input-props="resolvedInputProps"
        toggle-mask
        :feedback="false"
        fluid
    />
</template>
