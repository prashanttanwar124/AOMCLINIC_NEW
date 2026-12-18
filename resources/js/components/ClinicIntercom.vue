<script setup lang="ts">
import {
    AlertCircle,
    ArrowRight,
    BellRing,
    CheckCheck,
    ChevronDown,
    ChevronUp,
    FileSignature,
    History,
    LoaderCircle,
    PackageX,
    PhoneCall,
    Radio,
    RefreshCw,
    Send,
    Sparkles,
    Volume2,
    VolumeX,
    X,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import Textarea from 'primevue/textarea';
import Toast from 'primevue/toast';
import { computed, nextTick, ref, watch } from 'vue';
import { useClinicIntercom } from '@/composables/useClinicIntercom';
import type { IntercomMessagePayload, IntercomTarget } from '@/types/intercom';
import {
    DOCTOR_QUICK_PINGS,
    DOCTOR_QUICK_REPLIES,
    formatRoleLabel,
    STAFF_ACK_LABEL,
    STAFF_QUICK_QUESTIONS,
    TARGET_OPTIONS,
} from '@/types/intercom';

const {
    drawerOpen,
    todayMessages,
    olderMessages,
    hasOlder,
    olderLoaded,
    todayDate,
    loading,
    loadingOlder,
    sending,
    acknowledgingIds,
    unreadCount,
    selectedTarget,
    customBody,
    errorMessage,
    currentUserId,
    isDoctor,
    primaryRoleLabel,
    isMuted,
    audioBlocked,
    realtimeConnected,
    latestPendingIncoming,
    toggleMute,
    testChime,
    isTargetedToMe,
    canAcknowledgeMessage,
    fetchMessages,
    loadOlderMessages,
    sendMessage,
    sendCustomMessage,
    acknowledgeMessage,
    quickAcknowledge,
    openDrawer,
    openFromToast,
} = useClinicIntercom();

const feedEndRef = ref<HTMLElement | null>(null);
const showQuickPresets = ref(true);
const doctorPresetTab = ref<'pings' | 'replies'>('pings');

function scrollToBottom(behavior: ScrollBehavior = 'smooth'): void {
    nextTick(() => {
        feedEndRef.value?.scrollIntoView({ behavior, block: 'end' });
    });
}

watch(
    () => [drawerOpen.value, todayMessages.value.length] as const,
    ([open], prev) => {
        if (open) {
            const justOpened = !prev || !prev[0];
            scrollToBottom(justOpened ? 'auto' : 'smooth');
        }
    },
);

function handleComposerKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendCustomMessage();
    }
}

const formattedTodayDate = computed<string>(() => {
    if (!todayDate.value) {
        return '';
    }

    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(todayDate.value);

    if (!match) {
        return todayDate.value;
    }

    const months = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'May',
        'Jun',
        'Jul',
        'Aug',
        'Sep',
        'Oct',
        'Nov',
        'Dec',
    ];
    const year = Number(match[1]);
    const monthIndex = Number(match[2]) - 1;
    const day = Number(match[3]);

    if (monthIndex < 0 || monthIndex > 11) {
        return todayDate.value;
    }

    return `${String(day).padStart(2, '0')} ${months[monthIndex]} ${year}`;
});

type DisplayFeedItem = {
    msg: IntercomMessagePayload;
    isOlder: boolean;
    isSelf: boolean;
    isTargeted: boolean;
    showDateDivider: boolean;
    dateDividerLabel: string;
    isGroupedWithPrev: boolean;
};

const feedItems = computed<DisplayFeedItem[]>(() => {
    const combined: Array<{ msg: IntercomMessagePayload; isOlder: boolean }> =
        [];

    if (olderLoaded.value && olderMessages.value.length > 0) {
        for (const msg of olderMessages.value) {
            combined.push({ msg, isOlder: true });
        }
    }

    for (const msg of todayMessages.value) {
        combined.push({ msg, isOlder: false });
    }

    return combined.map((entry, idx) => {
        const prev = idx > 0 ? combined[idx - 1] : null;
        const { msg, isOlder } = entry;
        const isSelf = msg.senderId === currentUserId.value;
        const isTargeted = isTargetedToMe(msg);

        const currentDateKey = isOlder
            ? msg.dateLabel || 'Earlier'
            : '__today__';
        const prevDateKey = prev
            ? prev.isOlder
                ? prev.msg.dateLabel || 'Earlier'
                : '__today__'
            : null;

        const showDateDivider = currentDateKey !== prevDateKey;
        const dateDividerLabel = isOlder
            ? msg.dateLabel || 'Earlier Shift'
            : formattedTodayDate.value
              ? `Today · ${formattedTodayDate.value}`
              : "Today's Shift";

        const isGroupedWithPrev =
            !showDateDivider &&
            prev !== null &&
            prev.msg.senderId === msg.senderId &&
            prev.msg.targetRole === msg.targetRole &&
            !isTargeted &&
            !isTargetedToMe(prev.msg);

        return {
            msg,
            isOlder,
            isSelf,
            isTargeted,
            showDateDivider,
            dateDividerLabel,
            isGroupedWithPrev,
        };
    });
});

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    return (parts[0]?.slice(0, 2) || 'ST').toUpperCase();
}

function getRoleTone(role: string): string {
    switch (role.trim().toLowerCase()) {
        case 'doctor':
            return 'is-amber';
        case 'reception':
            return 'is-sky';
        case 'pharmacy':
            return 'is-emerald';
        case 'admin':
            return 'is-teal';
        default:
            return 'is-slate';
    }
}

function getTargetTone(target: IntercomTarget): string {
    switch (target) {
        case 'doctor':
            return 'is-amber';
        case 'reception':
            return 'is-sky';
        case 'pharmacy':
            return 'is-emerald';
        default:
            return 'is-slate';
    }
}

function getStaffQuestionIcon(label: string): LucideIcon {
    const lower = label.toLowerCase();

    if (lower.includes('priority')) {
        return AlertCircle;
    }

    if (lower.includes('phone') || lower.includes('call')) {
        return PhoneCall;
    }

    if (lower.includes('stock') || lower.includes('medicine')) {
        return PackageX;
    }

    return FileSignature;
}

const composerPlaceholder = computed<string>(() => {
    if (selectedTarget.value === 'all') {
        return 'Message clinic team (Enter to send)...';
    }

    return `Message ${formatRoleLabel(selectedTarget.value)} (Enter to send)...`;
});

const drawerPassThrough = {
    header: {
        class: 'intercom-drawer-pt-header',
    },
    content: {
        class: 'intercom-drawer-pt-content',
    },
    footer: {
        class: 'intercom-drawer-pt-footer',
    },
};
</script>

<template>
    <div class="clinic-intercom-root">
        <!-- Topbar Intercom Controls -->
        <div class="intercom-topbar-controls">
            <button
                type="button"
                class="intercom-mute-btn"
                :class="{
                    'is-muted': isMuted,
                    'is-blocked': audioBlocked && !isMuted,
                }"
                :aria-pressed="isMuted"
                :aria-label="
                    audioBlocked && !isMuted
                        ? 'Enable intercom chime'
                        : isMuted
                          ? 'Unmute intercom chime'
                          : 'Mute intercom chime'
                "
                v-tooltip.bottom="
                    audioBlocked && !isMuted
                        ? 'Click to enable intercom chime'
                        : isMuted
                          ? isDoctor
                              ? 'Intercom muted (Doctor default) — click to enable chime'
                              : 'Unmute intercom chime'
                          : 'Mute intercom chime'
                "
                @click="audioBlocked && !isMuted ? testChime() : toggleMute()"
            >
                <span class="intercom-icon-box" aria-hidden="true">
                    <VolumeX
                        v-if="isMuted"
                        :size="17"
                        :stroke-width="2"
                        :absolute-stroke-width="true"
                    />
                    <Volume2
                        v-else
                        :size="17"
                        :stroke-width="2"
                        :absolute-stroke-width="true"
                    />
                </span>
            </button>

            <button
                type="button"
                class="intercom-trigger-btn"
                :class="{ 'has-unread': unreadCount > 0 }"
                aria-label="Open Clinic Intercom"
                v-tooltip.bottom="'Clinic Intercom'"
                @click="openDrawer"
            >
                <span class="intercom-trigger-icon" aria-hidden="true">
                    <Radio
                        :size="17"
                        :stroke-width="2.1"
                        :absolute-stroke-width="true"
                    />
                </span>
                <span class="intercom-trigger-label">Intercom</span>
                <span
                    v-if="unreadCount > 0"
                    class="intercom-unread-badge"
                    :aria-label="`${unreadCount} unread intercom messages`"
                >
                    {{ unreadCount > 99 ? '99+' : unreadCount }}
                </span>
            </button>
        </div>

        <!-- Incoming Notification Toast -->
        <Toast
            position="bottom-right"
            group="intercom"
            class="intercom-doctor-toast"
        >
            <template #message="{ message }">
                <div
                    class="intercom-toast-card"
                    role="button"
                    tabindex="0"
                    @click="openFromToast"
                    @keydown.enter="openFromToast"
                >
                    <div class="intercom-toast-header">
                        <span class="intercom-toast-icon" aria-hidden="true">
                            <BellRing
                                :size="14"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <span class="intercom-toast-summary">{{
                            message.summary
                        }}</span>
                    </div>
                    <p class="intercom-toast-detail">{{ message.detail }}</p>
                    <span class="intercom-toast-hint">
                        Click to open Clinic Intercom
                    </span>
                </div>
            </template>
        </Toast>

        <!-- Intercom Slide-Over Drawer -->
        <Drawer
            v-model:visible="drawerOpen"
            position="right"
            :show-close-icon="false"
            class="intercom-drawer"
            :pt="drawerPassThrough"
            :style="{ width: '460px', maxWidth: '100vw' }"
        >
            <!-- Refined Clinical Header -->
            <template #header>
                <div class="intercom-drawer-header">
                    <div class="intercom-drawer-title-group">
                        <span class="intercom-header-icon" aria-hidden="true">
                            <Radio
                                :size="19"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </span>
                        <div class="intercom-header-copy">
                            <div class="intercom-drawer-title-row">
                                <h2 class="intercom-drawer-title">
                                    Clinic Intercom
                                </h2>
                                <span
                                    class="intercom-role-pill"
                                    :class="getRoleTone(primaryRoleLabel)"
                                >
                                    {{ primaryRoleLabel }}
                                </span>
                            </div>
                            <span class="intercom-drawer-subtitle">
                                <span
                                    class="intercom-live-dot"
                                    :class="
                                        realtimeConnected
                                            ? 'is-live'
                                            : 'is-sync'
                                    "
                                    aria-hidden="true"
                                />
                                <span>{{
                                    realtimeConnected ? 'Live' : 'Auto-sync'
                                }}</span>
                                <span v-if="formattedTodayDate" aria-hidden="true"
                                    >·</span
                                >
                                <span v-if="formattedTodayDate">
                                    {{ formattedTodayDate }}
                                </span>
                            </span>
                        </div>
                    </div>

                    <div class="intercom-header-actions">
                        <button
                            type="button"
                            class="intercom-drawer-icon-btn"
                            aria-label="Test intercom chime"
                            v-tooltip.bottom="'Test chime sound'"
                            @click="testChime"
                        >
                            <BellRing
                                :size="16"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </button>
                        <button
                            type="button"
                            class="intercom-drawer-icon-btn"
                            :class="{ 'is-muted': isMuted }"
                            :aria-pressed="isMuted"
                            :aria-label="
                                isMuted
                                    ? 'Unmute intercom chime'
                                    : 'Mute intercom chime'
                            "
                            v-tooltip.bottom="
                                isMuted ? 'Unmute sound' : 'Mute sound'
                            "
                            @click="toggleMute"
                        >
                            <VolumeX
                                v-if="isMuted"
                                :size="16"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                            <Volume2
                                v-else
                                :size="16"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                            />
                        </button>
                        <button
                            type="button"
                            class="intercom-drawer-icon-btn"
                            :disabled="loading"
                            aria-label="Refresh intercom feed"
                            v-tooltip.bottom="'Refresh feed'"
                            @click="fetchMessages(olderLoaded)"
                        >
                            <RefreshCw
                                :size="15"
                                :stroke-width="2"
                                :absolute-stroke-width="true"
                                :class="{ 'intercom-spin': loading }"
                            />
                        </button>
                        <button
                            type="button"
                            class="intercom-drawer-icon-btn intercom-drawer-close-btn"
                            aria-label="Close Clinic Intercom"
                            v-tooltip.bottom="'Close'"
                            @click="drawerOpen = false"
                        >
                            <X
                                :size="16"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </button>
                    </div>
                </div>
            </template>

            <!-- Soft Clinical Feed Canvas -->
            <div class="intercom-drawer-body">
                <button
                    v-if="audioBlocked && !isMuted"
                    type="button"
                    class="intercom-audio-unlock-banner"
                    @click="testChime"
                >
                    <span class="intercom-icon-box" aria-hidden="true">
                        <BellRing
                            :size="14"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <span>
                        Browser paused sound — click here to enable chime
                    </span>
                </button>

                <!-- Load Earlier History Pill -->
                <div
                    v-if="hasOlder && !olderLoaded"
                    class="intercom-history-bar"
                >
                    <button
                        type="button"
                        class="intercom-history-pill"
                        :disabled="loadingOlder"
                        @click="loadOlderMessages"
                    >
                        <LoaderCircle
                            v-if="loadingOlder"
                            :size="13"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                            class="intercom-spin"
                        />
                        <History
                            v-else
                            :size="13"
                            :stroke-width="2.1"
                            :absolute-stroke-width="true"
                        />
                        <span>
                            {{
                                loadingOlder
                                    ? 'Loading earlier messages...'
                                    : 'Load earlier messages'
                            }}
                        </span>
                    </button>
                </div>

                <!-- Loading State -->
                <div v-if="loading" class="intercom-state-box">
                    <span class="intercom-state-icon" aria-hidden="true">
                        <LoaderCircle
                            :size="20"
                            :stroke-width="2"
                            :absolute-stroke-width="true"
                            class="intercom-spin"
                        />
                    </span>
                    <span class="intercom-state-title">
                        Loading clinic intercom...
                    </span>
                </div>

                <!-- Empty State -->
                <div
                    v-else-if="feedItems.length === 0"
                    class="intercom-state-box intercom-state-box--empty"
                >
                    <span class="intercom-empty-circle" aria-hidden="true">
                        <Radio
                            :size="24"
                            :stroke-width="1.9"
                            :absolute-stroke-width="true"
                        />
                    </span>
                    <strong class="intercom-state-title">
                        No messages in today's shift yet
                    </strong>
                    <p class="intercom-state-copy">
                        Tap a quick preset or type a short note below to alert
                        Doctor, Reception, or Pharmacy instantly.
                    </p>
                </div>

                <!-- Conversation Feed -->
                <div v-else class="intercom-feed-list">
                    <template
                        v-for="item in feedItems"
                        :key="`${item.isOlder ? 'older' : 'today'}-${item.msg.id}`"
                    >
                        <!-- Date Divider Pill -->
                        <div
                            v-if="item.showDateDivider"
                            class="intercom-date-divider"
                        >
                            <span>{{ item.dateDividerLabel }}</span>
                        </div>

                        <!-- Chat Row -->
                        <article
                            class="intercom-msg-row"
                            :class="{
                                'is-self': item.isSelf,
                                'is-grouped': item.isGroupedWithPrev,
                                'is-older': item.isOlder,
                            }"
                        >
                            <!-- Left Avatar for Teammates -->
                            <div
                                v-if="!item.isSelf"
                                class="intercom-avatar-slot"
                                aria-hidden="true"
                            >
                                <span
                                    v-if="!item.isGroupedWithPrev"
                                    class="intercom-avatar"
                                    :class="getRoleTone(item.msg.senderRole)"
                                >
                                    {{ getInitials(item.msg.senderName) }}
                                </span>
                            </div>

                            <!-- Message Column -->
                            <div class="intercom-msg-col">
                                <!-- Sender Header (Hidden on grouped follow-ups) -->
                                <div
                                    v-if="!item.isGroupedWithPrev"
                                    class="intercom-msg-header"
                                    :class="{ 'is-self': item.isSelf }"
                                >
                                    <template v-if="!item.isSelf">
                                        <strong class="intercom-sender-name">
                                            {{ item.msg.senderName }}
                                        </strong>
                                        <span
                                            class="intercom-micro-role"
                                            :class="
                                                getRoleTone(item.msg.senderRole)
                                            "
                                        >
                                            {{
                                                formatRoleLabel(
                                                    item.msg.senderRole,
                                                )
                                            }}
                                        </span>
                                    </template>
                                    <template v-else>
                                        <span class="intercom-self-label">
                                            You
                                        </span>
                                    </template>

                                    <span
                                        v-if="item.msg.targetRole !== 'all'"
                                        class="intercom-target-chip"
                                        :class="
                                            getTargetTone(item.msg.targetRole)
                                        "
                                    >
                                        <ArrowRight
                                            :size="10"
                                            :stroke-width="2.4"
                                            :absolute-stroke-width="true"
                                        />
                                        {{
                                            formatRoleLabel(item.msg.targetRole)
                                        }}
                                    </span>

                                    <span
                                        v-if="item.isTargeted"
                                        class="intercom-ping-badge"
                                    >
                                        Ping for you
                                    </span>
                                </div>

                                <!-- Message Bubble -->
                                <div
                                    class="intercom-bubble"
                                    :class="{
                                        'is-self': item.isSelf,
                                        'is-targeted': item.isTargeted,
                                        'is-grouped': item.isGroupedWithPrev,
                                        'is-older': item.isOlder,
                                    }"
                                >
                                    <p class="intercom-msg-body">
                                        {{ item.msg.body }}
                                    </p>

                                    <div class="intercom-bubble-meta">
                                        <span
                                            v-if="item.msg.targetRole === 'all'"
                                            class="intercom-all-note"
                                        >
                                            All
                                        </span>
                                        <span
                                            v-if="
                                                item.msg.targetRole === 'all' &&
                                                item.msg.timeLabel
                                            "
                                            class="intercom-meta-sep"
                                            aria-hidden="true"
                                            >·</span
                                        >
                                        <time class="intercom-msg-time">
                                            {{ item.msg.timeLabel }}
                                        </time>
                                    </div>
                                </div>

                                <!-- Acknowledge Receipt / Action -->
                                <div
                                    v-if="
                                        item.msg.acknowledgedAt ||
                                        (!item.isOlder &&
                                            canAcknowledgeMessage(item.msg))
                                    "
                                    class="intercom-msg-footer"
                                    :class="{ 'is-self': item.isSelf }"
                                >
                                    <span
                                        v-if="item.msg.acknowledgedAt"
                                        class="intercom-ack-chip"
                                    >
                                        <CheckCheck
                                            :size="13"
                                            :stroke-width="2.2"
                                            :absolute-stroke-width="true"
                                        />
                                        <span>
                                            {{ STAFF_ACK_LABEL }} ·
                                            {{
                                                item.msg.acknowledgedByName ??
                                                'Staff'
                                            }}
                                        </span>
                                    </span>

                                    <Button
                                        v-else-if="
                                            !item.isOlder &&
                                            canAcknowledgeMessage(item.msg)
                                        "
                                        type="button"
                                        :label="STAFF_ACK_LABEL"
                                        severity="success"
                                        outlined
                                        size="small"
                                        :loading="
                                            acknowledgingIds.includes(
                                                item.msg.id,
                                            )
                                        "
                                        class="btn-auto intercom-card-ack-btn"
                                        @click="acknowledgeMessage(item.msg.id)"
                                    >
                                        <template #icon>
                                            <CheckCheck
                                                :size="13"
                                                :stroke-width="2.2"
                                                :absolute-stroke-width="true"
                                            />
                                        </template>
                                    </Button>
                                </div>
                            </div>
                        </article>
                    </template>

                    <!-- Clean Indicator when Earlier Messages Loaded but Today is Quiet -->
                    <template
                        v-if="
                            olderLoaded &&
                            olderMessages.length > 0 &&
                            todayMessages.length === 0
                        "
                    >
                        <div class="intercom-date-divider">
                            <span>
                                {{
                                    formattedTodayDate
                                        ? `Today · ${formattedTodayDate}`
                                        : "Today's Shift"
                                }}
                            </span>
                        </div>
                        <p class="intercom-today-quiet-note">
                            No messages sent yet in today's shift.
                        </p>
                    </template>

                    <div ref="feedEndRef" class="intercom-feed-anchor" />
                </div>
            </div>

            <!-- Compact, Modern Composer Footer -->
            <template #footer>
                <div class="intercom-composer">
                    <!-- Row 1: Recipient Segmented Selector + Staff Quick Ack / Preset Toggle -->
                    <div class="intercom-composer-top">
                        <div
                            class="intercom-target-track"
                            role="group"
                            aria-label="Message recipient target"
                        >
                            <button
                                v-for="option in TARGET_OPTIONS"
                                :key="option.value"
                                type="button"
                                class="intercom-target-pill"
                                :class="{
                                    'is-active':
                                        selectedTarget === option.value,
                                }"
                                :aria-pressed="selectedTarget === option.value"
                                @click="selectedTarget = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>

                        <div class="intercom-composer-top-right">
                            <button
                                v-if="!isDoctor"
                                type="button"
                                class="intercom-ack-quick-btn"
                                :disabled="sending"
                                v-tooltip.top="
                                    latestPendingIncoming
                                        ? 'Acknowledge latest alert'
                                        : 'Send Coming / Done to Doctor'
                                "
                                @click="quickAcknowledge"
                            >
                                <CheckCheck
                                    :size="13"
                                    :stroke-width="2.3"
                                    :absolute-stroke-width="true"
                                />
                                <span>Done</span>
                                <span
                                    v-if="latestPendingIncoming"
                                    class="intercom-ack-pending-dot"
                                    aria-hidden="true"
                                />
                            </button>

                            <button
                                type="button"
                                class="intercom-presets-toggle"
                                :class="{ 'is-open': showQuickPresets }"
                                :aria-expanded="showQuickPresets"
                                v-tooltip.top="
                                    showQuickPresets
                                        ? 'Hide quick presets'
                                        : 'Show quick presets'
                                "
                                @click="showQuickPresets = !showQuickPresets"
                            >
                                <Sparkles
                                    :size="13"
                                    :stroke-width="2"
                                    :absolute-stroke-width="true"
                                />
                                <ChevronDown
                                    v-if="showQuickPresets"
                                    :size="13"
                                    :stroke-width="2.2"
                                    :absolute-stroke-width="true"
                                />
                                <ChevronUp
                                    v-else
                                    :size="13"
                                    :stroke-width="2.2"
                                    :absolute-stroke-width="true"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- Row 2: Compact Quick Presets Strip -->
                    <div
                        v-if="showQuickPresets"
                        class="intercom-quick-section"
                    >
                        <template v-if="isDoctor">
                            <div class="intercom-doctor-preset-head">
                                <div
                                    class="intercom-doctor-tabs"
                                    role="tablist"
                                >
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="
                                            doctorPresetTab === 'pings'
                                        "
                                        class="intercom-doctor-tab"
                                        :class="{
                                            'is-active':
                                                doctorPresetTab === 'pings',
                                        }"
                                        @click="doctorPresetTab = 'pings'"
                                    >
                                        Quick Pings
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="
                                            doctorPresetTab === 'replies'
                                        "
                                        class="intercom-doctor-tab"
                                        :class="{
                                            'is-active':
                                                doctorPresetTab === 'replies',
                                        }"
                                        @click="doctorPresetTab = 'replies'"
                                    >
                                        Quick Replies
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="doctorPresetTab === 'pings'"
                                class="intercom-quick-grid"
                            >
                                <button
                                    v-for="preset in DOCTOR_QUICK_PINGS"
                                    :key="preset.label"
                                    type="button"
                                    class="intercom-preset-btn intercom-preset-btn--ping"
                                    :disabled="sending"
                                    @click="
                                        sendMessage(
                                            preset.label,
                                            selectedTarget,
                                            preset.kind,
                                        )
                                    "
                                >
                                    {{ preset.label }}
                                </button>
                            </div>

                            <div v-else class="intercom-quick-grid">
                                <button
                                    v-for="preset in DOCTOR_QUICK_REPLIES"
                                    :key="preset.label"
                                    type="button"
                                    class="intercom-preset-btn intercom-preset-btn--reply"
                                    :disabled="sending"
                                    @click="
                                        sendMessage(
                                            preset.label,
                                            selectedTarget,
                                            preset.kind,
                                        )
                                    "
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                        </template>

                        <div v-else class="intercom-quick-grid">
                            <button
                                v-for="preset in STAFF_QUICK_QUESTIONS"
                                :key="preset.label"
                                type="button"
                                class="intercom-preset-btn intercom-preset-btn--question"
                                :disabled="sending"
                                @click="
                                    sendMessage(
                                        preset.label,
                                        selectedTarget,
                                        preset.kind,
                                    )
                                "
                            >
                                <span
                                    class="intercom-preset-icon"
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="getStaffQuestionIcon(preset.label)"
                                        :size="12"
                                        :stroke-width="2.1"
                                        :absolute-stroke-width="true"
                                    />
                                </span>
                                <span>{{ preset.label }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Row 3: Unified Pill Composer Input -->
                    <form
                        class="intercom-input-shell"
                        @submit.prevent="sendCustomMessage"
                    >
                        <Textarea
                            v-model="customBody"
                            rows="1"
                            auto-resize
                            maxlength="500"
                            :placeholder="composerPlaceholder"
                            class="intercom-textarea"
                            @keydown="handleComposerKeydown"
                        />
                        <button
                            type="submit"
                            class="intercom-send-btn"
                            :class="{ 'is-ready': Boolean(customBody.trim()) }"
                            :disabled="sending || !customBody.trim()"
                            aria-label="Send intercom message"
                        >
                            <LoaderCircle
                                v-if="sending"
                                :size="16"
                                :stroke-width="2.2"
                                :absolute-stroke-width="true"
                                class="intercom-spin"
                            />
                            <Send
                                v-else
                                :size="16"
                                :stroke-width="2.1"
                                :absolute-stroke-width="true"
                            />
                        </button>
                    </form>

                    <p v-if="errorMessage" class="intercom-error-text">
                        {{ errorMessage }}
                    </p>
                </div>
            </template>
        </Drawer>
    </div>
</template>

<style scoped>
.clinic-intercom-root {
    display: inline-flex;
    align-items: center;
}

.intercom-topbar-controls {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.intercom-icon-box {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.intercom-spin {
    animation: intercom-rotate 0.85s linear infinite;
}

@keyframes intercom-rotate {
    from {
        transform: rotate(0deg);
    }

    to {
        transform: rotate(360deg);
    }
}

@keyframes intercom-pulse {
    0%,
    100% {
        box-shadow: 0 0 0 0 color-mix(in srgb, #10b981 45%, transparent);
    }

    60% {
        box-shadow: 0 0 0 5px color-mix(in srgb, #10b981 0%, transparent);
    }
}

/* =========================================================================
   TOPBAR TRIGGER & MUTE BUTTONS
   ========================================================================= */
.intercom-mute-btn {
    width: 2.3rem;
    height: 2.3rem;
    padding: 0;
    flex-shrink: 0;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.16s ease;
}

.intercom-mute-btn:hover {
    background: color-mix(
        in srgb,
        var(--primary-color) 9%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 40%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.intercom-mute-btn.is-muted {
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
    border-color: color-mix(in srgb, #f59e0b 38%, var(--surface-border));
    color: #d97706;
}

.intercom-mute-btn.is-blocked {
    background: color-mix(
        in srgb,
        var(--primary-color) 12%,
        var(--surface-card)
    );
    border-color: var(--primary-color);
    color: var(--primary-color);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--primary-color) 18%, transparent);
}

.intercom-trigger-btn {
    position: relative;
    height: 2.3rem;
    padding: 0 0.85rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-size: 0.83rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    cursor: pointer;
    transition: all 0.16s ease;
}

.intercom-trigger-btn:hover {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 55%,
        var(--surface-border)
    );
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 7%,
        var(--surface-card)
    );
}

.intercom-trigger-btn.has-unread {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--primary-color) 16%, transparent);
}

.intercom-trigger-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: var(--primary-color);
}

.intercom-unread-badge {
    min-width: 1.2rem;
    height: 1.2rem;
    padding: 0 0.35rem;
    border-radius: 999px;
    background: #ef4444;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

@media (max-width: 768px) {
    .intercom-trigger-btn {
        padding: 0 0.58rem;
    }

    .intercom-trigger-label {
        display: none;
    }
}

/* =========================================================================
   CORNER TOAST NOTIFICATION
   ========================================================================= */
.intercom-toast-card {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
    cursor: pointer;
    width: 100%;
}

.intercom-toast-header {
    display: flex;
    align-items: center;
    gap: 0.42rem;
    font-weight: 700;
    font-size: 0.85rem;
}

.intercom-toast-icon {
    width: 1.45rem;
    height: 1.45rem;
    border-radius: 7px;
    background: color-mix(in srgb, var(--primary-color) 14%, transparent);
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.intercom-toast-detail {
    margin: 0;
    font-size: 0.84rem;
    line-height: 1.4;
}

.intercom-toast-hint {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--primary-color);
}

/* =========================================================================
   PRIMEVUE DRAWER SHELL PASS-THROUGH OVERRIDES
   ========================================================================= */
:global(.intercom-drawer .intercom-drawer-pt-header) {
    padding: 0.9rem 1.1rem !important;
    background: var(--surface-card) !important;
    border-bottom: 1px solid var(--surface-border) !important;
}

:global(.intercom-drawer .intercom-drawer-pt-content) {
    padding: 0 !important;
    background: color-mix(
        in srgb,
        var(--surface-ground) 72%,
        var(--surface-card)
    ) !important;
    overflow-y: auto;
}

:global(.app-dark .intercom-drawer .intercom-drawer-pt-content) {
    background: color-mix(
        in srgb,
        var(--surface-ground) 88%,
        #020617
    ) !important;
}

:global(.intercom-drawer .intercom-drawer-pt-footer) {
    padding: 0.78rem 1rem 0.88rem !important;
    background: var(--surface-card) !important;
    border-top: 1px solid var(--surface-border) !important;
}

/* =========================================================================
   DRAWER HEADER
   ========================================================================= */
.intercom-drawer-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    width: 100%;
    min-width: 0;
}

.intercom-drawer-title-group {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    min-width: 0;
}

.intercom-header-icon {
    width: 2.45rem;
    height: 2.45rem;
    border-radius: 11px;
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary-color) 18%, var(--surface-card)),
        color-mix(in srgb, var(--primary-color) 7%, var(--surface-card))
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 24%, var(--surface-border));
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.intercom-header-copy {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    min-width: 0;
}

.intercom-drawer-title-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    min-width: 0;
}

.intercom-drawer-title {
    margin: 0;
    font-size: 0.98rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--text-color);
    line-height: 1.2;
    white-space: nowrap;
}

.intercom-role-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.5rem;
    border-radius: 999px;
    font-size: 0.67rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    line-height: 1.25;
    white-space: nowrap;
}

.intercom-drawer-subtitle {
    display: inline-flex;
    align-items: center;
    gap: 0.34rem;
    font-size: 0.74rem;
    font-weight: 500;
    color: var(--text-secondary-color);
    line-height: 1.2;
}

.intercom-live-dot {
    width: 0.46rem;
    height: 0.46rem;
    border-radius: 999px;
    flex-shrink: 0;
}

.intercom-live-dot.is-live {
    background: #10b981;
    animation: intercom-pulse 2.2s ease-out infinite;
}

.intercom-live-dot.is-sync {
    background: #f59e0b;
}

.intercom-header-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    flex-shrink: 0;
}

.intercom-drawer-icon-btn {
    width: 2.15rem;
    height: 2.15rem;
    padding: 0;
    flex-shrink: 0;
    border-radius: 9px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-drawer-icon-btn:hover:not(:disabled) {
    background: color-mix(
        in srgb,
        var(--primary-color) 10%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 38%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.intercom-drawer-icon-btn.is-muted {
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
    border-color: color-mix(in srgb, #f59e0b 38%, var(--surface-border));
    color: #d97706;
}

.intercom-drawer-close-btn:hover:not(:disabled) {
    background: color-mix(in srgb, #ef4444 10%, var(--surface-card));
    border-color: color-mix(in srgb, #ef4444 32%, var(--surface-border));
    color: #dc2626;
}

.intercom-drawer-icon-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* =========================================================================
   ROLE & TARGET COLOR TONES (LIGHT + DARK MODE SAFE)
   ========================================================================= */
.intercom-role-pill.is-teal,
.intercom-micro-role.is-teal {
    background: color-mix(in srgb, #0d9488 13%, var(--surface-card));
    color: #0f766e;
}

.intercom-role-pill.is-amber,
.intercom-micro-role.is-amber,
.intercom-target-chip.is-amber {
    background: color-mix(in srgb, #f59e0b 15%, var(--surface-card));
    color: #b45309;
}

.intercom-role-pill.is-sky,
.intercom-micro-role.is-sky,
.intercom-target-chip.is-sky {
    background: color-mix(in srgb, #0284c7 13%, var(--surface-card));
    color: #0369a1;
}

.intercom-role-pill.is-emerald,
.intercom-micro-role.is-emerald,
.intercom-target-chip.is-emerald {
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #047857;
}

.intercom-role-pill.is-slate,
.intercom-micro-role.is-slate,
.intercom-target-chip.is-slate {
    background: color-mix(in srgb, #64748b 13%, var(--surface-card));
    color: var(--text-secondary-color);
}

:global(.app-dark) .intercom-role-pill.is-teal,
:global(.app-dark) .intercom-micro-role.is-teal {
    color: #2dd4bf;
}

:global(.app-dark) .intercom-role-pill.is-amber,
:global(.app-dark) .intercom-micro-role.is-amber,
:global(.app-dark) .intercom-target-chip.is-amber {
    color: #fbbf24;
}

:global(.app-dark) .intercom-role-pill.is-sky,
:global(.app-dark) .intercom-micro-role.is-sky,
:global(.app-dark) .intercom-target-chip.is-sky {
    color: #38bdf8;
}

:global(.app-dark) .intercom-role-pill.is-emerald,
:global(.app-dark) .intercom-micro-role.is-emerald,
:global(.app-dark) .intercom-target-chip.is-emerald {
    color: #34d399;
}

/* =========================================================================
   DRAWER BODY & CONVERSATION FEED
   ========================================================================= */
.intercom-drawer-body {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    padding: 0.9rem 1rem 0.75rem;
    min-height: 100%;
}

.intercom-audio-unlock-banner {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.5rem 0.75rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, #f59e0b 40%, var(--surface-border));
    background: color-mix(in srgb, #f59e0b 11%, var(--surface-card));
    color: #b45309;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-audio-unlock-banner:hover {
    background: color-mix(in srgb, #f59e0b 18%, var(--surface-card));
}

:global(.app-dark) .intercom-audio-unlock-banner {
    color: #fbbf24;
}

.intercom-history-bar {
    display: flex;
    justify-content: center;
    padding: 0.1rem 0 0.2rem;
}

.intercom-history-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.34rem 0.78rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    transition: all 0.15s ease;
}

.intercom-history-pill:hover:not(:disabled) {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 45%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.intercom-history-pill:disabled {
    opacity: 0.65;
    cursor: wait;
}

.intercom-state-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.55rem;
    padding: 3.25rem 1.25rem;
    margin: auto 0;
    color: var(--text-secondary-color);
}

.intercom-state-icon {
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.intercom-empty-circle {
    width: 3.4rem;
    height: 3.4rem;
    border-radius: 16px;
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    border: 1px solid
        color-mix(in srgb, var(--primary-color) 20%, var(--surface-border));
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 0.2rem;
}

.intercom-state-title {
    font-size: 0.9rem;
    font-weight: 700;
    color: var(--text-color);
}

.intercom-state-copy {
    margin: 0;
    font-size: 0.8rem;
    line-height: 1.48;
    max-width: 19rem;
    color: var(--text-secondary-color);
}

.intercom-feed-list {
    display: flex;
    flex-direction: column;
    gap: 0.62rem;
}

.intercom-date-divider {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    margin: 0.45rem 0 0.2rem;
}

.intercom-date-divider::before,
.intercom-date-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: color-mix(in srgb, var(--surface-border) 80%, transparent);
}

.intercom-date-divider span {
    padding: 0.18rem 0.68rem;
    border-radius: 999px;
    background: var(--surface-card);
    border: 1px solid var(--surface-border);
    color: var(--text-secondary-color);
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    white-space: nowrap;
}

.intercom-today-quiet-note {
    margin: 0.25rem 0 0.5rem;
    text-align: center;
    font-size: 0.77rem;
    color: var(--text-secondary-color);
}

/* =========================================================================
   CHAT BUBBLES & AVATARS
   ========================================================================= */
.intercom-msg-row {
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    max-width: 92%;
}

.intercom-msg-row.is-grouped {
    margin-top: -0.34rem;
}

.intercom-msg-row.is-self {
    margin-left: auto;
    flex-direction: row-reverse;
    max-width: 86%;
}

.intercom-msg-row.is-older {
    opacity: 0.9;
}

.intercom-avatar-slot {
    width: 1.85rem;
    flex-shrink: 0;
    padding-top: 0.1rem;
}

.intercom-avatar {
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.67rem;
    font-weight: 800;
    letter-spacing: 0.02em;
    border: 1px solid transparent;
}

.intercom-avatar.is-amber {
    background: color-mix(in srgb, #f59e0b 16%, var(--surface-card));
    border-color: color-mix(in srgb, #f59e0b 32%, transparent);
    color: #b45309;
}

.intercom-avatar.is-sky {
    background: color-mix(in srgb, #0284c7 15%, var(--surface-card));
    border-color: color-mix(in srgb, #0284c7 30%, transparent);
    color: #0369a1;
}

.intercom-avatar.is-emerald {
    background: color-mix(in srgb, #10b981 15%, var(--surface-card));
    border-color: color-mix(in srgb, #10b981 30%, transparent);
    color: #047857;
}

.intercom-avatar.is-teal {
    background: color-mix(in srgb, #0d9488 15%, var(--surface-card));
    border-color: color-mix(in srgb, #0d9488 30%, transparent);
    color: #0f766e;
}

.intercom-avatar.is-slate {
    background: color-mix(in srgb, #64748b 15%, var(--surface-card));
    border-color: color-mix(in srgb, #64748b 28%, transparent);
    color: var(--text-secondary-color);
}

:global(.app-dark) .intercom-avatar.is-amber {
    color: #fbbf24;
}

:global(.app-dark) .intercom-avatar.is-sky {
    color: #38bdf8;
}

:global(.app-dark) .intercom-avatar.is-emerald {
    color: #34d399;
}

:global(.app-dark) .intercom-avatar.is-teal {
    color: #2dd4bf;
}

.intercom-msg-col {
    display: flex;
    flex-direction: column;
    gap: 0.24rem;
    min-width: 0;
    flex: 1;
}

.intercom-msg-header {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
    padding: 0 0.15rem;
}

.intercom-msg-header.is-self {
    justify-content: flex-end;
}

.intercom-sender-name {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
    line-height: 1.2;
}

.intercom-self-label {
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--text-secondary-color);
}

.intercom-micro-role {
    display: inline-flex;
    align-items: center;
    padding: 0.08rem 0.42rem;
    border-radius: 999px;
    font-size: 0.64rem;
    font-weight: 700;
    line-height: 1.25;
}

.intercom-target-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.18rem;
    padding: 0.08rem 0.42rem;
    border-radius: 999px;
    font-size: 0.64rem;
    font-weight: 700;
    line-height: 1.25;
}

.intercom-ping-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.08rem 0.46rem;
    border-radius: 999px;
    background: #f59e0b;
    color: #ffffff;
    font-size: 0.64rem;
    font-weight: 700;
    line-height: 1.25;
}

.intercom-bubble {
    display: flex;
    flex-direction: column;
    gap: 0.24rem;
    padding: 0.62rem 0.82rem 0.52rem;
    border-radius: 4px 14px 14px 14px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    align-self: flex-start;
    max-width: 100%;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.intercom-bubble.is-grouped {
    border-radius: 12px 14px 14px 12px;
}

.intercom-bubble.is-self {
    align-self: flex-end;
    border-radius: 14px 4px 14px 14px;
    border-color: transparent;
    background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(13, 148, 136, 0.18);
}

.intercom-bubble.is-self.is-grouped {
    border-radius: 14px 12px 12px 14px;
}

.intercom-bubble.is-targeted {
    border-color: color-mix(in srgb, #f59e0b 65%, var(--surface-border));
    border-left: 3px solid #f59e0b;
    background: color-mix(in srgb, #f59e0b 9%, var(--surface-card));
    box-shadow: 0 2px 8px rgba(245, 158, 11, 0.12);
}

.intercom-msg-body {
    margin: 0;
    font-size: 0.86rem;
    line-height: 1.44;
    color: var(--text-color);
    white-space: pre-wrap;
    word-break: break-word;
}

.intercom-bubble.is-self .intercom-msg-body {
    color: #ffffff;
}

.intercom-bubble-meta {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.26rem;
    margin-top: 0.05rem;
}

.intercom-all-note,
.intercom-meta-sep,
.intercom-msg-time {
    font-size: 0.67rem;
    font-weight: 500;
    color: var(--text-secondary-color);
    line-height: 1;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.intercom-bubble.is-self .intercom-all-note,
.intercom-bubble.is-self .intercom-meta-sep,
.intercom-bubble.is-self .intercom-msg-time {
    color: rgba(255, 255, 255, 0.78);
}

.intercom-msg-footer {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    padding-top: 0.08rem;
}

.intercom-msg-footer.is-self {
    justify-content: flex-end;
}

.intercom-ack-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.28rem;
    font-size: 0.7rem;
    font-weight: 600;
    padding: 0.16rem 0.52rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 13%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #10b981 26%, transparent);
    color: #047857;
}

:global(.app-dark) .intercom-ack-chip {
    color: #34d399;
}

.intercom-card-ack-btn {
    width: auto !important;
    flex-shrink: 0;
    font-size: 0.73rem !important;
    padding: 0.22rem 0.6rem !important;
    border-radius: 999px !important;
}

.intercom-feed-anchor {
    height: 1px;
}

/* =========================================================================
   COMPOSER FOOTER
   ========================================================================= */
.intercom-composer {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    width: 100%;
}

.intercom-composer-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.intercom-target-track {
    display: inline-flex;
    align-items: center;
    gap: 0.18rem;
    padding: 0.2rem;
    border-radius: 999px;
    background: var(--surface-ground);
    border: 1px solid var(--surface-border);
}

.intercom-target-pill {
    padding: 0.24rem 0.6rem;
    border-radius: 999px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary-color);
    font-size: 0.73rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
    white-space: nowrap;
}

.intercom-target-pill:hover {
    color: var(--text-color);
}

.intercom-target-pill.is-active {
    background: var(--primary-color);
    color: #ffffff;
    box-shadow: 0 1px 2px rgba(13, 148, 136, 0.25);
}

.intercom-composer-top-right {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    margin-left: auto;
}

.intercom-ack-quick-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    height: 1.9rem;
    padding: 0 0.62rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, #10b981 42%, var(--surface-border));
    background: color-mix(in srgb, #10b981 12%, var(--surface-card));
    color: #047857;
    font-size: 0.73rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
    white-space: nowrap;
}

.intercom-ack-quick-btn:hover:not(:disabled) {
    background: #10b981;
    border-color: #10b981;
    color: #ffffff;
}

.intercom-ack-quick-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

:global(.app-dark) .intercom-ack-quick-btn {
    color: #34d399;
}

.intercom-ack-pending-dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: #f59e0b;
    flex-shrink: 0;
}

.intercom-presets-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.16rem;
    height: 1.9rem;
    padding: 0 0.48rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-secondary-color);
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-presets-toggle:hover,
.intercom-presets-toggle.is-open {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 40%,
        var(--surface-border)
    );
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 8%,
        var(--surface-card)
    );
}

/* Quick Presets */
.intercom-quick-section {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
}

.intercom-doctor-preset-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.intercom-doctor-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}

.intercom-doctor-tab {
    padding: 0.16rem 0.52rem;
    border-radius: 999px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary-color);
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    cursor: pointer;
    transition: all 0.14s ease;
}

.intercom-doctor-tab.is-active {
    background: color-mix(
        in srgb,
        var(--primary-color) 11%,
        var(--surface-card)
    );
    border-color: color-mix(
        in srgb,
        var(--primary-color) 28%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.intercom-quick-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.34rem;
}

.intercom-preset-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    padding: 0.3rem 0.62rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    color: var(--text-color);
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
    line-height: 1.25;
}

.intercom-preset-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary-color);
    flex-shrink: 0;
    transition: color 0.15s ease;
}

.intercom-preset-btn:hover:not(:disabled) {
    border-color: color-mix(
        in srgb,
        var(--primary-color) 55%,
        var(--surface-border)
    );
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 8%,
        var(--surface-card)
    );
}

.intercom-preset-btn:hover:not(:disabled) .intercom-preset-icon {
    color: var(--primary-color);
}

.intercom-preset-btn--reply:hover:not(:disabled) {
    border-color: color-mix(in srgb, #10b981 55%, var(--surface-border));
    color: #047857;
    background: color-mix(in srgb, #10b981 10%, var(--surface-card));
}

.intercom-preset-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* Unified Rounded Composer Bar */
.intercom-input-shell {
    display: flex;
    align-items: flex-end;
    gap: 0.45rem;
    padding: 0.35rem 0.35rem 0.35rem 0.75rem;
    border-radius: 14px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        background-color 0.16s ease;
}

.intercom-input-shell:focus-within {
    border-color: var(--primary-color);
    background: var(--surface-card);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--primary-color) 14%, transparent);
}

.intercom-textarea {
    flex: 1;
    width: 100%;
    font-size: 0.85rem !important;
    line-height: 1.45 !important;
    padding: 0.35rem 0 !important;
    border: none !important;
    background: transparent !important;
    box-shadow: none !important;
    resize: none;
    max-height: 6.5rem;
}

.intercom-send-btn {
    width: 2.25rem;
    height: 2.25rem;
    padding: 0;
    flex-shrink: 0;
    border-radius: 10px;
    border: 1px solid transparent;
    background: color-mix(
        in srgb,
        var(--surface-border) 70%,
        var(--surface-card)
    );
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: not-allowed;
    transition: all 0.16s ease;
}

.intercom-send-btn.is-ready {
    background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
    color: #ffffff;
    cursor: pointer;
    box-shadow: 0 2px 6px rgba(13, 148, 136, 0.25);
}

.intercom-send-btn.is-ready:hover:not(:disabled) {
    filter: brightness(1.06);
    transform: translateY(-1px);
}

.intercom-send-btn:disabled {
    opacity: 0.7;
}

.intercom-error-text {
    margin: 0;
    font-size: 0.75rem;
    color: #ef4444;
    font-weight: 600;
}

@media (prefers-reduced-motion: reduce) {
    .intercom-live-dot.is-live {
        animation: none;
    }
}
</style>
