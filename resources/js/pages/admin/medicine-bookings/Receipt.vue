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
        request_type_label: string;
        status_label: string;
        complaints: string | null;
        medicines: DispensedMedicine[];
        days_prescription: number;
        follow_up_date: string | null;
        medication_instructions: string | null;
        amount: string;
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

const formattedAmount = computed(() =>
    new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(props.booking.amount || 0)),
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
        <Head :title="`Medicine Receipt - #${props.booking.id}`" />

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
                                        WE TAKE CARE OF YOUR HEALTH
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
                                <span v-if="registrationLine" class="doctor-reg">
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
                                <span class="receipt-meta-label">ORDER NO.</span>
                                <span class="receipt-meta-value">
                                    #MB-{{ props.booking.id }}
                                </span>
                            </div>
                            <div class="receipt-meta-item">
                                <span class="receipt-meta-label">DATE</span>
                                <span class="receipt-meta-value">
                                    {{ props.booking.date_label }}
                                </span>
                            </div>
                            <div
                                v-if="props.booking.time_label"
                                class="receipt-meta-item"
                            >
                                <span class="receipt-meta-label">TIME</span>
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
                            <h3 class="section-title">ORDER DETAILS</h3>

                            <div class="details-table">
                                <div class="details-row">
                                    <span class="details-label">
                                        Patient Name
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
                                        Request Type
                                    </span>
                                    <span class="details-value">
                                        {{ props.booking.request_type_label }} ·
                                        {{ props.booking.fulfillment_label }}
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

                        <div class="amount-box">
                            <span class="amount-box__label">TOTAL AMOUNT</span>
                            <strong class="amount-box__value">
                                {{ formattedAmount }}
                            </strong>
                            <span class="amount-box__status">
                                {{ props.booking.payment_status }}
                            </span>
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
                                    v-for="(med, index) in props.booking.medicines"
                                    :key="`${med.id}-${index}`"
                                >
                                    <td>{{ index + 1 }}</td>
                                    <td>
                                        <strong>{{ med.name || med.label }}</strong>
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

                <footer class="receipt-footer">
                    <div class="receipt-footer__contact">
                        <span v-if="props.clinic.phone">
                            <i class="pi pi-phone"></i>
                            {{ props.clinic.phone }}
                        </span>
                        <span v-if="props.clinic.email">
                            <i class="pi pi-envelope"></i>
                            {{ props.clinic.email }}
                        </span>
                    </div>
                    <div class="receipt-footer__sign">
                        Authorized Signature
                    </div>
                </footer>
            </div>
        </div>
    </div>
</template>

<style scoped>
.receipt-print-page {
    min-height: 100vh;
    background: #f1f5f9;
    padding-bottom: 2.5rem;
    color: #0f172a;
}

.print-control-bar {
    position: sticky;
    top: 0;
    z-index: 20;
    background: #ffffff;
    border-bottom: 1px solid #e2e8f0;
    padding: 0.75rem 1.25rem;
}

.print-control-bar__content {
    max-width: 52rem;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.print-control-bar__title {
    font-weight: 700;
    color: #0f172a;
}

.print-control-bar__actions {
    display: flex;
    gap: 0.5rem;
}

.receipt-outer-container {
    max-width: 52rem;
    margin: 1.5rem auto 0;
    padding: 0 1rem;
}

.receipt-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 2rem;
    box-shadow: 0 8px 28px rgba(15, 23, 42, 0.06);
}

.receipt-header {
    display: flex;
    justify-content: space-between;
    gap: 1.5rem;
    flex-wrap: wrap;
}

.clinic-logo-banner {
    max-height: 3.5rem;
    max-width: 14rem;
    object-fit: contain;
    margin-bottom: 0.65rem;
}

.clinic-brand-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 0.65rem;
}

.clinic-logo-placeholder {
    width: 2.6rem;
    height: 2.6rem;
    border-radius: 10px;
    background: #0f766e;
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 1.15rem;
}

.clinic-title {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 800;
    color: #0f766e;
}

.clinic-tagline {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    color: #64748b;
}

.doctor-name {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 800;
}

.doctor-meta {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    margin-top: 0.25rem;
    font-size: 0.82rem;
    color: #475569;
}

.receipt-header__right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.65rem;
}

.receipt-badge {
    padding: 0.35rem 0.9rem;
    border-radius: 999px;
    background: #e6f7f4;
    color: #0f766e;
    font-size: 0.78rem;
    font-weight: 800;
    letter-spacing: 0.08em;
}

.receipt-meta-box {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    text-align: right;
}

.receipt-meta-item {
    display: flex;
    gap: 0.75rem;
    justify-content: flex-end;
    font-size: 0.82rem;
}

.receipt-meta-label {
    color: #64748b;
    font-weight: 700;
}

.receipt-meta-value {
    font-weight: 800;
    color: #0f172a;
}

.payment-details-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 13rem;
    gap: 1.25rem;
    align-items: start;
}

.section-title {
    margin: 0 0 0.7rem;
    font-size: 0.76rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    color: #0f766e;
}

.details-table {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.details-row {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    font-size: 0.88rem;
    padding-bottom: 0.35rem;
    border-bottom: 1px dashed #e2e8f0;
}

.details-label {
    color: #64748b;
}

.details-value {
    color: #0f172a;
    text-align: right;
}

.amount-box {
    padding: 1.15rem;
    border-radius: 12px;
    background: #f0fdfa;
    border: 1.5px solid #99f6e4;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.3rem;
    text-align: center;
}

.amount-box__label {
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    color: #0f766e;
}

.amount-box__value {
    font-size: 1.55rem;
    font-weight: 900;
    color: #0f172a;
}

.amount-box__status {
    font-size: 0.76rem;
    font-weight: 700;
    padding: 0.15rem 0.6rem;
    border-radius: 999px;
    background: #0f766e;
    color: #ffffff;
}

.medicines-block,
.instructions-block {
    margin-top: 1.5rem;
}

.medicines-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.86rem;
}

.medicines-table th,
.medicines-table td {
    padding: 0.55rem 0.65rem;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
}

.medicines-table th {
    background: #f8fafc;
    color: #475569;
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.text-right {
    text-align: right !important;
}

.instructions-block p {
    margin: 0;
    padding: 0.75rem 0.9rem;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    font-size: 0.88rem;
    line-height: 1.55;
    white-space: pre-wrap;
}

.receipt-footer {
    margin-top: 2rem;
    padding-top: 1rem;
    border-top: 1px solid #e2e8f0;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    font-size: 0.8rem;
    color: #64748b;
}

.receipt-footer__contact {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
}

.receipt-footer__sign {
    padding-top: 1.75rem;
    border-top: 1px solid #94a3b8;
    min-width: 10rem;
    text-align: center;
    font-weight: 700;
    color: #334155;
}

@media print {
    .no-print {
        display: none !important;
    }

    .receipt-print-page {
        background: #ffffff;
        padding: 0;
    }

    .receipt-outer-container {
        margin: 0;
        padding: 0;
        max-width: 100%;
    }

    .receipt-card {
        border: none;
        box-shadow: none;
        padding: 0.5rem;
    }
}
</style>
