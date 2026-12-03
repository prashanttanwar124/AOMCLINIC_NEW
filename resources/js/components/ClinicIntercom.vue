<script setup lang="ts">
import {
    BellRing,
    CheckCheck,
    History,
    LoaderCircle,
    Radio,
    RefreshCw,
    Send,
    Volume2,
    VolumeX,
} from '@lucide/vue';
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import Toast from 'primevue/toast';
import { nextTick, ref, watch } from 'vue';
import { useClinicIntercom } from '@/composables/useClinicIntercom';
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

function scrollToBottom(): void {
    nextTick(() => {
        feedEndRef.value?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    });
}

watch(
    () => [drawerOpen.value, todayMessages.value.length] as const,
    ([open]) => {
        if (open) {
            scrollToBottom();
        }
    },
);

function handleComposerKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendCustomMessage();
    }
}

function getTargetSeverity(
    targetRole: string,
): 'secondary' | 'info' | 'warn' | 'success' {
    switch (targetRole) {
        case 'doctor':
            return 'warn';
        case 'reception':
            return 'info';
        case 'pharmacy':
            return 'success';
        default:
            return 'secondary';
    }
}
</script>

<template>
    <div class="clinic-intercom-root">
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
                <VolumeX v-if="isMuted" :size="18" class="intercom-svg-icon" />
                <Volume2 v-else :size="18" class="intercom-svg-icon" />
            </button>

            <button
                type="button"
                class="intercom-trigger-btn"
                :class="{ 'has-unread': unreadCount > 0 }"
                aria-label="Open Clinic Intercom"
                v-tooltip.bottom="'Clinic Intercom'"
                @click="openDrawer"
            >
                <Radio
                    :size="18"
                    class="intercom-trigger-icon intercom-svg-icon"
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
                        <span class="intercom-toast-icon">
                            <BellRing :size="15" />
                        </span>
                        <span class="intercom-toast-summary">{{
                            message.summary
                        }}</span>
                    </div>
                    <p class="intercom-toast-detail">{{ message.detail }}</p>
                    <span class="intercom-toast-hint"
                        >Click to open Clinic Intercom</span
                    >
                </div>
            </template>
        </Toast>

        <Drawer
            v-model:visible="drawerOpen"
            position="right"
            class="intercom-drawer"
            :style="{ width: '460px', maxWidth: '100vw' }"
        >
            <template #header>
                <div class="intercom-drawer-header">
                    <div class="intercom-drawer-title-group">
                        <span class="intercom-header-icon">
                            <Radio :size="20" class="intercom-svg-icon" />
                        </span>
                        <div>
                            <div class="intercom-drawer-title-row">
                                <span class="intercom-drawer-title"
                                    >Clinic Intercom</span
                                >
                                <Tag
                                    :value="primaryRoleLabel"
                                    :severity="isDoctor ? 'warn' : 'info'"
                                    rounded
                                    class="intercom-role-tag"
                                />
                            </div>
                            <span class="intercom-drawer-subtitle">
                                <span
                                    class="intercom-live-dot"
                                    :class="
                                        realtimeConnected
                                            ? 'is-live'
                                            : 'is-sync'
                                    "
                                />
                                {{
                                    todayDate
                                        ? `Shift · ${todayDate} (IST)`
                                        : 'Real-time Clinic Feed'
                                }}
                                ·
                                {{ realtimeConnected ? 'Live' : 'Auto-sync' }}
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
                            <BellRing :size="18" class="intercom-svg-icon" />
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
                                :size="18"
                                class="intercom-svg-icon"
                            />
                            <Volume2
                                v-else
                                :size="18"
                                class="intercom-svg-icon"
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
                                :size="17"
                                class="intercom-svg-icon"
                                :class="{ 'intercom-spin': loading }"
                            />
                        </button>
                    </div>
                </div>
            </template>

            <div class="intercom-drawer-body">
                <button
                    v-if="audioBlocked && !isMuted"
                    type="button"
                    class="intercom-audio-unlock-banner"
                    @click="testChime"
                >
                    <BellRing :size="15" />
                    <span
                        >Browser paused sound — click here to enable chime</span
                    >
                </button>

                <div class="intercom-feed-toolbar">
                    <span class="intercom-feed-label">Today's Shift Feed</span>
                    <Button
                        v-if="hasOlder && !olderLoaded"
                        type="button"
                        label="View older messages"
                        severity="secondary"
                        outlined
                        size="small"
                        :loading="loadingOlder"
                        class="intercom-older-btn"
                        @click="loadOlderMessages"
                    >
                        <template #icon>
                            <History :size="14" />
                        </template>
                    </Button>
                    <span
                        v-else-if="olderLoaded && olderMessages.length > 0"
                        class="intercom-older-loaded-chip"
                    >
                        Showing older messages
                    </span>
                </div>

                <div v-if="loading" class="intercom-state-box">
                    <LoaderCircle
                        :size="22"
                        class="intercom-svg-icon intercom-spin"
                    />
                    <span>Loading clinic intercom...</span>
                </div>

                <div
                    v-else-if="
                        todayMessages.length === 0 && olderMessages.length === 0
                    "
                    class="intercom-state-box intercom-state-box--empty"
                >
                    <Radio :size="28" class="intercom-empty-icon" />
                    <strong>No messages in today's shift yet</strong>
                    <p>
                        Use a 1-click preset or type a short message below to
                        alert the team.
                    </p>
                </div>

                <div v-else class="intercom-feed-list">
                    <template v-if="olderLoaded && olderMessages.length > 0">
                        <div class="intercom-date-divider">
                            <span>Earlier Shift Messages</span>
                        </div>

                        <article
                            v-for="msg in olderMessages"
                            :key="`older-${msg.id}`"
                            class="intercom-msg-card intercom-msg-card--older"
                            :class="{
                                'intercom-msg-card--targeted':
                                    isTargetedToMe(msg),
                                'intercom-msg-card--self':
                                    msg.senderId === currentUserId,
                            }"
                        >
                            <div class="intercom-msg-meta">
                                <div class="intercom-msg-sender">
                                    <strong>{{ msg.senderName }}</strong>
                                    <Tag
                                        :value="formatRoleLabel(msg.senderRole)"
                                        severity="secondary"
                                        rounded
                                        class="intercom-mini-tag"
                                    />
                                    <Tag
                                        :value="`To: ${formatRoleLabel(msg.targetRole)}`"
                                        :severity="
                                            getTargetSeverity(msg.targetRole)
                                        "
                                        rounded
                                        class="intercom-mini-tag"
                                    />
                                </div>
                                <span class="intercom-msg-time">
                                    {{ msg.dateLabel }} · {{ msg.timeLabel }}
                                </span>
                            </div>

                            <p class="intercom-msg-body">{{ msg.body }}</p>

                            <div class="intercom-msg-footer">
                                <span
                                    v-if="msg.acknowledgedAt"
                                    class="intercom-ack-chip"
                                >
                                    <CheckCheck :size="14" />
                                    {{ STAFF_ACK_LABEL }} ·
                                    {{ msg.acknowledgedByName ?? 'Staff' }}
                                </span>
                            </div>
                        </article>

                        <div class="intercom-date-divider">
                            <span>Today's Shift</span>
                        </div>
                    </template>

                    <article
                        v-for="msg in todayMessages"
                        :key="`today-${msg.id}`"
                        class="intercom-msg-card"
                        :class="{
                            'intercom-msg-card--targeted': isTargetedToMe(msg),
                            'intercom-msg-card--self':
                                msg.senderId === currentUserId,
                        }"
                    >
                        <div class="intercom-msg-meta">
                            <div class="intercom-msg-sender">
                                <strong>{{ msg.senderName }}</strong>
                                <Tag
                                    :value="formatRoleLabel(msg.senderRole)"
                                    severity="secondary"
                                    rounded
                                    class="intercom-mini-tag"
                                />
                                <Tag
                                    :value="`To: ${formatRoleLabel(msg.targetRole)}`"
                                    :severity="
                                        getTargetSeverity(msg.targetRole)
                                    "
                                    rounded
                                    class="intercom-mini-tag"
                                />
                                <span
                                    v-if="isTargetedToMe(msg)"
                                    class="intercom-ping-badge"
                                >
                                    Ping for you
                                </span>
                            </div>
                            <span class="intercom-msg-time">{{
                                msg.timeLabel
                            }}</span>
                        </div>

                        <p class="intercom-msg-body">{{ msg.body }}</p>

                        <div
                            v-if="
                                msg.acknowledgedAt || canAcknowledgeMessage(msg)
                            "
                            class="intercom-msg-footer"
                        >
                            <span
                                v-if="msg.acknowledgedAt"
                                class="intercom-ack-chip"
                            >
                                <CheckCheck :size="14" />
                                {{ STAFF_ACK_LABEL }} ·
                                {{ msg.acknowledgedByName ?? 'Staff' }}
                            </span>

                            <Button
                                v-else-if="canAcknowledgeMessage(msg)"
                                type="button"
                                :label="STAFF_ACK_LABEL"
                                severity="success"
                                outlined
                                size="small"
                                :loading="acknowledgingIds.includes(msg.id)"
                                class="intercom-card-ack-btn"
                                @click="acknowledgeMessage(msg.id)"
                            >
                                <template #icon>
                                    <CheckCheck :size="14" />
                                </template>
                            </Button>
                        </div>
                    </article>

                    <div ref="feedEndRef" />
                </div>
            </div>

            <template #footer>
                <div class="intercom-composer">
                    <div class="intercom-target-row">
                        <span class="intercom-target-label">To:</span>
                        <div
                            class="intercom-target-pills"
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
                    </div>

                    <div v-if="isDoctor" class="intercom-quick-section">
                        <div class="intercom-quick-group">
                            <span class="intercom-quick-label"
                                >Quick Pings</span
                            >
                            <div class="intercom-quick-grid">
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
                        </div>

                        <div class="intercom-quick-group">
                            <span class="intercom-quick-label"
                                >Quick Replies</span
                            >
                            <div class="intercom-quick-grid">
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
                        </div>
                    </div>

                    <div v-else class="intercom-quick-section">
                        <div class="intercom-quick-group">
                            <div class="intercom-quick-header-row">
                                <span class="intercom-quick-label"
                                    >Quick Questions</span
                                >
                                <button
                                    type="button"
                                    class="intercom-ack-quick-btn"
                                    :disabled="sending"
                                    @click="quickAcknowledge"
                                >
                                    <CheckCheck :size="14" />
                                    <span>{{ STAFF_ACK_LABEL }}</span>
                                    <span
                                        v-if="latestPendingIncoming"
                                        class="intercom-ack-pending-dot"
                                    />
                                </button>
                            </div>

                            <div class="intercom-quick-grid">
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
                                    {{ preset.label }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <form
                        class="intercom-input-row"
                        @submit.prevent="sendCustomMessage"
                    >
                        <Textarea
                            v-model="customBody"
                            rows="2"
                            auto-resize
                            maxlength="500"
                            placeholder="Type a message (Enter to send)..."
                            class="intercom-textarea"
                            @keydown="handleComposerKeydown"
                        />
                        <Button
                            type="submit"
                            severity="primary"
                            :loading="sending"
                            :disabled="!customBody.trim()"
                            aria-label="Send intercom message"
                            class="intercom-send-btn"
                        >
                            <template #icon>
                                <Send :size="18" class="intercom-svg-icon" />
                            </template>
                        </Button>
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
    gap: 0.5rem;
}

.intercom-svg-icon {
    flex-shrink: 0;
    display: block;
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

.intercom-mute-btn {
    width: 2.35rem;
    height: 2.35rem;
    padding: 0;
    flex-shrink: 0;
    border-radius: 50%;
    border: 1px solid var(--surface-border);
    background: transparent;
    color: var(--text-secondary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-mute-btn:hover {
    background: color-mix(in srgb, var(--primary-color) 10%, transparent);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 35%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.intercom-mute-btn.is-muted {
    background: color-mix(in srgb, #f59e0b 12%, transparent);
    border-color: color-mix(in srgb, #f59e0b 35%, var(--surface-border));
    color: #d97706;
}

.intercom-mute-btn.is-blocked {
    background: color-mix(in srgb, var(--primary-color) 14%, transparent);
    border-color: var(--primary-color);
    color: var(--primary-color);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--primary-color) 20%, transparent);
}

.intercom-audio-unlock-banner {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    padding: 0.5rem 0.75rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, #f59e0b 45%, var(--surface-border));
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
    color: #b45309;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-audio-unlock-banner:hover {
    background: color-mix(in srgb, #f59e0b 20%, var(--surface-card));
}

:global(.app-dark) .intercom-audio-unlock-banner {
    color: #fbbf24;
}

.intercom-trigger-btn {
    position: relative;
    height: 2.35rem;
    padding: 0 0.88rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-size: 0.84rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.48rem;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-trigger-btn:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 8%,
        var(--surface-card)
    );
}

.intercom-trigger-btn.has-unread {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--primary-color) 18%, transparent);
}

.intercom-trigger-icon {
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
    font-size: 0.7rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}

@media (max-width: 768px) {
    .intercom-trigger-btn {
        padding: 0 0.55rem;
    }

    .intercom-trigger-label {
        display: none;
    }
}

/* Corner Toast for Doctor */
.intercom-toast-card {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    cursor: pointer;
    width: 100%;
}

.intercom-toast-header {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    font-weight: 700;
    font-size: 0.86rem;
}

.intercom-toast-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.intercom-toast-detail {
    margin: 0;
    font-size: 0.85rem;
    line-height: 1.35;
}

.intercom-toast-hint {
    font-size: 0.72rem;
    opacity: 0.75;
}

/* Drawer Header */
.intercom-drawer-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
}

.intercom-drawer-title-group {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.intercom-header-icon {
    width: 2.5rem;
    height: 2.5rem;
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--primary-color) 14%,
        var(--surface-card)
    );
    color: var(--primary-color);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.intercom-drawer-title-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.intercom-drawer-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-color);
}

.intercom-drawer-subtitle {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.75rem;
    color: var(--text-secondary-color);
}

.intercom-live-dot {
    width: 0.48rem;
    height: 0.48rem;
    border-radius: 50%;
    flex-shrink: 0;
}

.intercom-live-dot.is-live {
    background: #10b981;
    box-shadow: 0 0 0 2px color-mix(in srgb, #10b981 24%, transparent);
}

.intercom-live-dot.is-sync {
    background: #f59e0b;
}

.intercom-role-tag {
    font-size: 0.68rem !important;
    padding: 0.1rem 0.48rem !important;
}

.intercom-header-actions {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.intercom-drawer-icon-btn {
    width: 2.35rem;
    height: 2.35rem;
    padding: 0;
    flex-shrink: 0;
    border-radius: 50%;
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
    background: color-mix(in srgb, var(--primary-color) 10%, transparent);
    border-color: color-mix(
        in srgb,
        var(--primary-color) 35%,
        var(--surface-border)
    );
    color: var(--primary-color);
}

.intercom-drawer-icon-btn.is-muted {
    background: color-mix(in srgb, #f59e0b 12%, transparent);
    border-color: color-mix(in srgb, #f59e0b 35%, var(--surface-border));
    color: #d97706;
}

.intercom-drawer-icon-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

/* Drawer Feed */
.intercom-drawer-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-height: 100%;
}

.intercom-feed-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding-bottom: 0.5rem;
    border-bottom: 1px solid var(--surface-border);
}

.intercom-feed-label {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.intercom-older-btn {
    width: auto !important;
    flex-shrink: 0;
    font-size: 0.76rem !important;
    padding: 0.28rem 0.65rem !important;
}

.intercom-older-loaded-chip {
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--primary-color);
}

.intercom-state-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 0.5rem;
    padding: 2.5rem 1rem;
    color: var(--text-secondary-color);
}

.intercom-state-box--empty p {
    margin: 0;
    font-size: 0.84rem;
    max-width: 19rem;
}

.intercom-empty-icon {
    color: var(--primary-color);
    opacity: 0.7;
}

.intercom-feed-list {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.intercom-date-divider {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    margin: 0.25rem 0;
    color: var(--text-secondary-color);
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.intercom-date-divider::before,
.intercom-date-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--surface-border);
}

.intercom-msg-card {
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
    padding: 0.75rem 0.85rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.intercom-msg-card--older {
    opacity: 0.86;
}

.intercom-msg-card--self {
    background: color-mix(
        in srgb,
        var(--primary-color) 6%,
        var(--surface-card)
    );
}

.intercom-msg-card--targeted {
    border-color: #f59e0b;
    background: color-mix(in srgb, #f59e0b 11%, var(--surface-card));
    box-shadow: 0 0 0 1px color-mix(in srgb, #f59e0b 35%, transparent);
}

.intercom-msg-meta {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.5rem;
}

.intercom-msg-sender {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
    font-size: 0.83rem;
    color: var(--text-color);
}

.intercom-mini-tag {
    font-size: 0.66rem !important;
    padding: 0.08rem 0.42rem !important;
}

.intercom-ping-badge {
    font-size: 0.66rem;
    font-weight: 700;
    padding: 0.1rem 0.45rem;
    border-radius: 999px;
    background: #f59e0b;
    color: #ffffff;
}

.intercom-msg-time {
    font-size: 0.72rem;
    color: var(--text-secondary-color);
    white-space: nowrap;
}

.intercom-msg-body {
    margin: 0;
    font-size: 0.9rem;
    line-height: 1.42;
    color: var(--text-color);
    white-space: pre-wrap;
    word-break: break-word;
}

.intercom-msg-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    padding-top: 0.15rem;
}

.intercom-ack-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.74rem;
    font-weight: 600;
    padding: 0.18rem 0.55rem;
    border-radius: 999px;
    background: color-mix(in srgb, #10b981 14%, var(--surface-card));
    color: #059669;
}

.intercom-card-ack-btn {
    width: auto !important;
    flex-shrink: 0;
    font-size: 0.75rem !important;
    padding: 0.25rem 0.65rem !important;
}

/* Composer Footer */
.intercom-composer {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    width: 100%;
    padding-top: 0.35rem;
}

.intercom-target-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.intercom-target-label {
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--text-secondary-color);
}

.intercom-target-pills {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.intercom-target-pill {
    padding: 0.25rem 0.68rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-secondary-color);
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-target-pill:hover {
    border-color: var(--primary-color);
    color: var(--primary-color);
}

.intercom-target-pill.is-active {
    background: var(--primary-color);
    border-color: var(--primary-color);
    color: #ffffff;
}

.intercom-quick-section {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

.intercom-quick-group {
    display: flex;
    flex-direction: column;
    gap: 0.32rem;
}

.intercom-quick-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.intercom-quick-label {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-secondary-color);
}

.intercom-quick-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.intercom-preset-btn {
    padding: 0.34rem 0.62rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground, var(--surface-card));
    color: var(--text-color);
    font-size: 0.77rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-preset-btn:hover:not(:disabled) {
    border-color: var(--primary-color);
    color: var(--primary-color);
    background: color-mix(
        in srgb,
        var(--primary-color) 9%,
        var(--surface-card)
    );
}

.intercom-preset-btn--reply:hover:not(:disabled) {
    border-color: #10b981;
    color: #059669;
    background: color-mix(in srgb, #10b981 10%, var(--surface-card));
}

.intercom-preset-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.intercom-ack-quick-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.32rem;
    padding: 0.28rem 0.65rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, #10b981 45%, var(--surface-border));
    background: color-mix(in srgb, #10b981 13%, var(--surface-card));
    color: #059669;
    font-size: 0.75rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.intercom-ack-quick-btn:hover:not(:disabled) {
    background: #10b981;
    border-color: #10b981;
    color: #ffffff;
}

.intercom-ack-pending-dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 50%;
    background: #f59e0b;
}

.intercom-input-row {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;
}

.intercom-textarea {
    flex: 1;
    width: 100%;
    font-size: 0.86rem;
}

.intercom-send-btn {
    flex-shrink: 0;
    height: 2.65rem;
    width: 2.65rem !important;
    padding: 0 !important;
}

.intercom-error-text {
    margin: 0;
    font-size: 0.76rem;
    color: #ef4444;
    font-weight: 500;
}

:global(.app-dark) .intercom-ack-chip {
    color: #34d399;
}

:global(.app-dark) .intercom-ack-quick-btn {
    color: #34d399;
}
</style>
