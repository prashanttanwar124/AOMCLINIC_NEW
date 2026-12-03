import { usePage } from '@inertiajs/vue3';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useIntercomSound } from '@/composables/useIntercomSound';
import http, { extractErrors } from '@/lib/http';
import { acknowledge, index, store } from '@/routes/admin/intercom';
import type {
    IntercomBroadcastPayload,
    IntercomIndexResponse,
    IntercomKind,
    IntercomMessagePayload,
    IntercomTarget,
} from '@/types/intercom';
import { formatRoleLabel, STAFF_ACK_LABEL } from '@/types/intercom';

export function useClinicIntercom() {
    const page = usePage();
    const toast = useToast();

    const staff = computed(() => page.props.auth.staff ?? null);
    const currentUserId = computed(() => staff.value?.id ?? null);
    const normalizedRoles = computed<string[]>(() =>
        ((page.props.auth.roles as string[]) ?? []).map((role) =>
            role.trim().toLowerCase(),
        ),
    );
    const isDoctor = computed(() => normalizedRoles.value.includes('doctor'));
    const {
        isMuted,
        audioBlocked,
        toggleMute,
        playChimeIfAllowed,
        testChime,
        unlockAudioContext,
    } = useIntercomSound(isDoctor);
    const primaryRoleLabel = computed(() => {
        const priority = ['doctor', 'reception', 'pharmacy', 'staff', 'admin'];

        for (const role of priority) {
            if (normalizedRoles.value.includes(role)) {
                return formatRoleLabel(role);
            }
        }

        return formatRoleLabel(normalizedRoles.value[0] ?? 'staff');
    });

    const drawerOpen = ref(false);
    const todayMessages = ref<IntercomMessagePayload[]>([]);
    const olderMessages = ref<IntercomMessagePayload[]>([]);
    const hasOlder = ref(false);
    const olderLoaded = ref(false);
    const todayDate = ref('');
    const loading = ref(false);
    const loadingOlder = ref(false);
    const sending = ref(false);
    const acknowledgingIds = ref<number[]>([]);
    const unreadCount = ref(0);
    const selectedTarget = ref<IntercomTarget>('all');
    const customBody = ref('');
    const errorMessage = ref<string | null>(null);
    const realtimeConnected = ref(false);

    const knownMessageIds = new Set<number>();
    const knownAcknowledgedIds = new Set<number>();
    let hasInitialLoad = false;
    let pollInFlight = false;
    let fallbackPollTimer: ReturnType<typeof setInterval> | null = null;

    function recordKnownMessage(msg: IntercomMessagePayload): void {
        knownMessageIds.add(msg.id);

        if (msg.acknowledgedAt !== null) {
            knownAcknowledgedIds.add(msg.id);
        }
    }

    const isTargetedToMe = (msg: IntercomMessagePayload): boolean => {
        return (
            msg.targetRole !== 'all' &&
            normalizedRoles.value.includes(msg.targetRole.toLowerCase())
        );
    };

    const isAlertForMe = (msg: IntercomMessagePayload): boolean => {
        return msg.targetRole === 'all' || isTargetedToMe(msg);
    };

    const canAcknowledgeMessage = (msg: IntercomMessagePayload): boolean => {
        return (
            !isDoctor.value &&
            msg.acknowledgedAt === null &&
            msg.senderId !== currentUserId.value
        );
    };

    const latestPendingIncoming = computed<IntercomMessagePayload | null>(
        () => {
            for (let i = todayMessages.value.length - 1; i >= 0; i -= 1) {
                const candidate = todayMessages.value[i];

                if (
                    candidate.senderId !== currentUserId.value &&
                    candidate.acknowledgedAt === null &&
                    isAlertForMe(candidate)
                ) {
                    return candidate;
                }
            }

            return null;
        },
    );

    const activeFetchTouchedIds = new Set<Set<number>>();

    function recordTouchedId(id: number): void {
        for (const touchedSet of activeFetchTouchedIds) {
            touchedSet.add(id);
        }
    }

    function pickFresherMessage(
        incoming: IntercomMessagePayload,
        existing: IntercomMessagePayload,
    ): IntercomMessagePayload {
        if (
            existing.acknowledgedAt !== null &&
            incoming.acknowledgedAt === null
        ) {
            return existing;
        }

        return incoming;
    }

    function compareMessagesChronologically(
        a: IntercomMessagePayload,
        b: IntercomMessagePayload,
    ): number {
        const timeA = a.createdAt ? Date.parse(a.createdAt) : Number.NaN;
        const timeB = b.createdAt ? Date.parse(b.createdAt) : Number.NaN;

        if (!Number.isNaN(timeA) && !Number.isNaN(timeB) && timeA !== timeB) {
            return timeA - timeB;
        }

        return a.id - b.id;
    }

    function mergeMessages(
        serverMessages: IntercomMessagePayload[],
        existingMessages: IntercomMessagePayload[],
    ): IntercomMessagePayload[] {
        const mergedById = new Map<number, IntercomMessagePayload>();

        for (const msg of serverMessages) {
            mergedById.set(msg.id, msg);
        }

        for (const localMsg of existingMessages) {
            const serverMsg = mergedById.get(localMsg.id);

            if (serverMsg) {
                mergedById.set(
                    localMsg.id,
                    pickFresherMessage(serverMsg, localMsg),
                );
            } else {
                mergedById.set(localMsg.id, localMsg);
            }
        }

        return Array.from(mergedById.values()).sort(
            compareMessagesChronologically,
        );
    }

    function replaceOrAppend(
        list: IntercomMessagePayload[],
        incoming: IntercomMessagePayload,
    ): IntercomMessagePayload[] {
        const existingIndex = list.findIndex((item) => item.id === incoming.id);

        if (existingIndex !== -1) {
            const copy = [...list];
            copy[existingIndex] = pickFresherMessage(
                incoming,
                copy[existingIndex],
            );

            return copy;
        }

        return [...list, incoming];
    }

    function upsertMessage(incoming: IntercomMessagePayload): void {
        recordTouchedId(incoming.id);

        if (incoming.isToday) {
            todayMessages.value = replaceOrAppend(
                todayMessages.value,
                incoming,
            );

            return;
        }

        if (olderLoaded.value) {
            olderMessages.value = replaceOrAppend(
                olderMessages.value,
                incoming,
            );
        } else {
            hasOlder.value = true;
        }
    }

    function updateExistingMessage(updated: IntercomMessagePayload): void {
        recordTouchedId(updated.id);

        if (todayMessages.value.some((item) => item.id === updated.id)) {
            todayMessages.value = replaceOrAppend(todayMessages.value, updated);
        } else if (updated.isToday && activeFetchTouchedIds.size > 0) {
            todayMessages.value = replaceOrAppend(todayMessages.value, updated);
        }

        if (olderMessages.value.some((item) => item.id === updated.id)) {
            olderMessages.value = replaceOrAppend(olderMessages.value, updated);
        } else if (
            !updated.isToday &&
            olderLoaded.value &&
            activeFetchTouchedIds.size > 0
        ) {
            olderMessages.value = replaceOrAppend(olderMessages.value, updated);
        }
    }

    async function fetchMessages(includeOlder = false): Promise<void> {
        if (!staff.value) {
            return;
        }

        if (includeOlder) {
            loadingOlder.value = true;
        } else {
            loading.value = true;
        }

        errorMessage.value = null;

        const touchedDuringRequest = new Set<number>();
        activeFetchTouchedIds.add(touchedDuringRequest);

        try {
            const { data } = await http.get<IntercomIndexResponse>(
                index.url(
                    includeOlder ? { query: { include_older: 1 } } : undefined,
                ),
            );

            const previousTodayDate = todayDate.value;
            const nextTodayDate = data.todayDate ?? '';
            const shiftRolledOver =
                previousTodayDate !== '' &&
                nextTodayDate !== '' &&
                previousTodayDate !== nextTodayDate;

            const existingTodayToMerge = shiftRolledOver
                ? todayMessages.value.filter((msg) =>
                      touchedDuringRequest.has(msg.id),
                  )
                : todayMessages.value;

            todayMessages.value = mergeMessages(
                data.messages ?? [],
                existingTodayToMerge,
            );
            hasOlder.value =
                Boolean(data.hasOlder) || olderMessages.value.length > 0;
            todayDate.value = nextTodayDate;

            for (const msg of todayMessages.value) {
                recordKnownMessage(msg);
            }

            if (includeOlder) {
                olderMessages.value = mergeMessages(
                    data.olderMessages ?? [],
                    olderMessages.value,
                );
                olderLoaded.value = true;

                for (const msg of olderMessages.value) {
                    recordKnownMessage(msg);
                }
            }

            hasInitialLoad = true;
        } catch {
            errorMessage.value = 'Unable to load intercom messages right now.';
        } finally {
            activeFetchTouchedIds.delete(touchedDuringRequest);

            if (includeOlder) {
                loadingOlder.value = false;
            } else {
                loading.value = false;
            }
        }
    }

    async function loadOlderMessages(): Promise<void> {
        if (loadingOlder.value) {
            return;
        }

        await fetchMessages(true);
    }

    async function sendMessage(
        bodyText: string,
        target?: IntercomTarget,
        kind: IntercomKind = 'custom',
    ): Promise<boolean> {
        const trimmed = bodyText.trim();

        if (!trimmed || sending.value) {
            return false;
        }

        sending.value = true;
        errorMessage.value = null;

        try {
            const { data } = await http.post<{
                message: IntercomMessagePayload;
            }>(store.url(), {
                body: trimmed,
                target_role: target ?? selectedTarget.value,
                kind,
            });

            if (data?.message) {
                recordKnownMessage(data.message);
                upsertMessage(data.message);
            }

            selectedTarget.value = 'all';

            return true;
        } catch (error) {
            const errors = extractErrors(error);
            errorMessage.value =
                errors.body ??
                errors.target_role ??
                'Could not send message. Please try again.';

            return false;
        } finally {
            sending.value = false;
        }
    }

    async function sendCustomMessage(): Promise<void> {
        const sent = await sendMessage(
            customBody.value,
            selectedTarget.value,
            'custom',
        );

        if (sent) {
            customBody.value = '';
        }
    }

    async function acknowledgeMessage(messageId: number): Promise<void> {
        if (acknowledgingIds.value.includes(messageId)) {
            return;
        }

        acknowledgingIds.value = [...acknowledgingIds.value, messageId];
        errorMessage.value = null;

        try {
            const { data } = await http.patch<{
                message: IntercomMessagePayload;
            }>(acknowledge.url(messageId));

            if (data?.message) {
                recordKnownMessage(data.message);
                updateExistingMessage(data.message);
            }
        } catch {
            errorMessage.value = 'Could not acknowledge message.';
        } finally {
            acknowledgingIds.value = acknowledgingIds.value.filter(
                (id) => id !== messageId,
            );
        }
    }

    async function quickAcknowledge(): Promise<void> {
        const pending = latestPendingIncoming.value;

        if (pending) {
            await acknowledgeMessage(pending.id);

            return;
        }

        await sendMessage(STAFF_ACK_LABEL, 'doctor', 'acknowledgement');
    }

    function pushIntercomToast(
        severity: 'info' | 'warn' | 'success',
        summary: string,
        detail: string,
    ): void {
        toast.add({
            group: 'intercom',
            severity,
            summary,
            detail,
            life: 6000,
            closable: true,
        });
    }

    function handleIncomingSent(incoming: IntercomMessagePayload): void {
        const alreadyKnown = knownMessageIds.has(incoming.id);
        recordKnownMessage(incoming);
        upsertMessage(incoming);

        if (alreadyKnown) {
            return;
        }

        if (incoming.senderId === currentUserId.value) {
            return;
        }

        if (!isAlertForMe(incoming)) {
            return;
        }

        if (!drawerOpen.value) {
            unreadCount.value += 1;
        }

        playChimeIfAllowed();

        const targeted = isTargetedToMe(incoming);
        const senderRoleText = formatRoleLabel(incoming.senderRole);
        const summary = targeted
            ? `${incoming.senderName} (${senderRoleText}) → ${formatRoleLabel(incoming.targetRole)}`
            : `${incoming.senderName} (${senderRoleText})`;

        if (isDoctor.value || !drawerOpen.value) {
            pushIntercomToast(
                targeted ? 'warn' : 'info',
                summary,
                incoming.body,
            );
        }
    }

    function handleIncomingAcknowledged(updated: IntercomMessagePayload): void {
        const alreadyKnownAck = knownAcknowledgedIds.has(updated.id);
        recordKnownMessage(updated);
        updateExistingMessage(updated);

        if (alreadyKnownAck) {
            return;
        }

        if (updated.acknowledgedById === currentUserId.value) {
            return;
        }

        if (!isDoctor.value) {
            return;
        }

        const relevantToDoctor =
            updated.senderId === currentUserId.value || isAlertForMe(updated);

        if (!relevantToDoctor) {
            return;
        }

        if (!drawerOpen.value) {
            unreadCount.value += 1;
        }

        playChimeIfAllowed();

        const ackName = updated.acknowledgedByName ?? 'Staff';

        pushIntercomToast(
            'success',
            `${STAFF_ACK_LABEL} · ${ackName}`,
            updated.body,
        );
    }

    async function pollForUpdates(): Promise<void> {
        if (
            realtimeConnected.value ||
            !hasInitialLoad ||
            loading.value ||
            pollInFlight ||
            !staff.value
        ) {
            return;
        }

        pollInFlight = true;

        try {
            const { data } = await http.get<IntercomIndexResponse>(index.url());
            const serverMessages = data.messages ?? [];

            for (const msg of serverMessages) {
                if (!knownMessageIds.has(msg.id)) {
                    handleIncomingSent(msg);
                } else if (
                    msg.acknowledgedAt !== null &&
                    !knownAcknowledgedIds.has(msg.id)
                ) {
                    handleIncomingAcknowledged(msg);
                }
            }

            hasOlder.value =
                Boolean(data.hasOlder) || olderMessages.value.length > 0;
            todayDate.value = data.todayDate ?? todayDate.value;
        } catch {
            // Silent retry on next interval
        } finally {
            pollInFlight = false;
        }
    }

    const sentEcho = useEcho<IntercomBroadcastPayload>(
        'clinic-intercom',
        'IntercomMessageSent',
        (payload) => {
            if (payload?.message) {
                handleIncomingSent(payload.message);
            }
        },
    );

    useEcho<IntercomBroadcastPayload>(
        'clinic-intercom',
        'IntercomMessageAcknowledged',
        (payload) => {
            if (payload?.message) {
                handleIncomingAcknowledged(payload.message);
            }
        },
    );

    const connectionStatus = useConnectionStatus();

    watch(connectionStatus, (status) => {
        if (status !== 'connected') {
            realtimeConnected.value = false;
        }
    });

    watch(drawerOpen, (open) => {
        if (open) {
            unreadCount.value = 0;
        }
    });

    onMounted(() => {
        const channel = sentEcho.channel();
        channel.subscribed(() => {
            realtimeConnected.value = true;
        });
        channel.error(() => {
            realtimeConnected.value = false;
        });

        void fetchMessages(false);

        fallbackPollTimer = setInterval(() => {
            void pollForUpdates();
        }, 4000);
    });

    onUnmounted(() => {
        if (fallbackPollTimer) {
            clearInterval(fallbackPollTimer);
            fallbackPollTimer = null;
        }
    });

    function openDrawer(): void {
        drawerOpen.value = true;
        unreadCount.value = 0;
        void unlockAudioContext();
    }

    function openFromToast(): void {
        openDrawer();
        toast.removeGroup('intercom');
    }

    return {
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
    };
}
