<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowUpRight,
    CalendarCheck2,
    CalendarPlus,
    CornerDownLeft,
    ExternalLink,
    History,
    LoaderCircle,
    MonitorCheck,
    PackageCheck,
    Phone,
    PillBottle,
    Search,
    ShieldBan,
    Tv,
    UserRound,
    Users,
    X,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Dialog from 'primevue/dialog';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import http from '@/lib/http';
import { booking } from '@/routes';
import { medicineTracking, patients, vitalsTracking } from '@/routes/admin';
import { book as bookAppointmentRoute } from '@/routes/admin/appointments';
import { book as bookMedicineRoute } from '@/routes/admin/medicine-bookings';
import { search as searchPatientsRoute } from '@/routes/admin/patients';
import { liveStatus as liveStatusRoute } from '@/routes/patient';

export type PalettePageItem = {
    label: string;
    group: string;
    href: string;
    icon: LucideIcon;
};

type SearchPatientRecord = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    parent_name?: string | null;
    no_show_flagged?: boolean;
    booking_blocked?: boolean;
    missed_appointments_count?: number;
    active_appointment?: {
        id: number;
        date: string | null;
        session: string;
        token: string | null;
        status: string;
    } | null;
    active_medicine_booking?: {
        id: number;
        status: string;
        fulfillment_label?: string | null;
    } | null;
};

type QuickActionItem = {
    id: string;
    label: string;
    hint: string;
    href: string;
    icon: LucideIcon;
    tone: 'teal' | 'sky' | 'emerald' | 'amber' | 'violet';
    external?: boolean;
};

const props = defineProps<{
    pages: PalettePageItem[];
    canManagePatients: boolean;
}>();

const emit = defineEmits<{
    (event: 'open-patient-history', patientId: number): void;
}>();

const visible = defineModel<boolean>('visible', { default: false });

const query = ref('');
const inputRef = ref<HTMLInputElement | null>(null);
const searchingPatients = ref(false);
const patientResults = ref<SearchPatientRecord[]>([]);
const patientSearchError = ref<string | null>(null);
const activeIndex = ref(0);

let debounceTimer: ReturnType<typeof setTimeout> | null = null;
let searchSequence = 0;

const quickActions = computed<QuickActionItem[]>(() => {
    const actions: QuickActionItem[] = [];

    if (props.canManagePatients) {
        actions.push(
            {
                id: 'book-appointment',
                label: 'Book Appointment',
                hint: 'New token',
                href: bookAppointmentRoute().url,
                icon: CalendarPlus,
                tone: 'teal',
            },
            {
                id: 'book-medicine',
                label: 'Book Medicine',
                hint: 'Pickup / courier',
                href: bookMedicineRoute().url,
                icon: PillBottle,
                tone: 'emerald',
            },
            {
                id: 'booking-desk',
                label: 'Booking Desk',
                hint: "Today's queue",
                href: booking().url,
                icon: MonitorCheck,
                tone: 'sky',
            },
            {
                id: 'medicine-tracking',
                label: 'Medicine Tracking',
                hint: 'Dispense & pay',
                href: medicineTracking().url,
                icon: PackageCheck,
                tone: 'violet',
            },
            {
                id: 'vitals-tracking',
                label: 'Vitals Tracking',
                hint: 'BP, temp, weight',
                href: vitalsTracking().url,
                icon: CalendarCheck2,
                tone: 'amber',
            },
        );
    }

    actions.push({
        id: 'live-status-tv',
        label: 'Live Queue TV',
        hint: 'Opens new tab',
        href: liveStatusRoute().url,
        icon: Tv,
        tone: 'teal',
        external: true,
    });

    return actions;
});

const trimmedQuery = computed(() => query.value.trim());

const filteredPages = computed<PalettePageItem[]>(() => {
    const q = trimmedQuery.value.toLowerCase();

    if (!q) {
        return props.pages.slice(0, 8);
    }

    return props.pages
        .filter(
            (item) =>
                item.label.toLowerCase().includes(q) ||
                item.group.toLowerCase().includes(q),
        )
        .slice(0, 8);
});

type NavigableEntry =
    | { kind: 'patient'; patient: SearchPatientRecord }
    | { kind: 'page'; page: PalettePageItem };

const navigableEntries = computed<NavigableEntry[]>(() => {
    const entries: NavigableEntry[] = [];

    for (const patient of patientResults.value) {
        entries.push({ kind: 'patient', patient });
    }

    for (const pageItem of filteredPages.value) {
        entries.push({ kind: 'page', page: pageItem });
    }

    return entries;
});

watch(visible, (open) => {
    if (open) {
        activeIndex.value = 0;
        nextTick(() => {
            inputRef.value?.focus();
            inputRef.value?.select();
        });
    } else {
        query.value = '';
        patientResults.value = [];
        patientSearchError.value = null;
        searchingPatients.value = false;

        if (debounceTimer) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
    }
});

watch(trimmedQuery, (nextQuery) => {
    activeIndex.value = 0;

    if (debounceTimer) {
        clearTimeout(debounceTimer);
        debounceTimer = null;
    }

    if (!props.canManagePatients || nextQuery.length < 2) {
        searchSequence += 1;
        patientResults.value = [];
        patientSearchError.value = null;
        searchingPatients.value = false;

        return;
    }

    searchingPatients.value = true;
    patientSearchError.value = null;
    const currentSeq = ++searchSequence;

    debounceTimer = setTimeout(async () => {
        try {
            const { data } = await http.get<SearchPatientRecord[]>(
                searchPatientsRoute.url({ query: { query: nextQuery } }),
            );

            if (currentSeq !== searchSequence) {
                return;
            }

            patientResults.value = Array.isArray(data) ? data.slice(0, 8) : [];
        } catch {
            if (currentSeq !== searchSequence) {
                return;
            }

            patientResults.value = [];
            patientSearchError.value = 'Could not search patients right now.';
        } finally {
            if (currentSeq === searchSequence) {
                searchingPatients.value = false;
            }
        }
    }, 220);
});

onBeforeUnmount(() => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
});

function closePalette(): void {
    visible.value = false;
}

function openQuickAction(action: QuickActionItem): void {
    closePalette();

    if (action.external) {
        window.open(action.href, '_blank', 'noopener,noreferrer');

        return;
    }

    router.visit(action.href);
}

function navigateToPage(href: string): void {
    closePalette();
    router.visit(href);
}

function openPatientHistory(patientId: number): void {
    closePalette();
    emit('open-patient-history', patientId);
}

function openPatientDirectory(patient: SearchPatientRecord): void {
    const searchTerm = patient.phone || patient.name;
    closePalette();
    router.visit(patients({ query: { search: searchTerm } }).url);
}

function handleKeydown(event: KeyboardEvent): void {
    const total = navigableEntries.value.length;

    if (event.key === 'ArrowDown') {
        event.preventDefault();

        if (total > 0) {
            activeIndex.value = (activeIndex.value + 1) % total;
        }

        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();

        if (total > 0) {
            activeIndex.value = (activeIndex.value - 1 + total) % total;
        }

        return;
    }

    if (event.key === 'Enter' && total > 0) {
        event.preventDefault();
        const chosen = navigableEntries.value[activeIndex.value];

        if (!chosen) {
            return;
        }

        if (chosen.kind === 'patient') {
            openPatientHistory(chosen.patient.id);
        } else {
            navigateToPage(chosen.page.href);
        }
    }
}

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return (parts[0]?.slice(0, 2) || 'PT').toUpperCase();
}

const dialogPassThrough = {
    root: {
        class: 'cmd-palette-dialog',
    },
    content: {
        class: 'cmd-palette-dialog__content',
    },
};
</script>

<template>
    <Dialog
        v-model:visible="visible"
        modal
        dismissable-mask
        :show-header="false"
        :draggable="false"
        position="top"
        :pt="dialogPassThrough"
        :style="{ width: '610px', maxWidth: '94vw', marginTop: '4.5rem' }"
    >
        <div class="cmd-palette" @keydown="handleKeydown">
            <!-- Top Search Bar -->
            <div class="cmd-palette__search">
                <span class="cmd-palette__search-icon" aria-hidden="true">
                    <LoaderCircle
                        v-if="searchingPatients"
                        :size="17"
                        :stroke-width="1.6"
                        class="cmd-spin"
                    />
                    <Search v-else :size="17" :stroke-width="1.6" />
                </span>

                <input
                    ref="inputRef"
                    v-model="query"
                    type="text"
                    class="cmd-palette__input"
                    :placeholder="
                        canManagePatients
                            ? 'Search patient name, phone, ID, or jump to any page...'
                            : 'Jump to any clinic page...'
                    "
                    aria-label="Global clinic search"
                    autocomplete="off"
                />

                <button
                    v-if="query"
                    type="button"
                    class="cmd-palette__clear"
                    aria-label="Clear search"
                    @click="query = ''"
                >
                    <X :size="14" :stroke-width="1.7" />
                </button>

                <button
                    type="button"
                    class="cmd-palette__esc"
                    @click="closePalette"
                >
                    ESC
                </button>
            </div>

            <!-- Scrollable Body -->
            <div class="cmd-palette__body">
                <!-- Quick Clinic Actions (shown when query is empty) -->
                <section v-if="!trimmedQuery" class="cmd-palette__section">
                    <div class="cmd-palette__section-head">
                        <span>Quick Actions</span>
                    </div>
                    <div class="cmd-palette__quick-grid">
                        <button
                            v-for="action in quickActions"
                            :key="action.id"
                            type="button"
                            class="cmd-quick-tile"
                            @click="openQuickAction(action)"
                        >
                            <span
                                class="cmd-quick-tile__icon"
                                :class="`is-${action.tone}`"
                                aria-hidden="true"
                            >
                                <component
                                    :is="action.icon"
                                    :size="15"
                                    :stroke-width="1.65"
                                />
                            </span>
                            <div class="cmd-quick-tile__copy">
                                <strong>{{ action.label }}</strong>
                                <span>{{ action.hint }}</span>
                            </div>
                            <ExternalLink
                                v-if="action.external"
                                :size="12"
                                :stroke-width="1.65"
                                class="cmd-quick-tile__ext"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </section>

                <!-- Live Patient Lookup Results -->
                <section
                    v-if="canManagePatients && trimmedQuery.length >= 2"
                    class="cmd-palette__section"
                >
                    <div class="cmd-palette__section-head">
                        <span>Patients</span>
                        <span
                            v-if="!searchingPatients"
                            class="cmd-palette__count"
                        >
                            {{ patientResults.length }} found
                        </span>
                    </div>

                    <div
                        v-if="patientSearchError"
                        class="cmd-palette__empty-row"
                    >
                        {{ patientSearchError }}
                    </div>

                    <div
                        v-else-if="
                            !searchingPatients && patientResults.length === 0
                        "
                        class="cmd-palette__empty-row"
                    >
                        <UserRound :size="15" :stroke-width="1.65" />
                        <span>No patients matching "{{ trimmedQuery }}"</span>
                    </div>

                    <div v-else class="cmd-palette__list">
                        <div
                            v-for="(patient, pIdx) in patientResults"
                            :key="`pat-${patient.id}`"
                            class="cmd-patient-row"
                            :class="{ 'is-active': activeIndex === pIdx }"
                            role="button"
                            tabindex="0"
                            @mouseenter="activeIndex = pIdx"
                            @click="openPatientHistory(patient.id)"
                            @keydown.enter="openPatientHistory(patient.id)"
                        >
                            <span class="cmd-patient-avatar" aria-hidden="true">
                                {{ getInitials(patient.name) }}
                            </span>

                            <div class="cmd-patient-copy">
                                <div class="cmd-patient-top">
                                    <strong>{{ patient.name }}</strong>
                                    <span class="cmd-patient-id">
                                        #{{ patient.id }}
                                    </span>
                                    <span
                                        v-if="patient.active_appointment"
                                        class="cmd-pill is-teal"
                                    >
                                        Token #{{
                                            patient.active_appointment.token ??
                                            '—'
                                        }}
                                        ·
                                        {{ patient.active_appointment.session }}
                                    </span>
                                    <span
                                        v-if="patient.booking_blocked"
                                        class="cmd-pill is-rose"
                                    >
                                        <ShieldBan
                                            :size="11"
                                            :stroke-width="1.75"
                                        />
                                        Blocked
                                    </span>
                                    <span
                                        v-else-if="patient.no_show_flagged"
                                        class="cmd-pill is-amber"
                                    >
                                        <AlertTriangle
                                            :size="11"
                                            :stroke-width="1.75"
                                        />
                                        Flagged
                                    </span>
                                </div>

                                <div class="cmd-patient-meta">
                                    <span
                                        v-if="patient.phone"
                                        class="cmd-patient-phone"
                                    >
                                        <Phone
                                            :size="11"
                                            :stroke-width="1.65"
                                        />
                                        {{ patient.phone }}
                                    </span>
                                    <span v-if="patient.parent_name">
                                        Dependent of {{ patient.parent_name }}
                                    </span>
                                </div>
                            </div>

                            <div class="cmd-patient-actions">
                                <span
                                    class="cmd-action-hint"
                                    title="Open full case history & balance drawer"
                                >
                                    <History :size="13" :stroke-width="1.65" />
                                    History
                                </span>
                                <button
                                    type="button"
                                    class="cmd-dir-btn"
                                    title="Open in Patients list"
                                    aria-label="Open in Patients directory"
                                    @click.stop="openPatientDirectory(patient)"
                                >
                                    <Users :size="13" :stroke-width="1.65" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Navigation Pages -->
                <section
                    v-if="filteredPages.length > 0"
                    class="cmd-palette__section"
                >
                    <div class="cmd-palette__section-head">
                        <span>{{
                            trimmedQuery ? 'Matching Pages' : 'Jump to Page'
                        }}</span>
                    </div>

                    <div class="cmd-palette__list">
                        <button
                            v-for="(pageItem, idx) in filteredPages"
                            :key="pageItem.href"
                            type="button"
                            class="cmd-page-row"
                            :class="{
                                'is-active':
                                    activeIndex === patientResults.length + idx,
                            }"
                            @mouseenter="
                                activeIndex = patientResults.length + idx
                            "
                            @click="navigateToPage(pageItem.href)"
                        >
                            <span class="cmd-page-icon" aria-hidden="true">
                                <component
                                    :is="pageItem.icon"
                                    :size="15"
                                    :stroke-width="1.6"
                                />
                            </span>
                            <span class="cmd-page-label">
                                {{ pageItem.label }}
                            </span>
                            <span class="cmd-page-group">
                                {{ pageItem.group }}
                            </span>
                            <ArrowUpRight
                                :size="14"
                                :stroke-width="1.6"
                                class="cmd-page-arrow"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </section>

                <!-- No results overall -->
                <div
                    v-if="
                        trimmedQuery &&
                        !searchingPatients &&
                        patientResults.length === 0 &&
                        filteredPages.length === 0
                    "
                    class="cmd-palette__no-results"
                >
                    No pages or patients found for "{{ trimmedQuery }}".
                </div>
            </div>

            <!-- Footer Keyboard Hints -->
            <div class="cmd-palette__footer">
                <div class="cmd-palette__hints">
                    <span class="cmd-hint-item">
                        <kbd>↑</kbd><kbd>↓</kbd> Navigate
                    </span>
                    <span class="cmd-hint-item">
                        <kbd>
                            <CornerDownLeft :size="10" :stroke-width="1.75" />
                        </kbd>
                        Open
                    </span>
                    <span class="cmd-hint-item"> <kbd>Esc</kbd> Close </span>
                </div>
                <span v-if="canManagePatients" class="cmd-palette__tip">
                    Type 2+ characters to lookup any patient
                </span>
            </div>
        </div>
    </Dialog>
</template>

<style scoped>
:global(.cmd-palette-dialog) {
    border-radius: 16px !important;
    overflow: hidden !important;
    border: 1px solid var(--surface-border) !important;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2) !important;
}

:global(.cmd-palette-dialog__content) {
    padding: 0 !important;
    background: var(--surface-card) !important;
}

.cmd-spin {
    animation: cmd-rotate 0.85s linear infinite;
}

@keyframes cmd-rotate {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

.cmd-palette {
    display: flex;
    flex-direction: column;
    background: var(--surface-card);
}

.cmd-palette__search {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.88rem 1rem;
    border-bottom: 1px solid var(--surface-border);
}

.cmd-palette__search-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--primary-color);
    flex-shrink: 0;
}

.cmd-palette__input {
    flex: 1;
    min-width: 0;
    border: none !important;
    border-radius: 0 !important;
    outline: none !important;
    background: transparent !important;
    color: var(--text-color);
    font-size: 0.95rem;
    font-weight: 500;
    line-height: 1.5;
    padding: 0.25rem 0.125rem !important;
    box-shadow: none !important;
}

.cmd-palette__input::placeholder {
    color: var(--text-secondary-color);
    opacity: 0.8;
}

.cmd-palette__clear {
    width: 1.55rem;
    height: 1.55rem;
    border-radius: 999px;
    border: none;
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
}

.cmd-palette__clear:hover {
    color: var(--text-color);
    background: var(--surface-border);
}

.cmd-palette__esc {
    padding: 0.18rem 0.48rem;
    border-radius: 6px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    cursor: pointer;
    flex-shrink: 0;
}

.cmd-palette__body {
    max-height: min(62vh, 440px);
    overflow-y: auto;
    padding: 0.75rem 0.85rem;
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.cmd-palette__section {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.cmd-palette__section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 0.25rem;
    font-size: 0.69rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-secondary-color);
}

.cmd-palette__count {
    font-weight: 700;
    color: var(--primary-color);
    text-transform: none;
    letter-spacing: 0;
}

.cmd-palette__quick-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.48rem;
}

.cmd-quick-tile {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.58rem 0.65rem;
    border-radius: 11px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    text-align: left;
    cursor: pointer;
    transition: all 0.15s ease;
    min-width: 0;
}

.cmd-quick-tile:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 48%,
        var(--surface-border)
    );
    background: color-mix(
        in srgb,
        var(--primary-color) 6%,
        var(--surface-card)
    );
    transform: translateY(-1px);
}

.cmd-quick-tile__icon {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.cmd-quick-tile__icon.is-teal {
    background: color-mix(in srgb, #0d9488 14%, var(--surface-card));
    color: #0d9488;
}

.cmd-quick-tile__icon.is-emerald {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.cmd-quick-tile__icon.is-sky {
    background: color-mix(in srgb, #0284c7 14%, var(--surface-card));
    color: #0284c7;
}

.cmd-quick-tile__icon.is-amber {
    background: color-mix(in srgb, #f59e0b 15%, var(--surface-card));
    color: #d97706;
}

.cmd-quick-tile__icon.is-violet {
    background: color-mix(in srgb, #7c3aed 14%, var(--surface-card));
    color: #7c3aed;
}

.cmd-quick-tile__copy {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
}

.cmd-quick-tile__copy strong {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.cmd-quick-tile__copy span {
    font-size: 0.68rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.cmd-quick-tile__ext {
    color: var(--text-secondary-color);
    flex-shrink: 0;
}

.cmd-palette__list {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.cmd-patient-row {
    display: flex;
    align-items: center;
    gap: 0.68rem;
    padding: 0.56rem 0.68rem;
    border-radius: 11px;
    border: 1px solid transparent;
    cursor: pointer;
    transition: all 0.14s ease;
}

.cmd-patient-row.is-active,
.cmd-patient-row:hover {
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 28%,
        var(--surface-border)
    );
}

.cmd-patient-avatar {
    width: 2.05rem;
    height: 2.05rem;
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--primary-color) 13%,
        var(--surface-card)
    );
    color: var(--primary-color);
    font-size: 0.72rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.cmd-patient-copy {
    display: flex;
    flex-direction: column;
    gap: 0.16rem;
    min-width: 0;
    flex: 1;
}

.cmd-patient-top {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.36rem;
}

.cmd-patient-top strong {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-color);
}

.cmd-patient-id {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}

.cmd-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.2rem;
    padding: 0.08rem 0.44rem;
    border-radius: 999px;
    font-size: 0.65rem;
    font-weight: 700;
    line-height: 1.25;
}

.cmd-pill.is-teal {
    background: color-mix(in srgb, #0d9488 13%, var(--surface-card));
    color: #0f766e;
}

.cmd-pill.is-rose {
    background: color-mix(in srgb, #ef4444 13%, var(--surface-card));
    color: #dc2626;
}

.cmd-pill.is-amber {
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #b45309;
}

:global(.app-dark) .cmd-pill.is-teal {
    color: #2dd4bf;
}

:global(.app-dark) .cmd-pill.is-rose {
    color: #f87171;
}

:global(.app-dark) .cmd-pill.is-amber {
    color: #fbbf24;
}

.cmd-patient-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.55rem;
    font-size: 0.74rem;
    color: var(--text-secondary-color);
}

.cmd-patient-phone {
    display: inline-flex;
    align-items: center;
    gap: 0.26rem;
    font-variant-numeric: tabular-nums;
}

.cmd-patient-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.cmd-action-hint {
    display: inline-flex;
    align-items: center;
    gap: 0.26rem;
    padding: 0.22rem 0.52rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--primary-color);
    font-size: 0.71rem;
    font-weight: 700;
}

.cmd-dir-btn {
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.14s ease;
}

.cmd-dir-btn:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
}

.cmd-page-row {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.52rem 0.65rem;
    border-radius: 10px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-color);
    text-align: left;
    cursor: pointer;
    transition: all 0.14s ease;
}

.cmd-page-row.is-active,
.cmd-page-row:hover {
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 24%,
        var(--surface-border)
    );
}

.cmd-page-icon {
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 8px;
    background: var(--surface-ground);
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.cmd-page-label {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--text-color);
    flex: 1;
}

.cmd-page-group {
    font-size: 0.7rem;
    font-weight: 600;
    color: var(--text-secondary-color);
    padding: 0.1rem 0.45rem;
    border-radius: 999px;
    background: var(--surface-ground);
}

.cmd-page-arrow {
    color: var(--text-secondary-color);
    opacity: 0.65;
    flex-shrink: 0;
}

.cmd-palette__empty-row,
.cmd-palette__no-results {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 1rem 0.75rem;
    font-size: 0.8rem;
    color: var(--text-secondary-color);
}

.cmd-palette__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
    padding: 0.58rem 0.95rem;
    border-top: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.71rem;
    color: var(--text-secondary-color);
}

.cmd-palette__hints {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
}

.cmd-hint-item {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.cmd-hint-item kbd {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.2rem;
    height: 1.2rem;
    padding: 0 0.3rem;
    border-radius: 4px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    font-family: inherit;
    font-size: 0.66rem;
    font-weight: 700;
    color: var(--text-color);
}

.cmd-palette__tip {
    font-weight: 500;
}

@media (max-width: 640px) {
    .cmd-palette__quick-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .cmd-palette__tip,
    .cmd-action-hint {
        display: none;
    }
}
</style>
