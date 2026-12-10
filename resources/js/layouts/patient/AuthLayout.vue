<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

const {
    title = '',
    description = '',
    showBlessing = false,
} = defineProps<{
    title?: string;
    description?: string;
    showBlessing?: boolean;
}>();
</script>

<template>
    <AuthLayout
        :title="title"
        :description="description"
        :show-blessing="showBlessing"
        portal="patient"
    >
        <slot />
    </AuthLayout>
</template>
