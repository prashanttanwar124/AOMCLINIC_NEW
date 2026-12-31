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
    MessagesSquare,
    PackageX,
    PhoneCall,
    RefreshCw,
    Send,
    Volume2,
    VolumeX,
    X,
    Zap,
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
        const scrollEl = feedEndRef.value?.closest(
            '.intercom-drawer-pt-content, .p-drawer-content',
        ) as HTMLElement | null;

        if (!scrollEl) {
            return;
        }

        scrollEl.scrollTo({
            top: scrollEl.scrollHeight,
            behavior,
        });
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
    isFromDoctor: boolean;
    showRoleBadge: boolean;
    showDateDivider: boolean;
    dateDividerLabel: string;
    isGroupedWithPrev: boolean;
    fullTimestampTitle: string;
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
        const normalizedRole = msg.senderRole.trim().toLowerCase();
        const isFromDoctor = normalizedRole === 'doctor';
        const formattedRole = formatRoleLabel(msg.senderRole);
        const showRoleBadge =
            msg.senderName.trim().toLowerCase() !== formattedRole.toLowerCase();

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

        const fullTimestampTitle = [msg.dateLabel, msg.timeLabel]
            .filter(Boolean)
            .join(' · ');

        return {
            msg,
            isOlder,
            isSelf,
            isTargeted,
            isFromDoctor,
            showRoleBadge,
            showDateDivider,
            dateDividerLabel,
            isGroupedWithPrev,
            fullTimestampTitle,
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

function getStaffQuestionMeta(label: string): {
    icon: LucideIcon;
    tone: 'amber' | 'sky' | 'rose' | 'teal';
} {
    const lower = label.toLowerCase();

    if (lower.includes('priority')) {
        return { icon: AlertCircle, tone: 'amber' };
    }

    if (lower.includes('phone') || lower.includes('call')) {
        return { icon: PhoneCall, tone: 'sky' };
    }

    if (lower.includes('stock') || lower.includes('medicine')) {
        return { icon: PackageX, tone: 'rose' };
    }

    return { icon: FileSignature, tone: 'teal' };
}

const composerPlaceholder = computed<string>(() => {
    if (selectedTarget.value === 'all') {
        return 'Write a message to clinic team...';
    }

    return `Write a message to ${formatRoleLabel(selectedTarget.value)}...`;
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
        <!-- Topbar Intercom Controls (Unified Clinical Widget) -->
        <div
            class="intercom-topbar-controls"
            :class="{ 'has-unread': unreadCount > 0 }"
        >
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
                    <VolumeX v-if="isMuted" :size="16" :stroke-width="1.65" />
                    <Volume2 v-else :size="16" :stroke-width="1.65" />
                </span>
            </button>

            <span class="intercom-topbar-sep" aria-hidden="true" />

            <button
                type="button"
                class="intercom-trigger-btn"
                aria-label="Open Clinic Intercom"
                v-tooltip.bottom="'Clinic Intercom'"
                @click="openDrawer"
            >
                <span class="intercom-trigger-icon" aria-hidden="true">
                    <MessagesSquare :size="15" :stroke-width="1.75" />
                </span>
                <span
                    class="intercom-trigger-dot"
                    :class="realtimeConnected ? 'is-live' : 'is-sync'"
                    aria-hidden="true"
                />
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
                            <BellRing :size="14" :stroke-width="1.65" />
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
            block-scroll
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
                            <MessagesSquare :size="18" :stroke-width="1.7" />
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
                                <span
                                    v-if="formattedTodayDate"
                                    aria-hidden="true"
                                    >·</span
                                >
                                <span v-if="formattedTodayDate">
                                    {{ formattedTodayDate }}
                                </span>
                            </span>
                        </div>
                    </div>

                    <div class="intercom-header-actions">
                        <div class="intercom-action-capsule">
                            <button
                                type="button"
                                class="intercom-capsule-btn"
                                aria-label="Test intercom chime"
                                v-tooltip.bottom="'Test chime sound'"
                                @click="testChime"
                            >
                                <BellRing :size="15" :stroke-width="1.65" />
                            </button>
                            <button
                                type="button"
                                class="intercom-capsule-btn"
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
                                    :size="15"
                                    :stroke-width="1.65"
                                />
                                <Volume2
                                    v-else
                                    :size="15"
                                    :stroke-width="1.65"
                                />
                            </button>
                            <button
                                type="button"
                                class="intercom-capsule-btn"
                                :disabled="loading"
                                aria-label="Refresh intercom feed"
                                v-tooltip.bottom="'Refresh feed'"
                                @click="fetchMessages(olderLoaded)"
                            >
                                <RefreshCw
                                    :size="14"
                                    :stroke-width="1.65"
                                    :class="{ 'intercom-spin': loading }"
                                />
                            </button>
                        </div>

                        <button
                            type="button"
                            class="intercom-close-btn"
                            aria-label="Close Clinic Intercom"
                            v-tooltip.bottom="'Close'"
                            @click="drawerOpen = false"
                        >
                            <X :size="16" :stroke-width="1.65" />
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
                        <BellRing :size="14" :stroke-width="1.65" />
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
                            :stroke-width="1.65"
                            class="intercom-spin"
                        />
                        <History v-else :size="13" :stroke-width="1.65" />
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
                            :stroke-width="1.65"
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
                        <MessagesSquare :size="22" :stroke-width="1.65" />
                    </span>
                    <strong class="intercom-state-title">
                        No messages in today's shift yet
                    </strong>
                    <p class="intercom-state-copy">
                        Tap a quick preset or send a short message below to
                        alert Doctor, Reception, or Pharmacy instantly.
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
                                            v-if="item.showRoleBadge"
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
                                        <span
                                            v-else-if="item.isFromDoctor"
                                            class="intercom-doctor-dot"
                                            aria-hidden="true"
                                        />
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
                                            :size="11"
                                            :stroke-width="1.75"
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

                                <!-- Message Bubble (Inline Compact Timestamp) -->
                                <div
                                    class="intercom-bubble"
                                    :class="{
                                        'is-self': item.isSelf,
                                        'is-doctor':
                                            !item.isSelf &&
                                            item.isFromDoctor &&
                                            !item.isTargeted,
                                        'is-targeted': item.isTargeted,
                                        'is-grouped': item.isGroupedWithPrev,
                                        'is-older': item.isOlder,
                                    }"
                                >
                                    <p class="intercom-msg-body">
                                        {{ item.msg.body }}
                                    </p>
                                    <time
                                        class="intercom-msg-time"
                                        :title="item.fullTimestampTitle"
                                    >
                                        {{ item.msg.timeLabel }}
                                    </time>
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
                                            :stroke-width="1.7"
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
                                                :stroke-width="1.7"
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
                        <div class="intercom-today-quiet-pill">
                            <MessagesSquare :size="13" :stroke-width="1.7" />
                            <span>
                                Today's shift is quiet — send a quick update
                                below
                            </span>
                        </div>
                    </template>

                    <div ref="feedEndRef" class="intercom-feed-anchor" />
                </div>
            </div>

            <!-- Harmonized Clinical Composer Footer -->
            <template #footer>
                <div class="intercom-composer">
                    <!-- Row 1: Segmented Target Control + Quick Ack & Preset Toggle -->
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
                                <CheckCheck :size="14" :stroke-width="1.7" />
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
                                <Zap :size="13" :stroke-width="1.65" />
                                <ChevronDown
                                    v-if="showQuickPresets"
                                    :size="13"
                                    :stroke-width="1.65"
                                />
                                <ChevronUp
                                    v-else
                                    :size="13"
                                    :stroke-width="1.65"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- Row 2: Symmetrical 2x2 Quick Presets Grid -->
                    <div
                        v-if="showQuickPresets"
                        class="intercom-quick-section"
                    >
                        <template v-if="isDoctor">
                            <div class="intercom-doctor-tabs" role="tablist">
                                <button
                                    type="button"
                                    role="tab"
                                    :aria-selected="doctorPresetTab === 'pings'"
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

                            <div
                                v-if="doctorPresetTab === 'pings'"
                                class="intercom-quick-grid"
                            >
                                <button
                                    v-for="preset in DOCTOR_QUICK_PINGS"
                                    :key="preset.label"
                                    type="button"
                                    class="intercom-preset-tile intercom-preset-tile--ping"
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
                                        class="intercom-preset-tile__icon is-teal"
                                        aria-hidden="true"
                                    >
                                        <BellRing
                                            :size="13"
                                            :stroke-width="1.65"
                                        />
                                    </span>
                                    <span class="intercom-preset-tile__label">
                                        {{ preset.label }}
                                    </span>
                                </button>
                            </div>

                            <div v-else class="intercom-quick-grid">
                                <button
                                    v-for="preset in DOCTOR_QUICK_REPLIES"
                                    :key="preset.label"
                                    type="button"
                                    class="intercom-preset-tile intercom-preset-tile--reply"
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
                                        class="intercom-preset-tile__icon is-emerald"
                                        aria-hidden="true"
                                    >
                                        <CheckCheck
                                            :size="13"
                                            :stroke-width="1.65"
                                        />
                                    </span>
                                    <span class="intercom-preset-tile__label">
                                        {{ preset.label }}
                                    </span>
                                </button>
                            </div>
                        </template>

                        <div v-else class="intercom-quick-grid">
                            <button
                                v-for="preset in STAFF_QUICK_QUESTIONS"
                                :key="preset.label"
                                type="button"
                                class="intercom-preset-tile"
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
                                    class="intercom-preset-tile__icon"
                                    :class="`is-${getStaffQuestionMeta(preset.label).tone}`"
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="
                                            getStaffQuestionMeta(preset.label)
                                                .icon
                                        "
                                        :size="13"
                                        :stroke-width="1.65"
                                    />
                                </span>
                                <span class="intercom-preset-tile__label">
                                    {{ preset.label }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Row 3: Unified Clinical Composer Bar -->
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
                                :size="15"
                                :stroke-width="1.65"
                                class="intercom-spin"
                            />
                            <Send v-else :size="15" :stroke-width="1.65" />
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
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.45);
    }

    65% {
        box-shadow: 0 0 0 5px rgba(16, 185, 129, 0);
    }
}

/* =========================================================================
   TOPBAR TRIGGER PILL (38px LIQUID FROSTED GLASS)
   ========================================================================= */
.intercom-topbar-controls {
    display: inline-flex;
    align-items: center;
    height: 38px;
    padding: 0 4px;
    gap: 2px;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border);
    background-color: var(--mc-glass-bg);
    background-image: var(--mc-glass-sheen);
    box-shadow: var(--mc-glass-shadow);
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        background-color 0.16s ease;
}

.intercom-topbar-controls:hover {
    border-color: var(--mc-brand-border);
    background-color: var(--mc-glass-bg-strong);
}

.intercom-topbar-controls.has-unread {
    border-color: rgba(220, 38, 38, 0.35);
    box-shadow:
        0 0 0 3px rgba(220, 38, 38, 0.1),
        var(--mc-glass-shadow);
}

.intercom-topbar-sep {
    width: 1px;
    height: 16px;
    background: var(--mc-line);
    flex-shrink: 0;
}

.intercom-mute-btn {
    width: 30px;
    height: 30px;
    padding: 0;
    flex-shrink: 0;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.intercom-mute-btn:hover {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.intercom-mute-btn.is-muted {
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
}

.intercom-mute-btn.is-blocked {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.intercom-trigger-btn {
    position: relative;
    height: 30px;
    padding: 0 11px 0 8px;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink);
    font-family: inherit;
    font-size: 0.81rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.intercom-trigger-btn:hover {
    color: var(--mc-brand);
    background: var(--mc-badge-mint-bg);
}

.intercom-trigger-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: var(--mc-brand);
}

.intercom-trigger-dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    flex-shrink: 0;
}

.intercom-trigger-dot.is-live {
    background: #10b981;
    animation: intercom-pulse 2.2s ease-out infinite;
}

.intercom-trigger-dot.is-sync {
    background: #f59e0b;
}

.intercom-unread-badge {
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    border-radius: 999px;
    background: #e11d48;
    color: #ffffff;
    font-size: 0.65rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
    font-variant-numeric: tabular-nums;
    box-shadow: 0 2px 6px rgba(225, 29, 72, 0.3);
}

@media (max-width: 768px) {
    .intercom-topbar-controls {
        position: relative;
        width: 36px;
        height: 36px;
        padding: 0;
        gap: 0;
        justify-content: center;
    }

    .intercom-mute-btn,
    .intercom-topbar-sep,
    .intercom-trigger-label {
        display: none;
    }

    .intercom-trigger-btn {
        width: 100%;
        height: 100%;
        padding: 0;
        gap: 0;
        justify-content: center;
    }

    .intercom-trigger-dot {
        position: absolute;
        top: 6px;
        right: 6px;
        box-shadow: 0 0 0 1.5px var(--mc-surface, #ffffff);
    }

    :global(html.app-dark .intercom-trigger-dot) {
        box-shadow: 0 0 0 1.5px var(--mc-surface, #11191c);
    }

    .intercom-unread-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        min-width: 16px;
        height: 16px;
        padding: 0 4px;
        font-size: 0.6rem;
    }
}

@media (max-width: 480px) {
    .intercom-topbar-controls {
        width: 34px;
        height: 34px;
    }
}

/* =========================================================================
   CORNER TOAST NOTIFICATION
   ========================================================================= */
.intercom-toast-card {
    display: flex;
    flex-direction: column;
    gap: 0.32rem;
    cursor: pointer;
    width: 100%;
    font-family: var(--mc-font-sans);
}

.intercom-toast-header {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    font-weight: 700;
    font-size: 0.875rem;
    letter-spacing: -0.015em;
    line-height: 1.3;
    color: var(--mc-ink);
}

.intercom-toast-icon {
    width: 34px;
    height: 34px;
    border-radius: 11px;
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.intercom-toast-summary {
    color: var(--mc-ink);
    font-weight: 700;
}

.intercom-toast-detail {
    margin: 0;
    padding-left: calc(34px + 0.65rem);
    font-size: 0.81rem;
    line-height: 1.45;
    color: var(--mc-ink-2);
}

.intercom-toast-hint {
    padding-left: calc(34px + 0.65rem);
    font-size: 0.72rem;
    font-weight: 600;
    color: var(--mc-brand);
}

/* =========================================================================
   FLOATING 22px SOLID OPAQUE DRAWER
   ========================================================================= */
:global(.intercom-drawer) {
    margin: 12px !important;
    height: calc(100dvh - 24px) !important;
    max-height: calc(100dvh - 24px) !important;
    border-radius: 22px !important;
    overflow: hidden !important;
    border: 1px solid var(--mc-popup-border) !important;
    background: var(--mc-popup-bg) !important;
    background-color: var(--mc-popup-bg) !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
    box-shadow: var(--mc-popup-shadow) !important;
}

:global(.intercom-drawer .intercom-drawer-pt-header) {
    padding: 0.95rem 1.1rem !important;
    background: #ffffff !important;
    border-bottom: 1px solid var(--mc-line) !important;
}

:global(html.app-dark .intercom-drawer .intercom-drawer-pt-header) {
    background: #10191e !important;
}

:global(.intercom-drawer .intercom-drawer-pt-content) {
    padding: 0 !important;
    background: var(--mc-popup-bg) !important;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    scrollbar-width: thin;
    scrollbar-color: rgba(76, 91, 97, 0.25) transparent;
}

:global(.intercom-drawer .intercom-drawer-pt-content::-webkit-scrollbar) {
    width: 6px;
}

:global(.intercom-drawer .intercom-drawer-pt-content::-webkit-scrollbar-thumb) {
    background: rgba(76, 91, 97, 0.24);
    border-radius: 999px;
}

:global(html.app-dark .intercom-drawer .intercom-drawer-pt-content) {
    scrollbar-color: rgba(154, 176, 171, 0.26) transparent;
}

:global(.intercom-drawer .intercom-drawer-pt-footer) {
    padding: 0.85rem 1.05rem 0.98rem !important;
    background: #f8fbfa !important;
    border-top: 1px solid var(--mc-line) !important;
}

:global(html.app-dark .intercom-drawer .intercom-drawer-pt-footer) {
    background: #0d1519 !important;
}

@media (max-width: 640px) {
    :global(.intercom-drawer) {
        margin: 0 !important;
        height: 100dvh !important;
        width: 100% !important;
        max-width: 100%;
        border-radius: 0 !important;
    }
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
    gap: 0.68rem;
    min-width: 0;
}

.intercom-header-icon {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 13px;
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
    border: 1px solid var(--mc-brand-border);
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
    font-family: var(--mc-font-display);
    font-size: 0.98rem;
    font-weight: 700;
    letter-spacing: -0.022em;
    color: var(--mc-ink);
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.intercom-role-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.12rem 0.52rem;
    border-radius: 999px;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.015em;
    line-height: 1.25;
    white-space: nowrap;
}

.intercom-drawer-subtitle {
    display: inline-flex;
    align-items: center;
    gap: 0.34rem;
    font-size: 0.73rem;
    font-weight: 500;
    color: var(--mc-ink-2);
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.intercom-live-dot {
    width: 0.44rem;
    height: 0.44rem;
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
    gap: 0.4rem;
    flex-shrink: 0;
}

.intercom-action-capsule {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    padding: 3px;
    border-radius: 999px;
    background: var(--mc-glass-bg-subtle);
    border: 1px solid var(--mc-line);
}

.intercom-capsule-btn {
    width: 28px;
    height: 28px;
    padding: 0;
    border: none;
    border-radius: 999px;
    background: transparent;
    color: var(--mc-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        background-color 0.14s ease,
        color 0.14s ease,
        box-shadow 0.14s ease;
}

.intercom-capsule-btn:hover:not(:disabled) {
    background: var(--mc-surface);
    color: var(--mc-brand);
    box-shadow: 0 2px 6px rgba(15, 23, 26, 0.06);
}

:global(html.app-dark .intercom-capsule-btn:hover:not(:disabled)) {
    background: rgba(255, 255, 255, 0.12);
}

.intercom-capsule-btn.is-muted {
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
}

.intercom-capsule-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.intercom-close-btn {
    width: 32px;
    height: 32px;
    padding: 0;
    border-radius: 999px;
    border: 1px solid var(--mc-line);
    background: var(--mc-glass-bg-subtle);
    color: var(--mc-ink-2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition:
        background-color 0.14s ease,
        border-color 0.14s ease,
        color 0.14s ease;
}

.intercom-close-btn:hover {
    background: var(--mc-badge-rose-bg);
    border-color: var(--mc-danger-border);
    color: var(--mc-badge-rose-ink);
}

/* =========================================================================
   PASTEL ROLE & TARGET TONES
   ========================================================================= */
.intercom-role-pill.is-teal,
.intercom-micro-role.is-teal,
.intercom-role-pill.is-emerald,
.intercom-micro-role.is-emerald,
.intercom-target-chip.is-emerald {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.intercom-role-pill.is-amber,
.intercom-micro-role.is-amber,
.intercom-target-chip.is-amber {
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
}

.intercom-role-pill.is-sky,
.intercom-micro-role.is-sky,
.intercom-target-chip.is-sky {
    background: var(--mc-badge-sky-bg);
    color: var(--mc-badge-sky-ink);
}

.intercom-role-pill.is-slate,
.intercom-micro-role.is-slate,
.intercom-target-chip.is-slate {
    background: var(--mc-subtle);
    color: var(--mc-ink-2);
}

/* =========================================================================
   DRAWER BODY & FEED
   ========================================================================= */
.intercom-drawer-body {
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    padding: 0.95rem 1rem 0.9rem;
    min-height: 100%;
}

.intercom-audio-unlock-banner {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.54rem 0.85rem;
    border-radius: 14px;
    border: 1px solid var(--mc-warn-border);
    background: var(--mc-warn-bg);
    color: var(--mc-warn-ink);
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: filter 0.15s ease;
}

.intercom-audio-unlock-banner:hover {
    filter: brightness(0.97);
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
    padding: 0.36rem 0.85rem;
    border-radius: 999px;
    border: 1px solid var(--mc-glass-border);
    background: var(--mc-glass-bg-subtle);
    color: var(--mc-ink-2);
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        color 0.15s ease,
        background-color 0.15s ease;
}

.intercom-history-pill:hover:not(:disabled) {
    border-color: var(--mc-brand-border);
    background: var(--mc-surface);
    color: var(--mc-brand);
}

.intercom-history-pill:disabled {
    opacity: 0.6;
    cursor: wait;
}

.intercom-state-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.58rem;
    padding: 3.25rem 1.4rem;
    margin: auto 0;
    color: var(--mc-ink-2);
}

.intercom-state-icon {
    color: var(--mc-brand);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.intercom-empty-circle {
    width: 3.4rem;
    height: 3.4rem;
    border-radius: 18px;
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
    border: 1px solid var(--mc-brand-border);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 0.25rem;
    box-shadow: 0 8px 22px -10px rgba(11, 110, 92, 0.25);
}

.intercom-state-title {
    font-size: 0.92rem;
    font-weight: 700;
    color: var(--mc-ink);
}

.intercom-state-copy {
    margin: 0;
    font-size: 0.81rem;
    line-height: 1.5;
    max-width: 19.5rem;
    color: var(--mc-ink-2);
}

.intercom-feed-list {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.intercom-date-divider {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    margin: 0.35rem 0 0.1rem;
}

.intercom-date-divider::before,
.intercom-date-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--mc-line);
}

.intercom-date-divider span {
    padding: 0.2rem 0.72rem;
    border-radius: 999px;
    background: var(--mc-glass-bg-subtle);
    border: 1px solid var(--mc-line);
    color: var(--mc-ink-3);
    font-size: 0.67rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    white-space: nowrap;
}

.intercom-today-quiet-pill {
    margin: 0.1rem auto 0.35rem;
    display: inline-flex;
    align-items: center;
    gap: 0.42rem;
    padding: 0.44rem 0.85rem;
    border-radius: 999px;
    border: 1px dashed var(--mc-line-strong);
    background: var(--mc-glass-bg-subtle);
    color: var(--mc-ink-2);
    font-size: 0.75rem;
    font-weight: 500;
}

/* =========================================================================
   FROSTED 16px CHAT BUBBLES & AVATARS
   ========================================================================= */
.intercom-msg-row {
    display: flex;
    align-items: flex-start;
    gap: 0.58rem;
    max-width: 92%;
}

.intercom-msg-row.is-grouped {
    margin-top: -0.58rem;
}

.intercom-msg-row.is-self {
    margin-left: auto;
    flex-direction: row-reverse;
    max-width: 86%;
}

.intercom-msg-row.is-older {
    opacity: 0.92;
}

.intercom-avatar-slot {
    width: 1.9rem;
    flex-shrink: 0;
    padding-top: 0.08rem;
}

.intercom-avatar {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.66rem;
    font-weight: 800;
    letter-spacing: 0.02em;
}

.intercom-avatar.is-amber {
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
}

.intercom-avatar.is-sky {
    background: var(--mc-badge-sky-bg);
    color: var(--mc-badge-sky-ink);
}

.intercom-avatar.is-emerald,
.intercom-avatar.is-teal {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.intercom-avatar.is-slate {
    background: var(--mc-subtle);
    color: var(--mc-ink-2);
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
    padding: 0 0.14rem;
}

.intercom-msg-header.is-self {
    justify-content: flex-end;
}

.intercom-sender-name {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--mc-ink);
    line-height: 1.2;
}

.intercom-doctor-dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 999px;
    background: #f59e0b;
    flex-shrink: 0;
}

.intercom-self-label {
    font-size: 0.71rem;
    font-weight: 600;
    color: var(--mc-ink-3);
}

.intercom-micro-role,
.intercom-target-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.18rem;
    padding: 0.08rem 0.46rem;
    border-radius: 999px;
    font-size: 0.63rem;
    font-weight: 700;
    line-height: 1.25;
}

.intercom-ping-badge {
    display: inline-flex;
    align-items: center;
    padding: 0.08rem 0.48rem;
    border-radius: 999px;
    background: #f59e0b;
    color: #ffffff;
    font-size: 0.63rem;
    font-weight: 700;
    line-height: 1.25;
}

.intercom-bubble {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    column-gap: 0.68rem;
    row-gap: 0.2rem;
    padding: 0.62rem 0.88rem;
    border-radius: 6px 16px 16px 16px;
    border: 1px solid var(--mc-glass-border);
    background: rgba(255, 255, 255, 0.72);
    box-shadow:
        0 4px 14px -6px rgba(15, 23, 26, 0.07),
        inset 0 1px 0 rgba(255, 255, 255, 0.9);
    align-self: flex-start;
    max-width: 100%;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

:global(html.app-dark .intercom-bubble) {
    background: rgba(255, 255, 255, 0.075);
    border-color: rgba(255, 255, 255, 0.12);
    box-shadow: 0 4px 16px -6px rgba(0, 0, 0, 0.35);
}

.intercom-bubble.is-grouped {
    border-radius: 16px;
}

.intercom-bubble.is-doctor {
    border-color: var(--mc-warn-border);
    background: var(--mc-warn-bg);
}

.intercom-bubble.is-self {
    align-self: flex-end;
    border-radius: 16px 6px 16px 16px;
    border-color: transparent;
    background: linear-gradient(135deg, #095c4d 0%, #0e8a74 100%);
    color: #ffffff;
    box-shadow: 0 6px 16px -6px rgba(9, 92, 77, 0.4);
}

.intercom-bubble.is-self.is-grouped {
    border-radius: 16px;
}

.intercom-bubble.is-targeted {
    border-color: var(--mc-warn-border);
    border-left: 3px solid #f59e0b;
    background: var(--mc-warn-bg);
    box-shadow: 0 4px 14px -4px rgba(245, 158, 11, 0.18);
}

.intercom-msg-body {
    margin: 0;
    font-size: 0.855rem;
    line-height: 1.46;
    color: var(--mc-ink);
    white-space: pre-wrap;
    word-break: break-word;
}

.intercom-bubble.is-self .intercom-msg-body {
    color: #ffffff;
}

.intercom-msg-time {
    margin-left: auto;
    font-size: 0.66rem;
    font-weight: 500;
    color: var(--mc-ink-3);
    line-height: 1.35;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.intercom-bubble.is-self .intercom-msg-time {
    color: rgba(255, 255, 255, 0.82);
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
    padding: 0.18rem 0.56rem;
    border-radius: 999px;
    background: var(--mc-badge-mint-bg);
    border: 1px solid var(--mc-brand-border);
    color: var(--mc-badge-mint-ink);
}

.intercom-card-ack-btn {
    width: auto !important;
    flex-shrink: 0;
    font-size: 0.73rem !important;
    padding: 0.22rem 0.64rem !important;
    border-radius: 999px !important;
}

.intercom-feed-anchor {
    height: 1px;
}

/* =========================================================================
   COMPOSER FOOTER (OBSIDIAN TARGET PILLS + PASTEL PRESET TILES)
   ========================================================================= */
.intercom-composer {
    display: flex;
    flex-direction: column;
    gap: 0.62rem;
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
    gap: 2px;
    padding: 3px;
    border-radius: 999px;
    background: var(--mc-glass-bg-subtle);
    border: 1px solid var(--mc-line);
}

.intercom-target-pill {
    padding: 0.28rem 0.68rem;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2);
    font-family: inherit;
    font-size: 0.73rem;
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 0.14s ease,
        color 0.14s ease,
        box-shadow 0.14s ease;
    white-space: nowrap;
}

.intercom-target-pill:hover {
    color: var(--mc-ink);
}

.intercom-target-pill.is-active {
    background: var(--mc-pill-dark);
    color: var(--mc-pill-dark-ink);
    box-shadow: 0 4px 10px -4px rgba(15, 23, 26, 0.28);
}

.intercom-composer-top-right {
    display: inline-flex;
    align-items: center;
    gap: 0.34rem;
    margin-left: auto;
}

.intercom-ack-quick-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    height: 30px;
    padding: 0 0.68rem;
    border-radius: 999px;
    border: 1px solid var(--mc-brand-border);
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
    font-family: inherit;
    font-size: 0.73rem;
    font-weight: 700;
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
    white-space: nowrap;
}

.intercom-ack-quick-btn:hover:not(:disabled) {
    background: #0b6e5c;
    border-color: #0b6e5c;
    color: #ffffff;
}

.intercom-ack-quick-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.intercom-ack-pending-dot {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: #f59e0b;
    flex-shrink: 0;
}

.intercom-presets-toggle {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    height: 30px;
    padding: 0 8px;
    border-radius: 999px;
    border: 1px solid var(--mc-line);
    background: var(--mc-glass-bg-subtle);
    color: var(--mc-ink-2);
    cursor: pointer;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.intercom-presets-toggle:hover {
    color: var(--mc-ink);
    background: var(--mc-surface);
}

.intercom-presets-toggle.is-open {
    color: var(--mc-brand);
}

.intercom-quick-section {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.intercom-doctor-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.24rem;
}

.intercom-doctor-tab {
    padding: 0.2rem 0.62rem;
    border-radius: 999px;
    border: none;
    background: transparent;
    color: var(--mc-ink-2);
    font-family: inherit;
    font-size: 0.71rem;
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color 0.14s ease,
        color 0.14s ease;
}

.intercom-doctor-tab.is-active {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.intercom-quick-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.42rem;
}

.intercom-preset-tile {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 0.66rem;
    border-radius: 14px;
    border: 1px solid var(--mc-line);
    background: rgba(255, 255, 255, 0.62);
    color: var(--mc-ink);
    font-family: inherit;
    font-size: 0.75rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    min-width: 0;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease,
        color 0.15s ease,
        box-shadow 0.15s ease,
        transform 0.14s ease;
}

:global(html.app-dark .intercom-preset-tile) {
    background: rgba(255, 255, 255, 0.055);
    border-color: rgba(255, 255, 255, 0.1);
}

.intercom-preset-tile:hover:not(:disabled) {
    border-color: var(--mc-brand-border);
    background: var(--mc-surface);
    color: var(--mc-brand);
    box-shadow: 0 6px 16px -8px rgba(15, 23, 26, 0.14);
    transform: translateY(-1px);
}

:global(html.app-dark .intercom-preset-tile:hover:not(:disabled)) {
    background: rgba(255, 255, 255, 0.1);
}

.intercom-preset-tile--reply:hover:not(:disabled) {
    color: var(--mc-badge-mint-ink);
}

.intercom-preset-tile:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.intercom-preset-tile__icon {
    width: 1.65rem;
    height: 1.65rem;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.intercom-preset-tile__icon.is-amber {
    background: var(--mc-badge-amber-bg);
    color: var(--mc-badge-amber-ink);
}

.intercom-preset-tile__icon.is-sky {
    background: var(--mc-badge-sky-bg);
    color: var(--mc-badge-sky-ink);
}

.intercom-preset-tile__icon.is-rose {
    background: var(--mc-badge-rose-bg);
    color: var(--mc-badge-rose-ink);
}

.intercom-preset-tile__icon.is-teal,
.intercom-preset-tile__icon.is-emerald {
    background: var(--mc-badge-mint-bg);
    color: var(--mc-badge-mint-ink);
}

.intercom-preset-tile__label {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Crisp Airy Composer Input Bar */
.intercom-input-shell {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    min-height: 2.85rem;
    padding: 4px 4px 4px 15px;
    border-radius: 999px;
    border: 1px solid var(--mc-input-border, rgba(15, 23, 26, 0.16));
    background: var(--mc-input-bg, rgba(255, 255, 255, 0.9));
    box-shadow:
        0 1px 2px rgba(15, 23, 26, 0.04),
        inset 0 1px 2px rgba(15, 23, 26, 0.03);
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        background-color 0.16s ease;
}

.intercom-input-shell:hover:not(:focus-within) {
    border-color: var(--mc-input-border-hover, rgba(15, 23, 26, 0.28));
}

.intercom-input-shell:focus-within {
    border-color: var(--mc-brand);
    background: var(--mc-surface);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--mc-brand) 16%, transparent);
}

.intercom-textarea {
    flex: 1;
    width: 100%;
    font-size: 0.84rem !important;
    line-height: 1.45 !important;
    padding: 0.24rem 0.125rem !important;
    border: none !important;
    border-radius: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    resize: none;
    max-height: 6rem;
}

.intercom-send-btn {
    width: 36px;
    height: 36px;
    padding: 0;
    flex-shrink: 0;
    border-radius: 999px;
    border: none;
    background: var(--mc-line-strong);
    color: var(--mc-ink-3);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: not-allowed;
    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        transform 0.14s ease,
        box-shadow 0.15s ease;
}

.intercom-send-btn.is-ready {
    background: var(--mc-pill-dark);
    color: var(--mc-pill-dark-ink);
    cursor: pointer;
    box-shadow: 0 6px 14px -5px rgba(15, 23, 26, 0.34);
}

.intercom-send-btn.is-ready:hover:not(:disabled) {
    transform: scale(1.04);
}

.intercom-send-btn:disabled {
    opacity: 0.72;
}

.intercom-error-text {
    margin: 0;
    font-size: 0.75rem;
    color: var(--mc-danger-ink);
    font-weight: 600;
}

@media (prefers-reduced-motion: reduce) {
    .intercom-trigger-dot.is-live,
    .intercom-live-dot.is-live {
        animation: none;
    }
}
</style>
