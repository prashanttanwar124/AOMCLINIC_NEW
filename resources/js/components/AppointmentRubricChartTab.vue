<script setup lang="ts">
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    destroy as destroyRubricChartAction,
    index as listRubricChartsAction,
    store as storeRubricChartAction,
    update as updateRubricChartAction,
} from '@/actions/App/Http/Controllers/Admin/AppointmentRubricChartController';
import http, { extractErrors, pushToast } from '@/lib/http';

export type RubricChartItem = {
    id: number;
    appointmentId: number;
    originalName: string;
    caption: string | null;
    mimeType: string;
    fileSize: number;
    fileSizeLabel: string;
    url: string;
    downloadUrl: string;
    uploadedByName: string | null;
    createdAtLabel: string | null;
};

const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB
const ALLOWED_MIME_TYPES = new Set([
    'image/jpeg',
    'image/jpg',
    'image/png',
    'image/webp',
    'image/gif',
]);

const props = defineProps<{
    appointmentId: number;
    appointmentDateLabel?: string | null;
    isActive: boolean;
}>();

const emit = defineEmits<{
    (e: 'count-change', payload: { appointmentId: number; count: number }): void;
}>();

const toast = useToast();

const charts = ref<RubricChartItem[]>([]);
const loading = ref(false);
const loadError = ref<string | null>(null);
const uploadError = ref<string | null>(null);
const uploading = ref(false);
const uploadProgress = ref(0);
const uploadingCount = ref(0);
const isDragOver = ref(false);
const fileInputRef = ref<HTMLInputElement | null>(null);

// Inline caption edit state
const editingCaptionId = ref<number | null>(null);
const editingCaptionValue = ref('');
const savingCaptionId = ref<number | null>(null);

// Inline two-step delete confirm state
const confirmingDeleteId = ref<number | null>(null);
const deletingId = ref<number | null>(null);

// Full-screen lightbox viewer state
const lightboxIndex = ref<number | null>(null);
const zoomScale = ref(1);
const rotationDeg = ref(0);
const panOffset = ref({ x: 0, y: 0 });
const isPanning = ref(false);
const panStart = ref({ x: 0, y: 0 });

let fetchRequestToken = 0;

const lightboxChart = computed<RubricChartItem | null>(() => {
    if (lightboxIndex.value === null) {
        return null;
    }

    return charts.value[lightboxIndex.value] ?? null;
});

const zoomPercent = computed(() => Math.round(zoomScale.value * 100));

const stageImageStyle = computed(() => ({
    transform: `translate(${panOffset.value.x}px, ${panOffset.value.y}px) scale(${zoomScale.value}) rotate(${rotationDeg.value}deg)`,
    cursor: zoomScale.value > 1 ? (isPanning.value ? 'grabbing' : 'grab') : 'zoom-in',
}));

async function fetchCharts(appointmentId: number): Promise<void> {
    const token = ++fetchRequestToken;
    loading.value = true;
    loadError.value = null;

    try {
        const { data } = await http.get(listRubricChartsAction(appointmentId).url);

        if (token !== fetchRequestToken) {
            return;
        }

        const list = Array.isArray(data?.charts) ? (data.charts as RubricChartItem[]) : [];
        charts.value = list;
        emit('count-change', { appointmentId, count: list.length });
    } catch {
        if (token !== fetchRequestToken) {
            return;
        }

        charts.value = [];
        loadError.value = 'Could not load rubric chart images.';
    } finally {
        if (token === fetchRequestToken) {
            loading.value = false;
        }
    }
}

watch(
    () => props.appointmentId,
    (appointmentId) => {
        editingCaptionId.value = null;
        confirmingDeleteId.value = null;
        uploadError.value = null;
        closeLightbox();

        if (!appointmentId) {
            charts.value = [];

            return;
        }

        void fetchCharts(appointmentId);
    },
    { immediate: true },
);

function openFilePicker(): void {
    if (uploading.value) {
        return;
    }

    fileInputRef.value?.click();
}

function handleFileInputChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const selected = input.files ? Array.from(input.files) : [];
    input.value = '';

    if (selected.length > 0) {
        void uploadFiles(selected);
    }
}

function handleDragEnter(event: DragEvent): void {
    event.preventDefault();
    isDragOver.value = true;
}

function handleDragOver(event: DragEvent): void {
    event.preventDefault();

    if (!isDragOver.value) {
        isDragOver.value = true;
    }
}

function handleDragLeave(event: DragEvent): void {
    event.preventDefault();
    const current = event.currentTarget as HTMLElement | null;
    const related = event.relatedTarget as Node | null;

    if (current && related && current.contains(related)) {
        return;
    }

    isDragOver.value = false;
}

function handleDrop(event: DragEvent): void {
    event.preventDefault();
    isDragOver.value = false;

    const dropped = event.dataTransfer?.files
        ? Array.from(event.dataTransfer.files)
        : [];

    if (dropped.length > 0) {
        void uploadFiles(dropped);
    }
}

async function uploadFiles(rawFiles: File[]): Promise<void> {
    if (uploading.value || !props.appointmentId) {
        return;
    }

    uploadError.value = null;

    const validFiles: File[] = [];
    const rejectedMessages: string[] = [];

    for (const file of rawFiles) {
        const mime = (file.type || '').toLowerCase();

        if (mime && !ALLOWED_MIME_TYPES.has(mime)) {
            rejectedMessages.push(`${file.name}: only JPG, PNG, WebP, or GIF images are allowed.`);
            continue;
        }

        if (file.size > MAX_FILE_SIZE_BYTES) {
            rejectedMessages.push(`${file.name}: exceeds the 10 MB limit.`);
            continue;
        }

        validFiles.push(file);
    }

    if (validFiles.length > 10) {
        rejectedMessages.push('You can upload up to 10 images at a time. Only the first 10 were queued.');
        validFiles.splice(10);
    }

    if (rejectedMessages.length > 0) {
        uploadError.value = rejectedMessages[0];
    }

    if (validFiles.length === 0) {
        return;
    }

    const formData = new FormData();
    validFiles.forEach((file, idx) => {
        const fileName =
            file.name && file.name.trim() !== ''
                ? file.name
                : `rubric-chart-${Date.now()}-${idx + 1}.png`;
        formData.append('images[]', file, fileName);
    });

    const targetAppointmentId = props.appointmentId;
    uploading.value = true;
    uploadingCount.value = validFiles.length;
    uploadProgress.value = 0;

    try {
        const { data } = await http.post(
            storeRubricChartAction(targetAppointmentId).url,
            formData,
            {
                headers: {
                    'Content-Type': 'multipart/form-data',
                },
                onUploadProgress: (progressEvent) => {
                    if (progressEvent.total && progressEvent.total > 0) {
                        uploadProgress.value = Math.min(
                            99,
                            Math.round((progressEvent.loaded / progressEvent.total) * 100),
                        );
                    }
                },
            },
        );

        uploadProgress.value = 100;

        if (targetAppointmentId === props.appointmentId) {
            const added = Array.isArray(data?.charts)
                ? (data.charts as RubricChartItem[])
                : [];
            charts.value = [...added, ...charts.value];
            const totalCount =
                typeof data?.totalCount === 'number'
                    ? data.totalCount
                    : charts.value.length;
            emit('count-change', {
                appointmentId: targetAppointmentId,
                count: totalCount,
            });
        }

        pushToast(toast, data?.toast);
    } catch (error) {
        const errors = extractErrors(error);
        const firstError = Object.values(errors)[0];
        uploadError.value =
            firstError || 'Could not upload rubric chart image. Please try again.';
        pushToast(toast, {
            type: 'error',
            message: uploadError.value,
        });
    } finally {
        uploading.value = false;
        uploadingCount.value = 0;
        uploadProgress.value = 0;
    }
}

function startEditCaption(chart: RubricChartItem): void {
    confirmingDeleteId.value = null;
    editingCaptionId.value = chart.id;
    editingCaptionValue.value = chart.caption ?? '';
}

function cancelEditCaption(): void {
    editingCaptionId.value = null;
    editingCaptionValue.value = '';
}

async function saveCaption(chart: RubricChartItem): Promise<void> {
    if (savingCaptionId.value !== null) {
        return;
    }

    savingCaptionId.value = chart.id;

    try {
        const { data } = await http.patch(
            updateRubricChartAction({
                appointment: chart.appointmentId,
                rubricChart: chart.id,
            }).url,
            {
                caption: editingCaptionValue.value.trim() || null,
            },
        );

        if (data?.chart) {
            charts.value = charts.value.map((item) =>
                item.id === chart.id ? (data.chart as RubricChartItem) : item,
            );
        }

        editingCaptionId.value = null;
        editingCaptionValue.value = '';
        pushToast(toast, data?.toast);
    } catch (error) {
        const errors = extractErrors(error);
        pushToast(toast, {
            type: 'error',
            message: Object.values(errors)[0] || 'Could not save note.',
        });
    } finally {
        savingCaptionId.value = null;
    }
}

async function confirmDeleteChart(chart: RubricChartItem): Promise<void> {
    if (deletingId.value !== null) {
        return;
    }

    deletingId.value = chart.id;

    try {
        const { data } = await http.delete(
            destroyRubricChartAction({
                appointment: chart.appointmentId,
                rubricChart: chart.id,
            }).url,
        );

        const removedIdx = charts.value.findIndex((item) => item.id === chart.id);
        charts.value = charts.value.filter((item) => item.id !== chart.id);
        confirmingDeleteId.value = null;

        if (lightboxIndex.value !== null) {
            if (charts.value.length === 0) {
                closeLightbox();
            } else if (removedIdx !== -1 && lightboxIndex.value >= charts.value.length) {
                lightboxIndex.value = charts.value.length - 1;
                resetViewTransform();
            }
        }

        const totalCount =
            typeof data?.totalCount === 'number'
                ? data.totalCount
                : charts.value.length;
        emit('count-change', {
            appointmentId: chart.appointmentId,
            count: totalCount,
        });
        pushToast(toast, data?.toast);
    } catch {
        pushToast(toast, {
            type: 'error',
            message: 'Could not delete rubric chart image.',
        });
    } finally {
        deletingId.value = null;
    }
}

function resetViewTransform(): void {
    zoomScale.value = 1;
    rotationDeg.value = 0;
    panOffset.value = { x: 0, y: 0 };
    isPanning.value = false;
}

function openLightbox(index: number): void {
    lightboxIndex.value = index;
    resetViewTransform();
}

function closeLightbox(): void {
    lightboxIndex.value = null;
    resetViewTransform();
}

function stepLightbox(delta: number): void {
    if (lightboxIndex.value === null || charts.value.length <= 1) {
        return;
    }

    lightboxIndex.value =
        (lightboxIndex.value + delta + charts.value.length) % charts.value.length;
    resetViewTransform();
}

function zoomBy(delta: number): void {
    const next = Math.max(0.5, Math.min(3.5, Number((zoomScale.value + delta).toFixed(2))));
    zoomScale.value = next;

    if (next <= 1) {
        panOffset.value = { x: 0, y: 0 };
    }
}

function rotateRight(): void {
    rotationDeg.value = (rotationDeg.value + 90) % 360;
}

function handleStageWheel(event: WheelEvent): void {
    event.preventDefault();
    zoomBy(event.deltaY < 0 ? 0.25 : -0.25);
}

function handleStageImageClick(): void {
    if (zoomScale.value <= 1) {
        zoomScale.value = 1.75;
    }
}

function handlePanStart(event: PointerEvent): void {
    if (zoomScale.value <= 1) {
        return;
    }

    event.preventDefault();
    isPanning.value = true;
    panStart.value = {
        x: event.clientX - panOffset.value.x,
        y: event.clientY - panOffset.value.y,
    };
}

function handlePanMove(event: PointerEvent): void {
    if (!isPanning.value) {
        return;
    }

    panOffset.value = {
        x: event.clientX - panStart.value.x,
        y: event.clientY - panStart.value.y,
    };
}

function handlePanEnd(): void {
    isPanning.value = false;
}

function handleWindowPaste(event: ClipboardEvent): void {
    if (!props.isActive || lightboxIndex.value !== null) {
        return;
    }

    const activeEl = document.activeElement;

    if (
        activeEl instanceof HTMLInputElement ||
        activeEl instanceof HTMLTextAreaElement ||
        (activeEl instanceof HTMLElement && activeEl.isContentEditable)
    ) {
        return;
    }

    const items = event.clipboardData?.items;

    if (!items) {
        return;
    }

    const pastedImages: File[] = [];

    for (const item of Array.from(items)) {
        if (item.kind === 'file' && item.type.startsWith('image/')) {
            const file = item.getAsFile();

            if (file) {
                pastedImages.push(file);
            }
        }
    }

    if (pastedImages.length > 0) {
        event.preventDefault();
        void uploadFiles(pastedImages);
    }
}

function handleWindowKeydown(event: KeyboardEvent): void {
    if (lightboxIndex.value === null) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closeLightbox();
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        stepLightbox(-1);
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        stepLightbox(1);
    } else if (event.key === '+' || event.key === '=') {
        event.preventDefault();
        zoomBy(0.25);
    } else if (event.key === '-') {
        event.preventDefault();
        zoomBy(-0.25);
    } else if (event.key === '0') {
        event.preventDefault();
        resetViewTransform();
    } else if (event.key.toLowerCase() === 'r') {
        event.preventDefault();
        rotateRight();
    }
}

onMounted(() => {
    window.addEventListener('paste', handleWindowPaste);
    window.addEventListener('keydown', handleWindowKeydown, true);
    window.addEventListener('pointermove', handlePanMove);
    window.addEventListener('pointerup', handlePanEnd);
});

onBeforeUnmount(() => {
    window.removeEventListener('paste', handleWindowPaste);
    window.removeEventListener('keydown', handleWindowKeydown, true);
    window.removeEventListener('pointermove', handlePanMove);
    window.removeEventListener('pointerup', handlePanEnd);
});
</script>

<template>
    <div class="rubric-chart-tab">
        <header class="rubric-chart-header">
            <div class="rubric-chart-header__title-group">
                <h4>Rubric Chart Images</h4>
                <span v-if="charts.length > 0" class="rubric-chart-count-pill">
                    {{ charts.length }}
                    {{ charts.length === 1 ? 'image' : 'images' }}
                </span>
                <span v-if="appointmentDateLabel" class="rubric-chart-date-pill">
                    <i class="pi pi-calendar"></i>
                    {{ appointmentDateLabel }}
                </span>
            </div>

            <div class="rubric-chart-header__actions">
                <Button
                    type="button"
                    size="small"
                    icon="pi pi-upload"
                    label="Upload Image"
                    :loading="uploading"
                    @click="openFilePicker"
                />
            </div>
        </header>

        <input
            ref="fileInputRef"
            type="file"
            accept="image/jpeg,image/png,image/webp,image/gif"
            multiple
            class="rubric-hidden-input"
            @change="handleFileInputChange"
        />

        <!-- Adaptive Dropzone: spacious when empty, sleek compact strip when charts exist -->
        <div
            class="rubric-dropzone"
            :class="{
                'is-compact': charts.length > 0,
                'is-drag-over': isDragOver,
                'is-uploading': uploading,
            }"
            role="button"
            tabindex="0"
            aria-label="Upload rubric chart images"
            @click="openFilePicker"
            @keydown.enter.prevent="openFilePicker"
            @keydown.space.prevent="openFilePicker"
            @dragenter="handleDragEnter"
            @dragover="handleDragOver"
            @dragleave="handleDragLeave"
            @drop="handleDrop"
        >
            <template v-if="uploading">
                <div class="rubric-upload-progress">
                    <div class="rubric-upload-progress__row">
                        <span class="rubric-upload-progress__label">
                            <i class="pi pi-spin pi-spinner"></i>
                            Uploading {{ uploadingCount }}
                            {{ uploadingCount === 1 ? 'rubric chart' : 'rubric charts' }}…
                        </span>
                        <span class="rubric-upload-progress__pct">
                            {{ uploadProgress }}%
                        </span>
                    </div>
                    <div class="rubric-upload-progress__track">
                        <div
                            class="rubric-upload-progress__fill"
                            :style="{ width: `${Math.max(8, uploadProgress)}%` }"
                        ></div>
                    </div>
                </div>
            </template>

            <template v-else-if="charts.length > 0">
                <div class="rubric-dropzone-compact">
                    <span class="rubric-dropzone-compact__icon">
                        <i class="pi pi-cloud-upload"></i>
                    </span>
                    <div class="rubric-dropzone-compact__copy">
                        <strong>
                            {{
                                isDragOver
                                    ? 'Release to upload rubric chart'
                                    : 'Add more rubric chart images'
                            }}
                        </strong>
                        <span>
                            Drag &amp; drop, browse files, or paste screenshot
                            <kbd>Ctrl+V</kbd>
                        </span>
                    </div>
                </div>
            </template>

            <template v-else>
                <div class="rubric-dropzone-empty">
                    <div class="rubric-dropzone-empty__badge">
                        <i class="pi pi-images"></i>
                    </div>
                    <div class="rubric-dropzone-empty__copy">
                        <h5>
                            {{
                                isDragOver
                                    ? 'Drop to upload rubric chart'
                                    : 'Upload Rubric Chart Image'
                            }}
                        </h5>
                        <p>
                            Drag &amp; drop repertorization sheets here, click to browse,
                            or paste a screenshot with <kbd>Ctrl+V</kbd> / <kbd>⌘V</kbd>
                        </p>
                    </div>
                    <div class="rubric-dropzone-empty__meta">
                        <span>JPG · PNG · WebP · GIF</span>
                        <span>Up to 10 MB each</span>
                        <span>Multiple images</span>
                    </div>
                </div>
            </template>
        </div>

        <div v-if="uploadError" class="rubric-alert rubric-alert--error">
            <i class="pi pi-exclamation-circle"></i>
            <span>{{ uploadError }}</span>
            <button
                type="button"
                class="rubric-alert__close"
                aria-label="Dismiss error"
                @click="uploadError = null"
            >
                <i class="pi pi-times"></i>
            </button>
        </div>

        <!-- Loading Skeletons -->
        <div v-if="loading" class="rubric-gallery-grid">
            <div v-for="n in 2" :key="n" class="rubric-skeleton-card">
                <div class="rubric-skeleton-card__media"></div>
                <div class="rubric-skeleton-card__body">
                    <div class="rubric-skeleton-card__line"></div>
                    <div class="rubric-skeleton-card__line rubric-skeleton-card__line--short"></div>
                </div>
            </div>
        </div>

        <!-- Load Error -->
        <div v-else-if="loadError" class="rubric-load-error">
            <i class="pi pi-exclamation-triangle"></i>
            <p>{{ loadError }}</p>
            <Button
                type="button"
                size="small"
                severity="secondary"
                outlined
                icon="pi pi-refresh"
                label="Retry"
                @click="fetchCharts(appointmentId)"
            />
        </div>

        <!-- Uploaded Charts Gallery -->
        <div v-else-if="charts.length > 0" class="rubric-gallery-grid">
            <article
                v-for="(chart, idx) in charts"
                :key="chart.id"
                class="rubric-card"
            >
                <div
                    class="rubric-card__media"
                    role="button"
                    tabindex="0"
                    :aria-label="`Inspect ${chart.caption || chart.originalName}`"
                    @click="openLightbox(idx)"
                    @keydown.enter.prevent="openLightbox(idx)"
                >
                    <img
                        :src="chart.url"
                        :alt="chart.caption || chart.originalName"
                        loading="lazy"
                        class="rubric-card__img"
                    />
                    <div class="rubric-card__overlay">
                        <span class="rubric-card__zoom-pill">
                            <i class="pi pi-search-plus"></i>
                            Zoom &amp; Inspect
                        </span>
                    </div>
                </div>

                <div class="rubric-card__body">
                    <div
                        v-if="editingCaptionId === chart.id"
                        class="rubric-caption-editor"
                    >
                        <InputText
                            v-model="editingCaptionValue"
                            size="small"
                            placeholder="Add note (e.g. Mind rubrics, Synthesis page 1)"
                            maxlength="255"
                            class="rubric-caption-editor__input"
                            @keydown.enter.prevent="saveCaption(chart)"
                            @keydown.esc.prevent="cancelEditCaption"
                        />
                        <div class="rubric-caption-editor__actions">
                            <Button
                                type="button"
                                size="small"
                                icon="pi pi-check"
                                label="Save"
                                :loading="savingCaptionId === chart.id"
                                @click="saveCaption(chart)"
                            />
                            <Button
                                type="button"
                                size="small"
                                severity="secondary"
                                text
                                label="Cancel"
                                :disabled="savingCaptionId === chart.id"
                                @click="cancelEditCaption"
                            />
                        </div>
                    </div>

                    <div v-else class="rubric-card__title-row">
                        <div class="rubric-card__title-wrap">
                            <strong
                                class="rubric-card__title"
                                :title="chart.caption || chart.originalName"
                            >
                                {{ chart.caption || chart.originalName }}
                            </strong>
                            <span
                                v-if="chart.caption"
                                class="rubric-card__filename"
                                :title="chart.originalName"
                            >
                                {{ chart.originalName }}
                            </span>
                        </div>
                        <button
                            type="button"
                            class="rubric-icon-btn"
                            :title="chart.caption ? 'Edit note' : 'Add note'"
                            @click="startEditCaption(chart)"
                        >
                            <i class="pi pi-pencil"></i>
                        </button>
                    </div>

                    <div class="rubric-card__footer">
                        <div class="rubric-card__meta">
                            <span>{{ chart.fileSizeLabel }}</span>
                            <span v-if="chart.createdAtLabel">·</span>
                            <span v-if="chart.createdAtLabel">{{
                                chart.createdAtLabel
                            }}</span>
                        </div>

                        <div
                            v-if="confirmingDeleteId === chart.id"
                            class="rubric-delete-confirm"
                        >
                            <span>Remove?</span>
                            <button
                                type="button"
                                class="rubric-delete-confirm__yes"
                                :disabled="deletingId === chart.id"
                                @click="confirmDeleteChart(chart)"
                            >
                                {{ deletingId === chart.id ? '…' : 'Yes' }}
                            </button>
                            <button
                                type="button"
                                class="rubric-delete-confirm__no"
                                :disabled="deletingId === chart.id"
                                @click="confirmingDeleteId = null"
                            >
                                No
                            </button>
                        </div>

                        <div v-else class="rubric-card__actions">
                            <button
                                type="button"
                                class="rubric-icon-btn"
                                title="Zoom & inspect"
                                @click="openLightbox(idx)"
                            >
                                <i class="pi pi-expand"></i>
                            </button>
                            <a
                                :href="chart.downloadUrl"
                                class="rubric-icon-btn"
                                title="Download image"
                            >
                                <i class="pi pi-download"></i>
                            </a>
                            <button
                                type="button"
                                class="rubric-icon-btn rubric-icon-btn--danger"
                                title="Delete rubric chart"
                                @click="confirmingDeleteId = chart.id"
                            >
                                <i class="pi pi-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <!-- Full-Screen Zoom & Rotate Lightbox -->
        <Teleport to="body">
            <div
                v-if="lightboxChart && lightboxIndex !== null"
                class="rubric-lightbox"
                role="dialog"
                aria-modal="true"
                :aria-label="lightboxChart.caption || lightboxChart.originalName"
                @click.self="closeLightbox"
            >
                <header class="rubric-lightbox__toolbar">
                    <div class="rubric-lightbox__info">
                        <strong>
                            {{ lightboxChart.caption || lightboxChart.originalName }}
                        </strong>
                        <span>
                            <template v-if="charts.length > 1">
                                {{ lightboxIndex + 1 }} / {{ charts.length }} ·
                            </template>
                            {{ lightboxChart.fileSizeLabel }}
                            <template v-if="lightboxChart.createdAtLabel">
                                · {{ lightboxChart.createdAtLabel }}
                            </template>
                        </span>
                    </div>

                    <div class="rubric-lightbox__controls">
                        <button
                            type="button"
                            class="rubric-lb-btn"
                            title="Zoom out (-)"
                            @click="zoomBy(-0.25)"
                        >
                            <i class="pi pi-search-minus"></i>
                        </button>
                        <button
                            type="button"
                            class="rubric-lb-btn rubric-lb-btn--text"
                            title="Reset zoom & rotation (0)"
                            @click="resetViewTransform"
                        >
                            {{ zoomPercent }}%
                        </button>
                        <button
                            type="button"
                            class="rubric-lb-btn"
                            title="Zoom in (+)"
                            @click="zoomBy(0.25)"
                        >
                            <i class="pi pi-search-plus"></i>
                        </button>
                        <button
                            type="button"
                            class="rubric-lb-btn"
                            title="Rotate 90° (R)"
                            @click="rotateRight"
                        >
                            <i class="pi pi-refresh"></i>
                        </button>
                        <a
                            :href="lightboxChart.downloadUrl"
                            class="rubric-lb-btn"
                            title="Download original"
                        >
                            <i class="pi pi-download"></i>
                        </a>
                        <button
                            type="button"
                            class="rubric-lb-btn rubric-lb-btn--close"
                            title="Close (Esc)"
                            @click="closeLightbox"
                        >
                            <i class="pi pi-times"></i>
                        </button>
                    </div>
                </header>

                <div
                    class="rubric-lightbox__stage"
                    @click.self="closeLightbox"
                    @wheel="handleStageWheel"
                >
                    <button
                        v-if="charts.length > 1"
                        type="button"
                        class="rubric-lightbox__nav rubric-lightbox__nav--prev"
                        aria-label="Previous rubric chart"
                        @click.stop="stepLightbox(-1)"
                    >
                        <i class="pi pi-chevron-left"></i>
                    </button>

                    <img
                        :src="lightboxChart.url"
                        :alt="lightboxChart.caption || lightboxChart.originalName"
                        class="rubric-lightbox__img"
                        :style="stageImageStyle"
                        draggable="false"
                        @click.stop="handleStageImageClick"
                        @pointerdown="handlePanStart"
                    />

                    <button
                        v-if="charts.length > 1"
                        type="button"
                        class="rubric-lightbox__nav rubric-lightbox__nav--next"
                        aria-label="Next rubric chart"
                        @click.stop="stepLightbox(1)"
                    >
                        <i class="pi pi-chevron-right"></i>
                    </button>
                </div>

                <footer
                    v-if="charts.length > 1"
                    class="rubric-lightbox__thumbs"
                >
                    <button
                        v-for="(thumb, idx) in charts"
                        :key="thumb.id"
                        type="button"
                        class="rubric-lightbox__thumb"
                        :class="{ 'is-active': idx === lightboxIndex }"
                        @click="openLightbox(idx)"
                    >
                        <img
                            :src="thumb.url"
                            :alt="thumb.caption || thumb.originalName"
                        />
                    </button>
                </footer>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
.rubric-chart-tab {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
    padding-bottom: 1rem;
}

.rubric-hidden-input {
    display: none;
}

.rubric-chart-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--surface-border);
    padding-bottom: 0.6rem;
}

.rubric-chart-header__title-group {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.rubric-chart-header__title-group h4 {
    margin: 0;
    font-size: 1.08rem;
    font-weight: 700;
    color: var(--text-color);
}

.rubric-chart-count-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.16rem 0.55rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-primary-500) 13%, var(--surface-card));
    color: var(--p-primary-700);
    font-size: 0.74rem;
    font-weight: 700;
}

.rubric-chart-date-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.16rem 0.55rem;
    border-radius: 999px;
    background: var(--surface-100);
    color: var(--text-color-secondary);
    font-size: 0.74rem;
    font-weight: 600;
}

.rubric-chart-date-pill i {
    font-size: 0.72rem;
}

/* Dropzone */
.rubric-dropzone {
    border: 1.5px dashed
        color-mix(in srgb, var(--p-primary-500) 42%, var(--surface-border));
    border-radius: 8px;
    background: color-mix(in srgb, var(--p-primary-500) 4%, var(--surface-card));
    cursor: pointer;
    transition:
        border-color 0.16s ease,
        background-color 0.16s ease,
        box-shadow 0.16s ease;
    outline: none;
}

.rubric-dropzone:hover,
.rubric-dropzone:focus-visible {
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 8%, var(--surface-card));
}

.rubric-dropzone.is-drag-over {
    border-style: solid;
    border-color: var(--p-primary-500);
    background: color-mix(in srgb, var(--p-primary-500) 13%, var(--surface-card));
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--p-primary-500) 18%, transparent);
}

.rubric-dropzone.is-uploading {
    cursor: progress;
    border-style: solid;
    border-color: var(--p-primary-400);
}

.rubric-dropzone-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.75rem;
    padding: 2rem 1.25rem;
}

.rubric-dropzone-empty__badge {
    width: 3.1rem;
    height: 3.1rem;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: color-mix(in srgb, var(--p-primary-500) 14%, var(--surface-card));
    color: var(--p-primary-600);
    font-size: 1.35rem;
}

.rubric-dropzone-empty__copy h5 {
    margin: 0 0 0.25rem;
    font-size: 0.98rem;
    font-weight: 700;
    color: var(--text-color);
}

.rubric-dropzone-empty__copy p {
    margin: 0;
    max-width: 28rem;
    font-size: 0.83rem;
    line-height: 1.5;
    color: var(--text-color-secondary);
}

.rubric-dropzone kbd {
    display: inline-block;
    padding: 0.08rem 0.35rem;
    border: 1px solid var(--surface-border);
    border-radius: 4px;
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 700;
}

.rubric-dropzone-empty__meta {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.rubric-dropzone-empty__meta span {
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-color-secondary);
    font-size: 0.72rem;
    font-weight: 600;
}

.rubric-dropzone-compact {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.7rem 0.95rem;
}

.rubric-dropzone-compact__icon {
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: color-mix(in srgb, var(--p-primary-500) 14%, var(--surface-card));
    color: var(--p-primary-600);
    font-size: 1rem;
    flex-shrink: 0;
}

.rubric-dropzone-compact__copy {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
}

.rubric-dropzone-compact__copy strong {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-color);
}

.rubric-dropzone-compact__copy span {
    font-size: 0.76rem;
    color: var(--text-color-secondary);
}

/* Upload Progress */
.rubric-upload-progress {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 0.95rem 1.1rem;
}

.rubric-upload-progress__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--p-primary-700);
}

.rubric-upload-progress__label {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.rubric-upload-progress__pct {
    font-variant-numeric: tabular-nums;
    font-weight: 700;
}

.rubric-upload-progress__track {
    height: 6px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--p-primary-500) 16%, var(--surface-100));
    overflow: hidden;
}

.rubric-upload-progress__fill {
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, #0f766e, #14b8a6);
    transition: width 0.18s ease;
}

/* Error alert */
.rubric-alert {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.6rem 0.8rem;
    border-radius: 8px;
    font-size: 0.8rem;
    font-weight: 600;
}

.rubric-alert--error {
    background: color-mix(in srgb, var(--p-red-500) 10%, var(--surface-card));
    border: 1px solid color-mix(in srgb, var(--p-red-500) 32%, transparent);
    color: var(--p-red-600);
}

.rubric-alert__close {
    margin-left: auto;
    border: none;
    background: transparent;
    color: inherit;
    cursor: pointer;
    padding: 0.15rem;
    border-radius: 4px;
    line-height: 1;
}

/* Gallery Grid */
.rubric-gallery-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(15.5rem, 1fr));
    gap: 0.9rem;
}

.rubric-card {
    display: flex;
    flex-direction: column;
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    background: var(--surface-card);
    overflow: hidden;
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease;
}

.rubric-card:hover {
    border-color: color-mix(
        in srgb,
        var(--p-primary-500) 45%,
        var(--surface-border)
    );
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
}

.rubric-card__media {
    position: relative;
    aspect-ratio: 16 / 10;
    background: var(--surface-100);
    border-bottom: 1px solid var(--surface-border);
    overflow: hidden;
    cursor: zoom-in;
    display: flex;
    align-items: center;
    justify-content: center;
}

.rubric-card__img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    transition: transform 0.22s ease;
}

.rubric-card__media:hover .rubric-card__img {
    transform: scale(1.03);
}

.rubric-card__overlay {
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, 0.28);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.16s ease;
}

.rubric-card__media:hover .rubric-card__overlay,
.rubric-card__media:focus-visible .rubric-card__overlay {
    opacity: 1;
}

.rubric-card__zoom-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.4rem 0.75rem;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.82);
    color: #ffffff;
    font-size: 0.76rem;
    font-weight: 600;
    backdrop-filter: blur(4px);
}

.rubric-card__body {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding: 0.75rem 0.85rem;
}

.rubric-card__title-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.45rem;
}

.rubric-card__title-wrap {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
    flex: 1;
}

.rubric-card__title {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.3;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rubric-card__filename {
    font-size: 0.72rem;
    color: var(--text-color-secondary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rubric-caption-editor {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.rubric-caption-editor__input {
    width: 100%;
    font-size: 0.8rem;
}

.rubric-caption-editor__actions {
    display: flex;
    align-items: center;
    gap: 0.35rem;
}

.rubric-card__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding-top: 0.45rem;
    border-top: 1px solid color-mix(in srgb, var(--surface-border) 65%, transparent);
}

.rubric-card__meta {
    display: flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.72rem;
    color: var(--text-color-secondary);
    min-width: 0;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.rubric-card__actions {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    flex-shrink: 0;
}

.rubric-icon-btn {
    width: 1.8rem;
    height: 1.8rem;
    border-radius: 6px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-color-secondary);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.14s ease;
    flex-shrink: 0;
}

.rubric-icon-btn i {
    font-size: 0.82rem;
}

.rubric-icon-btn:hover {
    background: var(--surface-100);
    color: var(--p-primary-600);
    border-color: var(--surface-border);
}

.rubric-icon-btn--danger:hover {
    background: color-mix(in srgb, var(--p-red-500) 10%, var(--surface-card));
    color: var(--p-red-600);
    border-color: color-mix(in srgb, var(--p-red-500) 30%, transparent);
}

.rubric-delete-confirm {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--p-red-600);
    flex-shrink: 0;
}

.rubric-delete-confirm__yes,
.rubric-delete-confirm__no {
    border: none;
    border-radius: 5px;
    padding: 0.2rem 0.5rem;
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
}

.rubric-delete-confirm__yes {
    background: var(--p-red-500);
    color: #ffffff;
}

.rubric-delete-confirm__no {
    background: var(--surface-100);
    color: var(--text-color);
}

/* Skeleton & Error */
.rubric-skeleton-card {
    border: 1px solid var(--surface-border);
    border-radius: 12px;
    overflow: hidden;
    background: var(--surface-card);
}

.rubric-skeleton-card__media {
    aspect-ratio: 16 / 10;
    background: var(--surface-100);
    animation: rubricPulse 1.4s ease-in-out infinite;
}

.rubric-skeleton-card__body {
    padding: 0.75rem 0.85rem;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.rubric-skeleton-card__line {
    height: 0.75rem;
    border-radius: 999px;
    background: var(--surface-100);
    animation: rubricPulse 1.4s ease-in-out infinite;
}

.rubric-skeleton-card__line--short {
    width: 55%;
}

@keyframes rubricPulse {
    0%,
    100% {
        opacity: 0.55;
    }
    50% {
        opacity: 1;
    }
}

.rubric-load-error {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
    padding: 1.5rem;
    border: 1px solid var(--surface-border);
    border-radius: 12px;
    color: var(--text-color-secondary);
    text-align: center;
}

.rubric-load-error i {
    font-size: 1.35rem;
    color: var(--p-red-500);
}

.rubric-load-error p {
    margin: 0;
    font-size: 0.84rem;
}
</style>

<style>
/* Full-screen teleported lightbox */
.rubric-lightbox {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    flex-direction: column;
    background: rgba(9, 14, 22, 0.92);
    backdrop-filter: blur(8px);
    color: #f8fafc;
}

.rubric-lightbox__toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.85rem 1.25rem;
    background: rgba(15, 23, 42, 0.75);
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    flex-shrink: 0;
}

.rubric-lightbox__info {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
}

.rubric-lightbox__info strong {
    font-size: 0.95rem;
    font-weight: 700;
    color: #ffffff;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rubric-lightbox__info span {
    font-size: 0.76rem;
    color: #94a3b8;
}

.rubric-lightbox__controls {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-shrink: 0;
}

.rubric-lb-btn {
    min-width: 2.25rem;
    height: 2.25rem;
    padding: 0 0.55rem;
    border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.08);
    color: #f8fafc;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    text-decoration: none;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    transition: background-color 0.15s ease;
}

.rubric-lb-btn:hover {
    background: rgba(255, 255, 255, 0.18);
}

.rubric-lb-btn--text {
    font-variant-numeric: tabular-nums;
    min-width: 3.4rem;
}

.rubric-lb-btn--close {
    background: rgba(239, 68, 68, 0.22);
    border-color: rgba(239, 68, 68, 0.4);
}

.rubric-lb-btn--close:hover {
    background: rgba(239, 68, 68, 0.4);
}

.rubric-lightbox__stage {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    padding: 1.5rem 4rem;
    user-select: none;
}

.rubric-lightbox__img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    border-radius: 8px;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
    transition: transform 0.14s ease-out;
    will-change: transform;
}

.rubric-lightbox__nav {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 2;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(15, 23, 42, 0.72);
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.rubric-lightbox__nav:hover {
    background: rgba(20, 184, 166, 0.85);
}

.rubric-lightbox__nav--prev {
    left: 1rem;
}

.rubric-lightbox__nav--next {
    right: 1rem;
}

.rubric-lightbox__thumbs {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 0.65rem 1rem;
    background: rgba(15, 23, 42, 0.75);
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    overflow-x: auto;
    flex-shrink: 0;
}

.rubric-lightbox__thumb {
    width: 3.5rem;
    height: 2.6rem;
    padding: 0;
    border-radius: 6px;
    border: 2px solid transparent;
    background: #0f172a;
    overflow: hidden;
    cursor: pointer;
    opacity: 0.6;
    transition:
        opacity 0.15s ease,
        border-color 0.15s ease;
    flex-shrink: 0;
}

.rubric-lightbox__thumb:hover,
.rubric-lightbox__thumb.is-active {
    opacity: 1;
    border-color: #2dd4bf;
}

.rubric-lightbox__thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

@media (max-width: 640px) {
    .rubric-lightbox__toolbar {
        flex-wrap: wrap;
        padding: 0.65rem 0.85rem;
    }

    .rubric-lightbox__stage {
        padding: 1rem;
    }
}
</style>
