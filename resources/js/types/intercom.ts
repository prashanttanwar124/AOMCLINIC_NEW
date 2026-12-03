export type IntercomTarget = 'all' | 'doctor' | 'reception' | 'pharmacy';

export type IntercomKind =
    | 'ping'
    | 'reply'
    | 'question'
    | 'acknowledgement'
    | 'custom';

export type IntercomMessagePayload = {
    id: number;
    senderId: number;
    senderName: string;
    senderRole: string;
    targetRole: IntercomTarget;
    kind: IntercomKind;
    body: string;
    acknowledgedAt: string | null;
    acknowledgedById: number | null;
    acknowledgedByName: string | null;
    acknowledgedByRole: string | null;
    createdAt: string | null;
    timeLabel: string | null;
    dateLabel: string | null;
    isToday: boolean;
};

export type IntercomIndexResponse = {
    messages: IntercomMessagePayload[];
    olderMessages: IntercomMessagePayload[];
    hasOlder: boolean;
    todayDate: string;
};

export type IntercomBroadcastPayload = {
    message: IntercomMessagePayload;
};

export type IntercomTargetOption = {
    value: IntercomTarget;
    label: string;
};

export type IntercomPresetOption = {
    label: string;
    kind: IntercomKind;
};

export const TARGET_OPTIONS: IntercomTargetOption[] = [
    { value: 'all', label: 'All' },
    { value: 'doctor', label: 'Doctor' },
    { value: 'reception', label: 'Reception' },
    { value: 'pharmacy', label: 'Pharmacy' },
];

export const DOCTOR_QUICK_PINGS: IntercomPresetOption[] = [
    { label: 'Call Staff Inside', kind: 'ping' },
    { label: 'Send Next Patient', kind: 'ping' },
    { label: 'Hold 5 mins', kind: 'ping' },
    { label: 'Bring File/Medicine', kind: 'ping' },
];

export const DOCTOR_QUICK_REPLIES: IntercomPresetOption[] = [
    { label: 'Yes', kind: 'reply' },
    { label: 'Wait 5 mins', kind: 'reply' },
    { label: 'Send In', kind: 'reply' },
    { label: 'No', kind: 'reply' },
];

export const STAFF_QUICK_QUESTIONS: IntercomPresetOption[] = [
    { label: 'Priority Patient?', kind: 'question' },
    { label: 'Phone Call', kind: 'question' },
    { label: 'Medicine Out of Stock', kind: 'question' },
    { label: 'Signature Needed', kind: 'question' },
];

export const STAFF_ACK_LABEL = 'Coming / Done';

export function formatRoleLabel(role: string): string {
    const normalized = role.trim().toLowerCase();

    switch (normalized) {
        case 'all':
            return 'All';
        case 'doctor':
            return 'Doctor';
        case 'reception':
            return 'Reception';
        case 'pharmacy':
            return 'Pharmacy';
        case 'admin':
            return 'Admin';
        case 'staff':
            return 'Staff';
        default:
            return role
                ? role.charAt(0).toUpperCase() + role.slice(1)
                : 'Staff';
    }
}
