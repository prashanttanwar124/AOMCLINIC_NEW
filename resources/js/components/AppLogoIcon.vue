<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { useId } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
    tight?: boolean;
};

withDefaults(defineProps<Props>(), {
    className: undefined,
    tight: false,
});

const uid = useId();
const baseGradId = `${uid}-base`;
const pearlId = `${uid}-pearl`;
const mistId = `${uid}-mist`;
const sheenId = `${uid}-sheen`;
const pebbleClipId = `${uid}-clip`;
const pulseMaskId = `${uid}-pulse`;
const pebblePath =
    'M 33.4 3.4 C 49.4 3.4 60.8 15.8 59.4 32.8 C 58.0 49.8 45.4 60.8 30.2 60.2 C 14.2 59.6 3.4 47.6 4.8 30.8 C 6.2 14.0 17.4 3.4 33.4 3.4 Z';
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        :viewBox="tight ? '3 3 58 58' : '0 0 64 64'"
        fill="none"
        :class="className"
        v-bind="$attrs"
    >
        <defs>
            <linearGradient
                :id="baseGradId"
                x1="6"
                y1="58"
                x2="58"
                y2="6"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#095c4d" />
                <stop offset="42%" stop-color="#119982" />
                <stop offset="78%" stop-color="#45d1ba" />
                <stop offset="100%" stop-color="#8ad8ea" />
            </linearGradient>
            <radialGradient
                :id="pearlId"
                cx="20"
                cy="12"
                r="28"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#fef3c7" stop-opacity="0.62" />
                <stop offset="100%" stop-color="#fef3c7" stop-opacity="0" />
            </radialGradient>
            <radialGradient
                :id="mistId"
                cx="54"
                cy="48"
                r="26"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#bae6fd" stop-opacity="0.42" />
                <stop offset="100%" stop-color="#bae6fd" stop-opacity="0" />
            </radialGradient>
            <linearGradient
                :id="sheenId"
                x1="12"
                y1="4"
                x2="48"
                y2="34"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#ffffff" stop-opacity="0.34" />
                <stop offset="100%" stop-color="#ffffff" stop-opacity="0" />
            </linearGradient>
            <clipPath :id="pebbleClipId">
                <path :d="pebblePath" />
            </clipPath>
            <mask
                :id="pulseMaskId"
                maskUnits="userSpaceOnUse"
                x="0"
                y="0"
                width="64"
                height="64"
            >
                <rect width="64" height="64" fill="#fff" />
                <path
                    d="M 12.5 32.3 C 17.8 32.0 21.0 31.8 23.0 30.8 C 24.4 30.0 25.1 28.1 27.0 22.8 L 31.7 34.4 L 36.8 20.6 C 38.6 26.8 39.4 29.8 40.8 30.8 C 42.8 31.8 46.0 32.0 51.5 32.3 L 51.5 33.1 C 46.0 33.6 42.4 34.1 40.0 33.8 C 38.4 33.5 37.6 31.8 36.5 27.6 L 31.8 43.2 L 27.2 29.4 C 25.9 32.2 25.0 33.5 23.6 33.8 C 21.2 34.1 17.8 33.6 12.5 33.1 Z"
                    fill="#000"
                />
            </mask>
        </defs>

        <g :clip-path="`url(#${pebbleClipId})`">
            <rect width="64" height="64" :fill="`url(#${baseGradId})`" />
            <rect width="64" height="64" :fill="`url(#${pearlId})`" />
            <rect width="64" height="64" :fill="`url(#${mistId})`" />
            <ellipse
                cx="26"
                cy="14"
                rx="26"
                ry="14"
                transform="rotate(-14 26 14)"
                :fill="`url(#${sheenId})`"
            />
        </g>

        <path
            :d="pebblePath"
            stroke="rgba(255,255,255,0.55)"
            stroke-width="1.25"
        />

        <path
            d="M 29 13.5 H 35 A 4 4 0 0 1 39 17.5 V 22.4 A 2.6 2.6 0 0 0 41.6 25 H 46.5 A 4 4 0 0 1 50.5 29 V 35 A 4 4 0 0 1 46.5 39 H 41.6 A 2.6 2.6 0 0 0 39 41.6 V 46.5 A 4 4 0 0 1 35 50.5 H 29 A 4 4 0 0 1 25 46.5 V 41.6 A 2.6 2.6 0 0 0 22.4 39 H 17.5 A 4 4 0 0 1 13.5 35 V 29 A 4 4 0 0 1 17.5 25 H 22.4 A 2.6 2.6 0 0 0 25 22.4 V 17.5 A 4 4 0 0 1 29 13.5 Z"
            fill="#FFFFFF"
            :mask="`url(#${pulseMaskId})`"
        />
    </svg>
</template>
