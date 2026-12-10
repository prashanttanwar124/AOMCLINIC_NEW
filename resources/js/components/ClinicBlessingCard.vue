<script setup lang="ts">
withDefaults(
    defineProps<{
        variant?: 'hero' | 'showcase' | 'compact';
    }>(),
    {
        variant: 'hero',
    },
);
</script>

<template>
    <figure
        class="clinic-blessing"
        :class="`clinic-blessing--${variant}`"
        aria-label="Clinic wellness blessing: Sarve Bhavantu Sukhinah, Sarve Santu Niramayah — May everyone be happy, May everyone be free from illness"
    >
        <div class="clinic-blessing__frame" aria-hidden="true"></div>

        <div class="clinic-blessing__inner">
            <div v-if="$slots.top" class="clinic-blessing__slot-top">
                <slot name="top" />
            </div>

            <div class="clinic-blessing__content">
                <!-- Delicate Golden Lotus Ornament -->
                <svg
                    class="clinic-blessing__lotus"
                    viewBox="0 0 64 28"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg"
                    aria-hidden="true"
                >
                    <path
                        d="M32 3C28.5 9.2 27.6 15.2 32 22.5C36.4 15.2 35.5 9.2 32 3Z"
                        stroke="currentColor"
                        stroke-width="1.4"
                        stroke-linejoin="round"
                    />
                    <path
                        d="M32 22.5C24.2 19.8 19.6 14.2 17 7.5C23.5 9.2 28.4 13.5 32 22.5Z"
                        stroke="currentColor"
                        stroke-width="1.3"
                        stroke-linejoin="round"
                    />
                    <path
                        d="M32 22.5C39.8 19.8 44.4 14.2 47 7.5C40.5 9.2 35.6 13.5 32 22.5Z"
                        stroke="currentColor"
                        stroke-width="1.3"
                        stroke-linejoin="round"
                    />
                    <path
                        d="M32 22.5C22.2 23.2 13.8 20.6 8 15.2C14.8 14.6 22.4 16.5 32 22.5Z"
                        stroke="currentColor"
                        stroke-width="1.2"
                        stroke-linejoin="round"
                        opacity="0.82"
                    />
                    <path
                        d="M32 22.5C41.8 23.2 50.2 20.6 56 15.2C49.2 14.6 41.6 16.5 32 22.5Z"
                        stroke="currentColor"
                        stroke-width="1.2"
                        stroke-linejoin="round"
                        opacity="0.82"
                    />
                    <circle cx="32" cy="25.2" r="1.4" fill="currentColor" />
                </svg>

                <blockquote class="clinic-blessing__sanskrit" lang="sa">
                    <span>॥ सर्वे भवन्तु सुखिनः</span>
                    <span>सर्वे सन्तु निरामयाः ॥</span>
                </blockquote>

                <div class="clinic-blessing__divider" aria-hidden="true">
                    <span></span>
                    <i></i>
                    <span></span>
                </div>

                <figcaption class="clinic-blessing__translation">
                    <span>May everyone be happy</span>
                    <span>May everyone be free from illness</span>
                </figcaption>
            </div>

            <div v-if="$slots.bottom" class="clinic-blessing__slot-bottom">
                <slot name="bottom" />
            </div>
        </div>
    </figure>
</template>

<style scoped>
.clinic-blessing {
    position: relative;
    margin: 0;
    border-radius: 18px;
    overflow: hidden;
    background-color: #0d5b55;
    background-image:
        radial-gradient(
            ellipse at 50% 48%,
            rgba(8, 56, 52, 0.4) 0%,
            rgba(6, 44, 41, 0.56) 100%
        ),
        url('/images/clinic-blessing-bg.webp');
    background-size: cover;
    background-position: center;
    border: 1px solid rgba(246, 227, 178, 0.34);
    box-shadow:
        0 16px 34px -18px rgba(4, 32, 30, 0.6),
        inset 0 1px 0 rgba(255, 255, 255, 0.2);
    display: flex;
    align-items: stretch;
    justify-content: center;
    text-align: center;
}

.clinic-blessing--showcase {
    border-radius: 0;
    border: none;
    box-shadow: none;
    min-height: 100%;
}

.clinic-blessing__frame {
    position: absolute;
    inset: 0.55rem;
    border-radius: 13px;
    border: 1px solid rgba(246, 227, 178, 0.24);
    pointer-events: none;
}

.clinic-blessing--showcase .clinic-blessing__frame {
    inset: 0.85rem;
    border-radius: 14px;
}

.clinic-blessing__inner {
    position: relative;
    z-index: 1;
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
}

.clinic-blessing--hero .clinic-blessing__inner {
    justify-content: center;
    padding: 1.7rem 1.4rem;
}

.clinic-blessing--showcase .clinic-blessing__inner {
    padding: 2rem 1.85rem;
    gap: 1.5rem;
}

.clinic-blessing--compact .clinic-blessing__inner {
    justify-content: center;
    padding: 1.15rem 1.05rem;
}

.clinic-blessing__slot-top,
.clinic-blessing__slot-bottom {
    width: 100%;
}

.clinic-blessing__content {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
}

.clinic-blessing--hero .clinic-blessing__content {
    gap: 0.68rem;
}

.clinic-blessing--showcase .clinic-blessing__content {
    gap: 0.82rem;
    margin: auto 0;
}

.clinic-blessing--compact .clinic-blessing__content {
    gap: 0.48rem;
}

.clinic-blessing__lotus {
    width: 3rem;
    height: auto;
    color: #f6e0a8;
    filter: drop-shadow(0 2px 6px rgba(6, 38, 35, 0.35));
}

.clinic-blessing--showcase .clinic-blessing__lotus {
    width: 3.35rem;
}

.clinic-blessing--compact .clinic-blessing__lotus {
    width: 2.3rem;
}

.clinic-blessing__sanskrit {
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    font-family:
        'Noto Serif Devanagari',
        'Kohinoor Devanagari',
        'Devanagari Sangam MN',
        'Nirmala UI',
        serif;
    font-weight: 700;
    color: #ffffff;
    line-height: 1.44;
    letter-spacing: 0.01em;
    text-shadow:
        0 2px 10px rgba(4, 34, 31, 0.58),
        0 1px 1px rgba(4, 34, 31, 0.45);
}

.clinic-blessing--hero .clinic-blessing__sanskrit {
    font-size: clamp(1.36rem, 2.05vw, 1.72rem);
}

.clinic-blessing--showcase .clinic-blessing__sanskrit {
    font-size: clamp(1.55rem, 2.25vw, 1.92rem);
}

.clinic-blessing--compact .clinic-blessing__sanskrit {
    font-size: clamp(1.16rem, 4.3vw, 1.38rem);
}

.clinic-blessing__divider {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    width: min(100%, 11.5rem);
    margin: 0.08rem 0;
}

.clinic-blessing__divider span {
    flex: 1;
    height: 1px;
    background: linear-gradient(
        90deg,
        transparent,
        rgba(246, 224, 168, 0.72),
        transparent
    );
}

.clinic-blessing__divider i {
    width: 0.34rem;
    height: 0.34rem;
    border-radius: 999px;
    background: #f6e0a8;
    box-shadow: 0 0 8px rgba(246, 224, 168, 0.7);
}

.clinic-blessing__translation {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    color: #ecfdf5;
    font-weight: 600;
    letter-spacing: 0.01em;
    text-shadow: 0 1px 6px rgba(4, 34, 31, 0.5);
}

.clinic-blessing--hero .clinic-blessing__translation {
    font-size: 0.89rem;
    line-height: 1.48;
}

.clinic-blessing--showcase .clinic-blessing__translation {
    font-size: 0.96rem;
    line-height: 1.52;
}

.clinic-blessing--compact .clinic-blessing__translation {
    font-size: 0.81rem;
    line-height: 1.42;
}
</style>
