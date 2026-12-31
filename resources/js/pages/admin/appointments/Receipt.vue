<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Divider from 'primevue/divider';
import { computed, ref } from 'vue';

type Props = {
    appointment: {
        id: number;
        appointment_date_label: string;
        appointment_time_label: string;
        patient_name: string;
        diagnosis: string;
        days_prescription: number;
        amount: string;
        paid_amount?: string;
        balance_due?: string;
        payment_type?: string;
        payment_status?: string;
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

const doctorQualificationsLine = computed<string>(() => {
    return [props.clinic.doctor_qualifications, props.clinic.doctor_title]
        .map((item) => item?.trim())
        .filter(Boolean)
        .join(' • ');
});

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

const balanceDueNumber = computed<number>(() =>
    Math.max(0, Number(props.appointment.balance_due ?? 0)),
);

const hasBalanceDue = computed<boolean>(() => balanceDueNumber.value > 0);

const displayReceivedAmount = computed<string>(() =>
    props.appointment.paid_amount !== undefined
        ? props.appointment.paid_amount
        : props.appointment.amount,
);

function handlePrint(): void {
    window.print();
}

function handleClose(): void {
    window.close();
}
</script>

<template>
    <div class="receipt-print-page">
        <Head :title="`Receipt - Appointment #${props.appointment.id}`" />

        <!-- Print control bar: visible on screen only, hidden during printing -->
        <div class="print-control-bar no-print">
            <div class="print-control-bar__content">
                <span class="print-control-bar__title">Receipt Preview</span>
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
                <!-- Header section -->
                <header class="receipt-header">
                    <div class="receipt-header__left">
                        <div class="clinic-brand-lockup">
                            <img
                                v-if="resolvedLogoUrl"
                                :src="resolvedLogoUrl"
                                alt="AOM Clinic Logo"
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
                                    <span class="clinic-tagline"
                                        >HEALING CONSCIOUSLY</span
                                    >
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
                        <div class="receipt-badge">APPOINTMENT RECEIPT</div>

                        <div class="receipt-meta-box">
                            <div class="receipt-meta-item">
                                <span class="receipt-meta-label"
                                    >RECEIPT DATE</span
                                >
                                <span class="receipt-meta-value">{{
                                    props.appointment.appointment_date_label
                                }}</span>
                            </div>
                            <div class="receipt-meta-item">
                                <span class="receipt-meta-label"
                                    >RECEIPT TIME</span
                                >
                                <span class="receipt-meta-value">{{
                                    props.appointment.appointment_time_label
                                }}</span>
                            </div>
                        </div>
                    </div>
                </header>

                <Divider class="my-4" />

                <!-- Payment details section -->
                <main class="receipt-body">
                    <div class="payment-details-layout">
                        <!-- Left side: details list -->
                        <div class="payment-details-list">
                            <h3 class="section-title">PAYMENT DETAILS</h3>

                            <div class="details-table">
                                <div class="details-row">
                                    <span class="details-label"
                                        >Received From</span
                                    >
                                    <strong class="details-value">{{
                                        props.appointment.patient_name
                                    }}</strong>
                                </div>
                                <div class="details-row">
                                    <span class="details-label"
                                        >Patient Name</span
                                    >
                                    <strong class="details-value">{{
                                        props.appointment.patient_name
                                    }}</strong>
                                </div>
                                <div class="details-row">
                                    <span class="details-label">Diagnosis</span>
                                    <span class="details-value">{{
                                        props.appointment.diagnosis
                                    }}</span>
                                </div>
                                <div class="details-row">
                                    <span class="details-label">Duration</span>
                                    <span class="details-value">
                                        {{
                                            props.appointment
                                                .days_prescription > 0
                                                ? `${props.appointment.days_prescription} Days`
                                                : '-'
                                        }}
                                    </span>
                                </div>
                                <div
                                    v-if="props.appointment.payment_type"
                                    class="details-row"
                                >
                                    <span class="details-label">Payment</span>
                                    <span class="details-value">
                                        {{ props.appointment.payment_type }}
                                        <template
                                            v-if="
                                                props.appointment.payment_status
                                            "
                                        >
                                            ({{
                                                props.appointment.payment_status
                                            }})
                                        </template>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Right side: amount received box -->
                        <div class="amount-received-card">
                            <span class="amount-label">AMOUNT RECEIVED</span>
                            <h2 class="amount-value">
                                ₹{{ displayReceivedAmount }}
                            </h2>
                            <div
                                v-if="hasBalanceDue"
                                class="amount-balance-breakdown"
                            >
                                <div class="amount-balance-row">
                                    <span>Total Bill</span>
                                    <strong>
                                        ₹{{ props.appointment.amount }}
                                    </strong>
                                </div>
                                <div
                                    class="amount-balance-row amount-balance-row--due"
                                >
                                    <span>Balance Due</span>
                                    <strong>
                                        ₹{{ props.appointment.balance_due }}
                                    </strong>
                                </div>
                            </div>
                            <p class="amount-description">
                                {{
                                    hasBalanceDue
                                        ? 'This receipt reflects the payment collected so far. The remaining balance is due at the clinic.'
                                        : 'This receipt confirms payment collected for the appointment and medicine handover process.'
                                }}
                            </p>
                        </div>
                    </div>
                </main>

                <Divider class="my-5" />

                <!-- Footer section -->
                <footer class="receipt-footer">
                    <p class="footer-note">
                        This is a computer-generated receipt for clinic records.
                    </p>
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
    padding: 0.85rem 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.95rem;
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
    gap: 0.5rem;
}

.amount-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: #0b6e5c;
    letter-spacing: 0.05em;
}

.amount-value {
    margin: 0;
    font-size: 2.25rem;
    font-weight: 800;
    color: #0b6e5c;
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
    margin: 0;
    font-size: 0.84rem;
    color: #0b6e5c;
    line-height: 1.5;
}

.receipt-footer {
    display: flex;
    justify-content: center;
}

.footer-note {
    margin: 0;
    font-size: 0.8rem;
    color: #94a3b8;
}

.print-control-bar__actions :deep(.p-button) {
    white-space: nowrap !important;
    width: auto !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}

/* Print Specific Rules */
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
