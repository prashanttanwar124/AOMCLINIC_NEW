<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Divider from 'primevue/divider';
import { computed, ref } from 'vue';

type DispensedMedicine = {
    id: string;
    label: string;
    name: string;
    category: string;
    size: string;
    quantity: number;
};

type Props = {
    booking: {
        id: number;
        date_label: string;
        time_label: string;
        patient_name: string;
        patient_id: number | null;
        patient_phone: string | null;
        fulfillment_label: string;
        improvement_percentage: number | null;
        status_label: string;
        chief_complaint?: string | null;
        complaints: string | null;
        medicines: DispensedMedicine[];
        days_prescription: number;
        follow_up_date: string | null;
        medication_instructions: string | null;
        amount: string;
        paid_amount?: string;
        balance_due?: string;
        payment_type: string;
        payment_status: string;
    };
    clinic: {
        clinic_name: string | null;
        doctor_name: string | null;
        doctor_qualifications: string | null;
        doctor_title: string | null;
        doctor_registration_no: string | null;
        clinic_registration_no: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        logo_url: string | null;
    };
};

const props = defineProps<Props>();

const logoLoadError = ref(false);

const resolvedLogoUrl = computed<string | null>(() => {
    const raw = props.clinic.logo_url;

    if (!raw || logoLoadError.value) {
        return null;
    }

    const storageIdx = raw.indexOf('/storage/');

    if (storageIdx !== -1) {
        return raw.slice(storageIdx);
    }

    return raw;
});

const doctorQualificationsLine = computed<string>(() =>
    [props.clinic.doctor_qualifications, props.clinic.doctor_title]
        .map((item) => item?.trim())
        .filter(Boolean)
        .join(' • '),
);

const registrationLine = computed<string>(() => {
    const parts: string[] = [];

    if (props.clinic.doctor_registration_no?.trim()) {
        const raw = props.clinic.doctor_registration_no.trim();
        parts.push(/reg/i.test(raw) ? raw : `Reg. No.: ${raw}`);
    }

    if (props.clinic.clinic_registration_no?.trim()) {
        const raw = props.clinic.clinic_registration_no.trim();
        parts.push(/reg/i.test(raw) ? raw : `Clinic Reg.: ${raw}`);
    }

    return parts.join(' • ');
});

function formatInr(value: number): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(value);
}

const formattedTotalAmount = computed(() =>
    formatInr(Number(props.booking.amount || 0)),
);

const balanceDueNumber = computed(() =>
    Math.max(0, Number(props.booking.balance_due ?? 0)),
);

const hasBalanceDue = computed(() => balanceDueNumber.value > 0);

const formattedReceivedAmount = computed(() =>
    formatInr(
        props.booking.paid_amount !== undefined
            ? Number(props.booking.paid_amount || 0)
            : Number(props.booking.amount || 0),
    ),
);

const formattedBalanceDue = computed(() => formatInr(balanceDueNumber.value));

function handlePrint(): void {
    window.print();
}

function handleClose(): void {
    window.close();
}
</script>

<template>
    <div class="receipt-print-page">
        <Head :title="`Receipt - Medicine Booking #MB-${props.booking.id}`" />

        <!-- Print control bar: exact match with Appointment Receipt -->
        <div class="print-control-bar no-print">
            <div class="print-control-bar__content">
                <span class="print-control-bar__title">
                    Medicine Receipt Preview
                </span>
                <div class="print-control-bar__actions">
                    <Button
                        label="Print Receipt"
                        icon="pi pi-print"
                        size="small"
                        class="p-button-primary"
                        @click="handlePrint"
                    />
                    <Button
                        label="Close"
                        icon="pi pi-times"
                        severity="secondary"
                        outlined
                        size="small"
                        @click="handleClose"
                    />
                </div>
            </div>
        </div>

        <!-- Receipt Container -->
        <div class="receipt-outer-container">
            <div class="receipt-card">
                <header class="receipt-header">
                    <div class="receipt-header__left">
                        <div class="clinic-brand-lockup">
                            <img
                                v-if="resolvedLogoUrl"
                                :src="resolvedLogoUrl"
                                alt="Clinic Logo"
                                class="clinic-logo-banner"
                                @error="logoLoadError = true"
                            />
                            <div v-else class="clinic-brand-row">
                                <div class="clinic-logo-placeholder">
                                    <i class="pi pi-building"></i>
                                </div>
                                <div class="clinic-brand-details">
                                    <h1 class="clinic-title">
                                        {{
                                            props.clinic.clinic_name &&
                                            props.clinic.clinic_name.length > 2
                                                ? props.clinic.clinic_name
                                                : 'AOM CLINIC'
                                        }}
                                    </h1>
                                    <span class="clinic-tagline">
                                        HEALING CONSCIOUSLY
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="doctor-details">
                            <h2 class="doctor-name">
                                {{
                                    props.clinic.doctor_name ||
                                    'Dr. Appasaheb S. Waghmare'
                                }}
                            </h2>
                            <div class="doctor-meta">
                                <span
                                    v-if="doctorQualificationsLine"
                                    class="doctor-qualifications"
                                >
                                    {{ doctorQualificationsLine }}
                                </span>
                                <span
                                    v-if="registrationLine"
                                    class="doctor-reg"
                                >
                                    {{ registrationLine }}
                                </span>
                                <span
                                    v-if="props.clinic.address"
                                    class="clinic-address"
                                >
                                    {{ props.clinic.address }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="receipt-header__right">
                        <div class="receipt-badge">MEDICINE RECEIPT</div>

                        <div class="receipt-meta-box">
                            <div class="receipt-meta-item">
                                <span class="receipt-meta-label">
                                    ORDER NO.
                                </span>
                                <span class="receipt-meta-value">
                                    #MB-{{ props.booking.id }}
                                </span>
                            </div>
                            <div class="receipt-meta-item">
                                <span class="receipt-meta-label">
                                    RECEIPT DATE
                                </span>
                                <span class="receipt-meta-value">
                                    {{ props.booking.date_label }}
                                </span>
                            </div>
                            <div
                                v-if="props.booking.time_label"
                                class="receipt-meta-item"
                            >
                                <span class="receipt-meta-label">
                                    RECEIPT TIME
                                </span>
                                <span class="receipt-meta-value">
                                    {{ props.booking.time_label }}
                                </span>
                            </div>
                        </div>
                    </div>
                </header>

                <Divider class="my-4" />

                <main class="receipt-body">
                    <div class="payment-details-layout">
                        <div class="payment-details-list">
                            <h3 class="section-title">PAYMENT DETAILS</h3>

                            <div class="details-table">
                                <div class="details-row">
                                    <span class="details-label">
                                        Received From
                                    </span>
                                    <strong class="details-value">
                                        {{ props.booking.patient_name }}
                                        <span v-if="props.booking.patient_id">
                                            (#{{ props.booking.patient_id }})
                                        </span>
                                    </strong>
                                </div>
                                <div
                                    v-if="props.booking.patient_phone"
                                    class="details-row"
                                >
                                    <span class="details-label">Phone</span>
                                    <span class="details-value">
                                        {{ props.booking.patient_phone }}
                                    </span>
                                </div>
                                <div class="details-row">
                                    <span class="details-label">
                                        Delivery Mode
                                    </span>
                                    <span class="details-value">
                                        {{ props.booking.fulfillment_label }}
                                    </span>
                                </div>
                                <div
                                    v-if="
                                        props.booking.improvement_percentage !==
                                        null
                                    "
                                    class="details-row"
                                >
                                    <span class="details-label">
                                        Reported Relief
                                    </span>
                                    <span class="details-value">
                                        {{
                                            props.booking
                                                .improvement_percentage
                                        }}% better
                                    </span>
                                </div>
                                <div
                                    v-if="props.booking.chief_complaint"
                                    class="details-row"
                                >
                                    <span class="details-label">
                                        Chief Complaint
                                    </span>
                                    <span class="details-value">
                                        {{ props.booking.chief_complaint }}
                                    </span>
                                </div>
                                <div class="details-row">
                                    <span class="details-label">Duration</span>
                                    <span class="details-value">
                                        {{
                                            props.booking.days_prescription > 0
                                                ? `${props.booking.days_prescription} Days`
                                                : '-'
                                        }}
                                    </span>
                                </div>
                                <div
                                    v-if="props.booking.follow_up_date"
                                    class="details-row"
                                >
                                    <span class="details-label">
                                        Follow-up Date
                                    </span>
                                    <span class="details-value">
                                        {{ props.booking.follow_up_date }}
                                    </span>
                                </div>
                                <div class="details-row">
                                    <span class="details-label">Payment</span>
                                    <span class="details-value">
                                        {{ props.booking.payment_type }} ({{
                                            props.booking.payment_status
                                        }})
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="amount-received-card">
                            <span class="amount-label">AMOUNT RECEIVED</span>
                            <h2 class="amount-value">
                                {{ formattedReceivedAmount }}
                            </h2>
                            <span class="amount-status-line">
                                {{ props.booking.payment_type }} ·
                                {{ props.booking.payment_status }}
                            </span>
                            <div
                                v-if="hasBalanceDue"
                                class="amount-balance-breakdown"
                            >
                                <div class="amount-balance-row">
                                    <span>Total Bill</span>
                                    <strong>{{ formattedTotalAmount }}</strong>
                                </div>
                                <div
                                    class="amount-balance-row amount-balance-row--due"
                                >
                                    <span>Balance Due</span>
                                    <strong>{{ formattedBalanceDue }}</strong>
                                </div>
                            </div>
                            <p class="amount-description">
                                {{
                                    hasBalanceDue
                                        ? 'This receipt reflects the payment collected so far. The remaining balance is due at the clinic.'
                                        : 'This receipt confirms payment collected for the medicine booking and dispensing handover.'
                                }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="props.booking.medicines.length > 0"
                        class="medicines-block"
                    >
                        <h3 class="section-title">DISPENSED MEDICINES</h3>
                        <table class="medicines-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Medicine</th>
                                    <th>Potency / Type</th>
                                    <th>Size</th>
                                    <th class="text-right">Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(med, index) in props.booking
                                        .medicines"
                                    :key="`${med.id}-${index}`"
                                >
                                    <td>{{ index + 1 }}</td>
                                    <td>
                                        <strong>
                                            {{ med.name || med.label }}
                                        </strong>
                                    </td>
                                    <td>{{ med.category || '-' }}</td>
                                    <td>{{ med.size || '-' }}</td>
                                    <td class="text-right">
                                        {{ med.quantity }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="props.booking.medication_instructions"
                        class="instructions-block"
                    >
                        <h3 class="section-title">MEDICATION INSTRUCTIONS</h3>
                        <p>{{ props.booking.medication_instructions }}</p>
                    </div>
                </main>

                <Divider class="my-5" />

                <footer class="receipt-footer">
                    <p class="footer-note">
                        This is a computer-generated receipt for clinic records.
                    </p>
                    <div
                        v-if="props.clinic.phone || props.clinic.email"
                        class="receipt-footer__contact"
                    >
                        <span v-if="props.clinic.phone">
                            {{ props.clinic.phone }}
                        </span>
                        <span
                            v-if="props.clinic.phone && props.clinic.email"
                        >
                            •
                        </span>
                        <span v-if="props.clinic.email">
                            {{ props.clinic.email }}
                        </span>
                    </div>
                </footer>
            </div>
        </div>
    </div>
</template>

<style scoped>
.receipt-print-page {
    min-height: 100vh;
    background: transparent;
    color: #11181c;
}

.print-control-bar {
    background-color: #ffffff;
    background-image: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    color: #11181c;
    border-bottom: 1px solid rgba(15, 23, 26, 0.1);
    padding: 0.75rem 1.5rem;
    position: sticky;
    top: 0;
    z-index: 100;
    box-shadow: var(--mc-glass-shadow);
}

.print-control-bar__content {
    max-width: 840px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.print-control-bar__title {
    font-weight: 700;
    font-size: 0.98rem;
    color: #11181c;
}

.print-control-bar__actions {
    display: flex;
    gap: 0.65rem;
}

.receipt-outer-container {
    background: transparent;
    padding: 1.75rem 1rem 2.75rem;
    display: flex;
    justify-content: center;
}

.receipt-card {
    background: #fff;
    color: #11181c;
    border: 1px solid rgba(15, 23, 26, 0.08);
    border-radius: 20px;
    width: 100%;
    max-width: 840px;
    padding: 2.2rem 2.5rem;
    box-shadow:
        0 2px 12px -4px rgba(15, 23, 26, 0.04),
        0 16px 40px -20px rgba(15, 23, 26, 0.12);
}

.receipt-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 2rem;
}

.receipt-header__left {
    flex: 1;
}

.clinic-brand-lockup {
    display: flex;
    align-items: center;
}

.clinic-logo-banner {
    height: 3.85rem;
    width: auto;
    max-width: 280px;
    object-fit: contain;
    object-position: left center;
    display: block;
}

.clinic-brand-row {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.clinic-logo-placeholder {
    width: 3.25rem;
    height: 3.25rem;
    background: #f0fdfa;
    color: #0b6e5c;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    font-size: 1.5rem;
    flex-shrink: 0;
}

.clinic-brand-details {
    display: flex;
    flex-direction: column;
}

.clinic-title {
    margin: 0;
    font-size: 1.45rem;
    font-weight: 800;
    color: #0b6e5c;
    letter-spacing: -0.02em;
    line-height: 1.2;
}

.clinic-tagline {
    font-size: 0.68rem;
    font-weight: 700;
    color: #0b6e5c;
    letter-spacing: 0.14em;
    margin-top: 0.12rem;
    text-transform: uppercase;
}

.doctor-details {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    margin-top: 0.75rem;
}

.doctor-name {
    margin: 0;
    font-size: 1.18rem;
    font-weight: 800;
    color: #0f172a;
}

.doctor-meta {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    font-size: 0.82rem;
    color: #475569;
}

.doctor-qualifications {
    font-weight: 700;
    color: #0b6e5c;
}

.clinic-address {
    margin-top: 0.15rem;
    font-size: 0.78rem;
    line-height: 1.4;
    color: #64748b;
}

.receipt-header__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
}

.receipt-badge {
    border: 1px solid #bfe8db;
    background: #e9f7f2;
    color: #0b6e5c;
    font-weight: 700;
    font-size: 0.74rem;
    padding: 0.35rem 0.9rem;
    border-radius: 999px;
    letter-spacing: 0.03em;
}

.receipt-meta-box {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    text-align: right;
    gap: 0.55rem;
    margin-top: 0.85rem;
}

.receipt-meta-item {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.receipt-meta-label {
    font-size: 0.65rem;
    font-weight: 700;
    color: #94a3b8;
    letter-spacing: 0.05em;
}

.receipt-meta-value {
    font-size: 1rem;
    font-weight: 700;
    color: #1e293b;
}

.payment-details-layout {
    display: grid;
    grid-template-columns: 1.3fr 1fr;
    gap: 2.5rem;
    align-items: start;
}

.section-title {
    margin: 0 0 1rem;
    font-size: 0.88rem;
    font-weight: 700;
    color: #64748b;
    letter-spacing: 0.05em;
}

.details-table {
    display: flex;
    flex-direction: column;
    border-top: 1px solid #f1f5f9;
}

.details-row {
    display: flex;
    justify-content: space-between;
    padding: 0.75rem 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.94rem;
}

.details-label {
    color: #64748b;
    width: 9rem;
    flex-shrink: 0;
}

.details-value {
    color: #1e293b;
    text-align: left;
    flex-grow: 1;
}

.amount-received-card {
    background: #e9f7f2;
    border: 1px solid #bfe8db;
    border-radius: 14px;
    padding: 1.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.amount-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: #0b6e5c;
    letter-spacing: 0.05em;
}

.amount-value {
    margin: 0;
    font-size: 2.1rem;
    font-weight: 800;
    color: #0b6e5c;
}

.amount-status-line {
    font-size: 0.8rem;
    font-weight: 700;
    color: #0b6e5c;
    text-transform: capitalize;
}

.amount-balance-breakdown {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    margin: 0.25rem 0;
    padding: 0.55rem 0.7rem;
    border-radius: 5px;
    background: #fffbeb;
    border: 1px solid #fde68a;
}

.amount-balance-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.82rem;
    color: #475569;
}

.amount-balance-row--due {
    color: #b45309;
    font-weight: 700;
}

.amount-description {
    margin: 0.2rem 0 0;
    font-size: 0.84rem;
    color: #0b6e5c;
    line-height: 1.5;
}

.medicines-block,
.instructions-block {
    margin-top: 1.75rem;
}

.medicines-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.88rem;
    border-top: 1px solid #e2e8f0;
}

.medicines-table th,
.medicines-table td {
    padding: 0.65rem 0.7rem;
    border-bottom: 1px solid #f1f5f9;
    text-align: left;
}

.medicines-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.text-right {
    text-align: right !important;
}

.instructions-block p {
    margin: 0;
    padding: 0.95rem 1.1rem;
    border-radius: 14px;
    background: #f5f7f6;
    border: 1px solid rgba(15, 23, 26, 0.08);
    font-size: 0.88rem;
    line-height: 1.55;
    color: #1e293b;
    white-space: pre-wrap;
}

.receipt-footer {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.35rem;
    text-align: center;
}

.footer-note {
    margin: 0;
    font-size: 0.8rem;
    color: #94a3b8;
}

.receipt-footer__contact {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.78rem;
    color: #64748b;
}

.print-control-bar__actions :deep(.p-button) {
    white-space: nowrap !important;
    width: auto !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}

@media print {
    .no-print {
        display: none !important;
    }

    .receipt-print-page,
.receipt-outer-container {
        background: #fff !important;
        padding: 0 !important;
        min-height: auto !important;
    }

    .receipt-card {
        background: #ffffff !important;
        background-image: none !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        border: none !important;
        padding: 0 !important;
        box-shadow: none !important;
        max-width: 100% !important;
    }
}
</style>
