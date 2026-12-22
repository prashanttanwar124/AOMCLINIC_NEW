<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { useId } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

const gradientId = `meraclinic-cross-bg-${useId()}`;
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        fill="none"
        :class="className"
        v-bind="$attrs"
    >
        <defs>
            <linearGradient
                :id="gradientId"
                x1="4"
                y1="4"
                x2="60"
                y2="60"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#0D8470" />
                <stop offset="100%" stop-color="#06483C" />
            </linearGradient>
        </defs>
        <rect
            x="2"
            y="2"
            width="60"
            height="60"
            rx="16"
            :fill="`url(#${gradientId})`"
        />
        <rect
            x="2.5"
            y="2.5"
            width="59"
            height="59"
            rx="15.5"
            stroke="#ffffff"
            stroke-opacity="0.16"
        />
        <rect
            x="26.5"
            y="11"
            width="11"
            height="16.5"
            rx="5.5"
            fill="#FFFFFF"
        />
        <rect
            x="26.5"
            y="36.5"
            width="11"
            height="16.5"
            rx="5.5"
            fill="#FFFFFF"
        />
        <rect
            x="11"
            y="26.5"
            width="16.5"
            height="11"
            rx="5.5"
            fill="#FFFFFF"
        />
        <rect
            x="36.5"
            y="26.5"
            width="16.5"
            height="11"
            rx="5.5"
            fill="#7CEFD9"
        />
    </svg>
</template>
