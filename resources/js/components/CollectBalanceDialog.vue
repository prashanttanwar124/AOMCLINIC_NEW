<script setup lang="ts">
import {
    Banknote,
    CheckCircle2,
    Clock,
    Landmark,
    QrCode,
    Wallet,
} from '@lucide/vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { computed, ref, watch } from 'vue';
import http, { extractErrors, pushToast } from '@/lib/http';
import { settle as settleBalanceRoute } from '@/routes/admin/balances';
import { balances as patientBalancesRoute } from '@/routes/admin/patients';

export type BalanceSource =
    | 'appointment'
    | 'medicine_booking'
    | 'courier_parcel';

export type BalanceTransactionItem = {
    id: number;
    amount: number;
    paymentMethod: string;
    kind: string;
    notes: string | null;
    collectedBy: string | null;
    collectedAtLabel: string | null;
};

export type BalanceTargetItem = {
    key?: string;
    source: BalanceSource;
    sourceLabel?: string;
    recordId: number;
    title: string;
    subtitle?: string | null;
    dateLabel?: string | null;
    totalAmount: number;
    paidAmount: number;
    balanceDue: number;
    paymentStatus?: string | null;
    transactions?: BalanceTransactionItem[];
};

const SETTLEMENT_METHODS = ['Cash', 'UPI', 'Net Banking'] as const;

const props = defineProps<{
    visible: boolean;
    patientId?: number | null;
    patientName?: string | null;
    initialTarget?: BalanceTargetItem | null;
}>();

const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'settled'): void;
}>();

const toast = useToast();

const dialogVisible = computed({
    get: () => props.visible,
    set: (value: boolean) => emit('update:visible', value),
});

const loading = ref(false);
const submitting = ref(false);
const loadError = ref<string | null>(null);
const resolvedPatientName = ref<string>('');
const resolvedPatientPhone = ref<string | null>(null);
const items = ref<BalanceTargetItem[]>([]);
const selectedKey = ref<string | null>(null);

const collectAmount = ref<number | null>(null);
const paymentMethod = ref<(typeof SETTLEMENT_METHODS)[number]>('Cash');
const notes = ref('');
const errors = ref<Record<string, string>>({});

let requestToken = 0;

function itemKey(item: Pick<BalanceTargetItem, 'source' | 'recordId'>): string {
    return `${item.source}-${item.recordId}`;
}

function sourceLabel(source: BalanceSource): string {
    if (source === 'appointment') {
        return 'Appointment';
    }

    if (source === 'medicine_booking') {
        return 'Medicine Booking';
    }

    return 'Courier Parcel';
}

const activeItem = computed<BalanceTargetItem | null>(() => {
    if (selectedKey.value) {
        const found = items.value.find(
            (item) => itemKey(item) === selectedKey.value,
        );

        if (found) {
            return found;
        }
    }

    return items.value[0] ?? null;
});

const totalPendingDue = computed(() =>
    items.value.reduce((sum, item) => sum + Number(item.balanceDue || 0), 0),
);

const remainingAfterPayment = computed(() => {
    const due = activeItem.value?.balanceDue ?? 0;
    const entering = Math.max(0, Number(collectAmount.value ?? 0));

    return Math.max(0, Math.round((due - entering) * 100) / 100);
});

const willFullySettle = computed(() => {
    const entering = Number(collectAmount.value ?? 0);

    return (
        activeItem.value !== null &&
        entering > 0 &&
        remainingAfterPayment.value <= 0.001
    );
});

function formatCurrency(val: number | string | null | undefined): string {
    const num = Number(val ?? 0);

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: Number.isInteger(num) ? 0 : 2,
        maximumFractionDigits: 2,
    }).format(Number.isNaN(num) ? 0 : num);
}

function paymentIcon(method: string) {
    if (method === 'UPI') {
        return QrCode;
    }

    if (method === 'Net Banking') {
        return Landmark;
    }

    return Banknote;
}

function selectItem(item: BalanceTargetItem): void {
    selectedKey.value = itemKey(item);
    collectAmount.value = item.balanceDue;
    errors.value = {};
}

function setQuickAmount(amount: number): void {
    collectAmount.value = Math.round(Math.max(0, amount) * 100) / 100;
    delete errors.value.amount;
}

function handleAmountInput(event: {
    value: string | number | null | undefined;
}): void {
    delete errors.value.amount;

    if (event.value === null || event.value === undefined || event.value === '') {
        collectAmount.value = null;

        return;
    }

    const parsed = Number(event.value);
    collectAmount.value = Number.isNaN(parsed) ? null : parsed;
}

async function fetchPatientLedger(patientId: number): Promise<void> {
    const token = ++requestToken;
    loading.value = true;
    loadError.value = null;

    try {
        const { data } = await http.get<{
            patient?: { id: number; name: string; phone?: string | null };
            totalDue: number;
            dueCount: number;
            items: BalanceTargetItem[];
        }>(patientBalancesRoute(patientId).url);

        if (token !== requestToken) {
            return;
        }

        resolvedPatientName.value =
            data.patient?.name || props.patientName || 'Patient';
        resolvedPatientPhone.value = data.patient?.phone ?? null;

        const fetched = Array.isArray(data.items) ? data.items : [];
        items.value = fetched;

        if (
            selectedKey.value &&
            fetched.some((i) => itemKey(i) === selectedKey.value)
        ) {
            const matched = fetched.find(
                (i) => itemKey(i) === selectedKey.value,
            );

            if (matched) {
                collectAmount.value = matched.balanceDue;
            }
        } else if (fetched.length > 0) {
            selectItem(fetched[0]);
        } else {
            selectedKey.value = null;
            collectAmount.value = null;
        }
    } catch {
        if (token !== requestToken) {
            return;
        }

        loadError.value = 'Could not load patient pending balances.';
    } finally {
        if (token === requestToken) {
            loading.value = false;
        }
    }
}

watch(
    [() => props.visible, () => props.patientId, () => props.initialTarget],
    ([visible, patientId, target]) => {
        if (!visible) {
            errors.value = {};
            notes.value = '';
            loadError.value = null;

            return;
        }

        paymentMethod.value = 'Cash';
        notes.value = '';
        errors.value = {};
        resolvedPatientName.value = props.patientName || 'Patient';
        resolvedPatientPhone.value = null;

        if (target) {
            const normalized: BalanceTargetItem = {
                ...target,
                key: itemKey(target),
                sourceLabel: target.sourceLabel || sourceLabel(target.source),
            };
            items.value = [normalized];
            selectItem(normalized);
        } else {
            items.value = [];
            selectedKey.value = null;
            collectAmount.value = null;
        }

        if (patientId) {
            void fetchPatientLedger(patientId);
        }
    },
    { immediate: true },
);

async function submitSettlement(): Promise<void> {
    const target = activeItem.value;

    if (!target || submitting.value) {
        return;
    }

    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    const amountNum = Number(collectAmount.value ?? 0);

    if (!amountNum || Number.isNaN(amountNum) || amountNum <= 0) {
        errors.value = { amount: 'Please enter an amount greater than ₹0.' };

        return;
    }

    if (amountNum > target.balanceDue + 0.001) {
        errors.value = {
            amount: `Amount cannot exceed the remaining due of ${formatCurrency(target.balanceDue)}.`,
        };

        return;
    }

    submitting.value = true;
    errors.value = {};

    try {
        const { data } = await http.post<{
            settlement: {
                balanceDue: number;
                fullySettled: boolean;
            };
            toast?: {
                type: 'success' | 'info' | 'warning' | 'error';
                message: string;
            };
        }>(
            settleBalanceRoute({
                source: target.source,
                recordId: target.recordId,
            }).url,
            {
                amount: amountNum,
                payment_method: paymentMethod.value,
                notes: notes.value.trim() || null,
            },
        );

        pushToast(toast, data.toast);
        notes.value = '';
        emit('settled');

        if (props.patientId) {
            await fetchPatientLedger(props.patientId);

            if (items.value.length === 0) {
                dialogVisible.value = false;
            }
        } else {
            dialogVisible.value = false;
        }
    } catch (error) {
        errors.value = extractErrors(error);
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Dialog
        v-model:visible="dialogVisible"
        modal
        dismissable-mask
        header="Collect Pending Balance"
        class="collect-balance-dialog"
        :style="{ width: '40rem', maxWidth: '95vw' }"
    >
        <div class="cb-body">
            <!-- Patient Balance Header -->
            <div class="cb-patient-bar">
                <div class="cb-patient-bar__info">
                    <span class="cb-patient-bar__icon">
                        <Wallet :size="18" :stroke-width="1.65" />
                    </span>
                    <div>
                        <strong class="cb-patient-bar__name">
                            {{ resolvedPatientName }}
                        </strong>
                        <span
                            v-if="resolvedPatientPhone"
                            class="cb-patient-bar__phone"
                        >
                            {{ resolvedPatientPhone }}
                        </span>
                    </div>
                </div>
                <div v-if="items.length > 0" class="cb-total-badge">
                    <Clock :size="13" />
                    <span>Total Due: {{ formatCurrency(totalPendingDue) }}</span>
                </div>
            </div>

            <div v-if="loadError" class="cb-error-banner" role="alert">
                <span>{{ loadError }}</span>
                <Button
                    v-if="props.patientId"
                    type="button"
                    label="Retry"
                    size="small"
                    text
                    @click="fetchPatientLedger(props.patientId)"
                />
            </div>

            <!-- Multiple Pending Bills Selector -->
            <div v-if="items.length > 1" class="cb-bills-section">
                <span class="cb-section-label">
                    Pending Bills ({{ items.length }}) — select one to collect
                </span>
                <div class="cb-bills-list">
                    <button
                        v-for="item in items"
                        :key="itemKey(item)"
                        type="button"
                        class="cb-bill-row"
                        :class="{
                            'is-selected':
                                activeItem &&
                                itemKey(activeItem) === itemKey(item),
                        }"
                        @click="selectItem(item)"
                    >
                        <div class="cb-bill-row__left">
                            <div class="cb-bill-row__top">
                                <strong>{{ item.title }}</strong>
                                <Tag
                                    :value="
                                        item.sourceLabel ||
                                        sourceLabel(item.source)
                                    "
                                    severity="secondary"
                                    class="cb-mini-tag"
                                />
                            </div>
                            <span class="cb-bill-row__sub">
                                {{ item.dateLabel || '—' }}
                                <template v-if="item.subtitle">
                                    · {{ item.subtitle }}
                                </template>
                            </span>
                        </div>
                        <div class="cb-bill-row__right">
                            <strong>{{ formatCurrency(item.balanceDue) }}</strong>
                            <small v-if="item.paidAmount > 0">
                                Paid {{ formatCurrency(item.paidAmount) }} of
                                {{ formatCurrency(item.totalAmount) }}
                            </small>
                            <small v-else>Unpaid</small>
                        </div>
                    </button>
                </div>
            </div>

            <!-- Active Bill Collection Form -->
            <template v-if="activeItem">
                <div class="cb-summary-card">
                    <div class="cb-summary-card__head">
                        <div>
                            <span class="cb-summary-card__source">
                                {{
                                    activeItem.sourceLabel ||
                                    sourceLabel(activeItem.source)
                                }}
                                <template v-if="activeItem.dateLabel">
                                    · {{ activeItem.dateLabel }}
                                </template>
                            </span>
                            <h4>{{ activeItem.title }}</h4>
                            <p v-if="activeItem.subtitle">
                                {{ activeItem.subtitle }}
                            </p>
                        </div>
                        <Tag
                            :value="
                                activeItem.paidAmount > 0
                                    ? 'Partial Balance'
                                    : 'Balance Due'
                            "
                            severity="warn"
                            rounded
                        />
                    </div>

                    <div class="cb-kpi-strip">
                        <div class="cb-kpi">
                            <span>Total Bill</span>
                            <strong>{{
                                formatCurrency(activeItem.totalAmount)
                            }}</strong>
                        </div>
                        <div class="cb-kpi">
                            <span>Already Paid</span>
                            <strong class="cb-kpi--paid">{{
                                formatCurrency(activeItem.paidAmount)
                            }}</strong>
                        </div>
                        <div class="cb-kpi">
                            <span>Remaining Due</span>
                            <strong class="cb-kpi--due">{{
                                formatCurrency(activeItem.balanceDue)
                            }}</strong>
                        </div>
                    </div>
                </div>

                <form
                    id="collect-balance-form"
                    class="cb-form"
                    @submit.prevent="submitSettlement"
                >
                    <div class="cb-field">
                        <div class="cb-field__label-row">
                            <label for="cb-collect-amount">
                                Amount Collecting Now (₹)
                                <span class="cb-req">*</span>
                            </label>
                            <div class="cb-quick-pills">
                                <button
                                    type="button"
                                    class="cb-quick-pill"
                                    :class="{
                                        'is-active':
                                            Number(collectAmount) ===
                                            activeItem.balanceDue,
                                    }"
                                    @click="setQuickAmount(activeItem.balanceDue)"
                                >
                                    Full Due ({{
                                        formatCurrency(activeItem.balanceDue)
                                    }})
                                </button>
                                <button
                                    v-if="activeItem.balanceDue >= 2"
                                    type="button"
                                    class="cb-quick-pill"
                                    @click="
                                        setQuickAmount(
                                            Math.round(
                                                activeItem.balanceDue / 2,
                                            ),
                                        )
                                    "
                                >
                                    50%
                                </button>
                            </div>
                        </div>
                        <InputNumber
                            input-id="cb-collect-amount"
                            v-model="collectAmount"
                            mode="decimal"
                            prefix="₹ "
                            :min="0.01"
                            :max="activeItem.balanceDue"
                            :min-fraction-digits="0"
                            :max-fraction-digits="2"
                            placeholder="Enter amount to collect"
                            :invalid="Boolean(errors.amount)"
                            fluid
                            @input="handleAmountInput"
                        />
                        <small v-if="errors.amount" class="cb-field__error">
                            <i class="pi pi-exclamation-circle"></i>
                            {{ errors.amount }}
                        </small>
                    </div>

                    <div class="cb-field">
                        <span class="cb-field__label">
                            Collected Via <span class="cb-req">*</span>
                        </span>
                        <div
                            class="cb-methods"
                            role="radiogroup"
                            aria-label="Settlement payment method"
                        >
                            <button
                                v-for="method in SETTLEMENT_METHODS"
                                :key="method"
                                type="button"
                                role="radio"
                                :aria-checked="paymentMethod === method"
                                class="cb-method-pill"
                                :class="{ 'is-active': paymentMethod === method }"
                                @click="paymentMethod = method"
                            >
                                <component
                                    :is="paymentIcon(method)"
                                    :size="15"
                                    :stroke-width="1.65"
                                />
                                <span>{{ method }}</span>
                            </button>
                        </div>
                        <small
                            v-if="errors.payment_method"
                            class="cb-field__error"
                        >
                            <i class="pi pi-exclamation-circle"></i>
                            {{ errors.payment_method }}
                        </small>
                    </div>

                    <div class="cb-field">
                        <label for="cb-collect-notes">
                            Collection Note (optional)
                        </label>
                        <InputText
                            id="cb-collect-notes"
                            v-model="notes"
                            placeholder="e.g. Paid at counter during follow-up visit..."
                            fluid
                        />
                    </div>

                    <div
                        class="cb-outcome-preview"
                        :class="willFullySettle ? 'is-paid' : 'is-partial'"
                    >
                        <CheckCircle2 v-if="willFullySettle" :size="16" />
                        <Clock v-else :size="16" />
                        <span v-if="willFullySettle">
                            This payment settles the bill in full and marks it
                            <strong>Paid ({{ paymentMethod }})</strong>.
                        </span>
                        <span v-else>
                            Partial payment:
                            <strong>
                                {{ formatCurrency(remainingAfterPayment) }}
                            </strong>
                            will remain as pending balance.
                        </span>
                    </div>
                </form>

                <!-- Previous Payment History for This Bill -->
                <div
                    v-if="
                        activeItem.transactions &&
                        activeItem.transactions.length > 0
                    "
                    class="cb-tx-history"
                >
                    <span class="cb-section-label">
                        Payment History on This Bill
                    </span>
                    <div class="cb-tx-list">
                        <div
                            v-for="tx in activeItem.transactions"
                            :key="tx.id"
                            class="cb-tx-row"
                        >
                            <div class="cb-tx-row__left">
                                <strong>
                                    {{ formatCurrency(tx.amount) }} ·
                                    {{ tx.paymentMethod }}
                                </strong>
                                <span>
                                    {{ tx.collectedAtLabel || '—' }}
                                    <template v-if="tx.collectedBy">
                                        · By {{ tx.collectedBy }}
                                    </template>
                                </span>
                                <small v-if="tx.notes">{{ tx.notes }}</small>
                            </div>
                            <Tag
                                :value="
                                    tx.kind === 'initial'
                                        ? 'Initial'
                                        : 'Settlement'
                                "
                                severity="success"
                                class="cb-mini-tag"
                            />
                        </div>
                    </div>
                </div>
            </template>

            <div v-else-if="loading" class="cb-empty-state">
                <i class="pi pi-spin pi-spinner"></i>
                <p>Loading pending balances...</p>
            </div>

            <div v-else class="cb-empty-state cb-empty-state--clear">
                <CheckCircle2 :size="28" />
                <h4>No Pending Balance</h4>
                <p>All bills for {{ resolvedPatientName }} are fully settled.</p>
            </div>
        </div>

        <template #footer>
            <div class="cb-footer">
                <Button
                    type="button"
                    label="Close"
                    severity="secondary"
                    outlined
                    :disabled="submitting"
                    @click="dialogVisible = false"
                />
                <Button
                    v-if="activeItem"
                    type="submit"
                    form="collect-balance-form"
                    icon="pi pi-check-circle"
                    :label="
                        willFullySettle
                            ? `Collect ${formatCurrency(collectAmount)} & Mark Paid`
                            : `Collect ${formatCurrency(collectAmount)}`
                    "
                    severity="success"
                    :loading="submitting"
                />
            </div>
        </template>
    </Dialog>
</template>

<style>
.collect-balance-dialog .p-dialog-footer {
    border-top: 1px solid var(--surface-border);
    padding: 0.9rem 1.25rem 1rem;
}
</style>

<style scoped>
.cb-body {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.cb-patient-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding: 0.75rem 0.95rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-50);
}

.cb-patient-bar__info {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.cb-patient-bar__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.15rem;
    height: 2.15rem;
    border-radius: 8px;
    background: color-mix(in srgb, #f59e0b 14%, var(--surface-card));
    color: #d97706;
    flex-shrink: 0;
}

.cb-patient-bar__name {
    display: block;
    font-size: 0.96rem;
    font-weight: 700;
    color: var(--text-color);
    text-transform: capitalize;
}

.cb-patient-bar__phone {
    display: block;
    font-size: 0.78rem;
    color: var(--text-color-secondary);
}

.cb-total-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.28rem 0.7rem;
    border-radius: 999px;
    background: color-mix(in srgb, #f59e0b 15%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #f59e0b 38%, transparent);
    color: #b45309;
    font-size: 0.78rem;
    font-weight: 700;
    white-space: nowrap;
}

.cb-error-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.6rem 0.85rem;
    border-radius: 8px;
    border: 1px solid var(--p-red-300);
    background: var(--p-red-50);
    color: var(--p-red-700);
    font-size: 0.83rem;
}

.cb-section-label {
    display: block;
    font-size: 0.73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-color-secondary);
    margin-bottom: 0.45rem;
}

.cb-bills-list {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    max-height: 11rem;
    overflow-y: auto;
}

.cb-bill-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    width: 100%;
    padding: 0.65rem 0.85rem;
    border-radius: 9px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    text-align: left;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
}

.cb-bill-row:hover {
    border-color: var(--p-primary-400);
}

.cb-bill-row.is-selected {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 8%,
        var(--surface-card)
    );
}

.cb-bill-row__top {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}

.cb-bill-row__top strong {
    font-size: 0.86rem;
}

.cb-bill-row__sub {
    display: block;
    margin-top: 0.18rem;
    font-size: 0.75rem;
    color: var(--text-color-secondary);
}

.cb-bill-row__right {
    text-align: right;
    flex-shrink: 0;
}

.cb-bill-row__right strong {
    display: block;
    font-size: 0.9rem;
    color: #b45309;
}

.cb-bill-row__right small {
    font-size: 0.72rem;
    color: var(--text-color-secondary);
}

.cb-summary-card {
    padding: 0.9rem 1rem;
    border-radius: 10px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
}

.cb-summary-card__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 0.75rem;
}

.cb-summary-card__source {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-color-secondary);
}

.cb-summary-card__head h4 {
    margin: 0.12rem 0 0;
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-color);
}

.cb-summary-card__head p {
    margin: 0.12rem 0 0;
    font-size: 0.8rem;
    color: var(--text-color-secondary);
}

.cb-kpi-strip {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.65rem;
    padding-top: 0.7rem;
    border-top: 1px solid var(--surface-border);
}

.cb-kpi span {
    display: block;
    font-size: 0.71rem;
    font-weight: 600;
    color: var(--text-color-secondary);
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.cb-kpi strong {
    display: block;
    margin-top: 0.15rem;
    font-size: 1rem;
    font-weight: 800;
    color: var(--text-color);
}

.cb-kpi--paid {
    color: #059669 !important;
}

.cb-kpi--due {
    color: #d97706 !important;
}

.cb-form {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.cb-field {
    display: flex;
    flex-direction: column;
    gap: 0.38rem;
}

.cb-field__label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.cb-field label,
.cb-field__label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-color);
}

.cb-req {
    color: var(--p-red-500);
    font-weight: 700;
}

.cb-quick-pills {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.cb-quick-pill {
    padding: 0.16rem 0.55rem;
    border-radius: 999px;
    border: 1px solid var(--surface-border);
    background: var(--surface-50);
    color: var(--text-color-secondary);
    font-family: inherit;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}

.cb-quick-pill:hover,
.cb-quick-pill.is-active {
    border-color: var(--p-primary-500);
    background: var(--p-primary-500);
    color: #ffffff;
}

.cb-methods {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
}

.cb-method-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 0.58rem 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-card);
    color: var(--text-color);
    font-family: inherit;
    font-size: 0.83rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
}

.cb-method-pill:hover {
    border-color: var(--p-primary-400);
}

.cb-method-pill.is-active {
    border-color: var(--p-primary-500);
    background: color-mix(
        in srgb,
        var(--p-primary-500) 12%,
        var(--surface-card)
    );
    color: var(--p-primary-700);
}

.cb-field__error {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.76rem;
    font-weight: 600;
    color: var(--p-red-500);
}

.cb-outcome-preview {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.62rem 0.85rem;
    border-radius: 8px;
    font-size: 0.81rem;
    line-height: 1.4;
}

.cb-outcome-preview.is-paid {
    background: color-mix(in srgb, #10b981 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #10b981 30%, transparent);
    color: #047857;
}

.cb-outcome-preview.is-partial {
    background: color-mix(in srgb, #f59e0b 12%, var(--surface-card));
    border: 1px solid color-mix(in srgb, #f59e0b 32%, transparent);
    color: #b45309;
}

.cb-tx-history {
    padding-top: 0.25rem;
}

.cb-tx-list {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.cb-tx-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    padding: 0.5rem 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--surface-border);
    background: var(--surface-50);
}

.cb-tx-row__left strong {
    display: block;
    font-size: 0.81rem;
    color: var(--text-color);
}

.cb-tx-row__left span {
    display: block;
    font-size: 0.73rem;
    color: var(--text-color-secondary);
}

.cb-tx-row__left small {
    display: block;
    margin-top: 0.1rem;
    font-size: 0.73rem;
    color: var(--text-color-secondary);
    font-style: italic;
}

.cb-mini-tag {
    font-size: 0.68rem !important;
    padding: 0.12rem 0.45rem !important;
}

.cb-empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 2rem 1rem;
    text-align: center;
    color: var(--text-color-secondary);
}

.cb-empty-state--clear {
    color: #059669;
}

.cb-empty-state h4 {
    margin: 0.2rem 0 0;
    color: var(--text-color);
}

.cb-empty-state p {
    margin: 0;
    font-size: 0.84rem;
    color: var(--text-color-secondary);
}

.cb-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.65rem;
    width: 100%;
    flex-wrap: wrap;
}

@media (max-width: 640px) {
    .cb-methods {
        grid-template-columns: 1fr;
    }

    .cb-kpi-strip {
        grid-template-columns: 1fr;
    }

    .cb-footer :deep(.p-button) {
        width: 100% !important;
    }
}
</style>
