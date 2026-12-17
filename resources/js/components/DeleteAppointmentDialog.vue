<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { destroy as destroyAppointmentRoute } from '@/routes/admin/appointments';

export type DeleteAppointmentTarget = {
    id: number;
    patientName: string;
    session: string;
    appointmentNumber: string;
    appointmentDate?: string | null;
    isCompleted: boolean;
};

const props = defineProps<{
    visible: boolean;
    appointment: DeleteAppointmentTarget | null;
}>();

const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'deleted'): void;
}>();

const form = useForm({
    delete_pin: '',
});

const forcePinPrompt = ref(false);

const visibleModel = computed<boolean>({
    get: () => props.visible,
    set: (value: boolean) => {
        if (!value && form.processing) {
            return;
        }

        emit('update:visible', value);
    },
});

const requiresPin = computed<boolean>(
    () => Boolean(props.appointment?.isCompleted) || forcePinPrompt.value,
);

const canSubmit = computed<boolean>(() => {
    if (!props.appointment || form.processing) {
        return false;
    }

    if (requiresPin.value) {
        return /^\d{4}$/.test(form.delete_pin.trim());
    }

    return true;
});

watch(
    [() => props.visible, () => props.appointment?.id],
    ([isVisible]) => {
        if (isVisible) {
            form.reset();
            form.clearErrors();
            forcePinPrompt.value = false;
        }
    },
);

function handlePinInput(event: Event): void {
    const target = event.target as HTMLInputElement | null;
    const sanitized = (target?.value ?? '').replace(/\D/g, '').slice(0, 4);

    form.delete_pin = sanitized;

    if (target && target.value !== sanitized) {
        target.value = sanitized;
    }

    if (form.errors.delete_pin) {
        form.clearErrors('delete_pin');
    }
}

function submitDelete(): void {
    if (!props.appointment || form.processing) {
        return;
    }

    if (requiresPin.value && !/^\d{4}$/.test(form.delete_pin.trim())) {
        form.setError('delete_pin', 'Please enter the 4-digit Admin Delete PIN.');

        return;
    }

    form.delete(destroyAppointmentRoute(props.appointment.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.clearErrors();
            forcePinPrompt.value = false;
            emit('update:visible', false);
            emit('deleted');
        },
        onError: (errors) => {
            if (errors.delete_pin) {
                forcePinPrompt.value = true;
            }
        },
    });
}
</script>

<template>
    <Dialog
        v-model:visible="visibleModel"
        modal
        dismissable-mask
        :closable="!form.processing"
        :header="
            requiresPin ? 'Delete Completed Appointment' : 'Delete Appointment'
        "
        :style="{ width: requiresPin ? '460px' : '420px', maxWidth: '95vw' }"
    >
        <form class="delete-apt-form" @submit.prevent="submitDelete">
            <p class="delete-apt-copy">
                Are you sure you want to permanently delete
                <strong>{{ appointment?.patientName }}</strong>'s
                <strong>{{ appointment?.session }}</strong> appointment
                (<strong>Token #{{ appointment?.appointmentNumber }}</strong>
                <template v-if="appointment?.appointmentDate">
                    on <strong>{{ appointment.appointmentDate }}</strong> </template
                >)? This action cannot be undone.
            </p>

            <div v-if="requiresPin" class="delete-apt-pin-box">
                <div class="delete-apt-pin-notice">
                    <i class="pi pi-shield"></i>
                    <div>
                        <strong>Admin Delete PIN Required</strong>
                        <p>
                            This appointment is already <strong>Completed</strong>.
                            Enter today's 4-digit Admin PIN from
                            <strong>Booking Settings</strong> to confirm deletion.
                            Completed visits are not added to Missed Appointments.
                        </p>
                    </div>
                </div>

                <div class="delete-apt-pin-field">
                    <label
                        for="completed-appointment-delete-pin"
                        class="delete-apt-pin-label"
                    >
                        Today's 4-Digit Admin Delete PIN
                    </label>
                    <InputText
                        id="completed-appointment-delete-pin"
                        :model-value="form.delete_pin"
                        name="completed_appointment_delete_pin"
                        type="text"
                        inputmode="numeric"
                        maxlength="4"
                        autocomplete="off"
                        data-lpignore="true"
                        data-1p-ignore="true"
                        placeholder="0000"
                        class="delete-apt-pin-input"
                        :invalid="Boolean(form.errors.delete_pin)"
                        :disabled="form.processing"
                        fluid
                        @input="handlePinInput"
                    />
                    <InputError :message="form.errors.delete_pin" />
                </div>
            </div>

            <p v-else class="delete-apt-muted-note">
                <i class="pi pi-info-circle"></i>
                <span>
                    This uncompleted appointment will be archived in Missed
                    Appointments.
                </span>
            </p>
        </form>

        <template #footer>
            <div class="delete-apt-footer">
                <Button
                    type="button"
                    label="Cancel"
                    severity="secondary"
                    outlined
                    class="delete-apt-btn"
                    :disabled="form.processing"
                    @click="visibleModel = false"
                />
                <Button
                    type="button"
                    :label="
                        requiresPin
                            ? 'Verify PIN & Delete'
                            : 'Delete Appointment'
                    "
                    icon="pi pi-trash"
                    severity="danger"
                    class="delete-apt-btn"
                    :loading="form.processing"
                    :disabled="!canSubmit"
                    @click="submitDelete"
                />
            </div>
        </template>
    </Dialog>
</template>

<style scoped>
.delete-apt-form {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.delete-apt-copy {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.55;
    color: var(--text-color);
}

.delete-apt-muted-note {
    margin: 0;
    display: flex;
    align-items: flex-start;
    gap: 0.45rem;
    padding: 0.65rem 0.8rem;
    border-radius: 9px;
    border: 1px solid var(--surface-border);
    background: var(--surface-ground);
    font-size: 0.78rem;
    line-height: 1.45;
    color: var(--text-secondary-color);
}

.delete-apt-muted-note i {
    margin-top: 0.1rem;
    flex-shrink: 0;
    color: var(--primary-color);
}

.delete-apt-pin-box {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.delete-apt-pin-notice {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    padding: 0.75rem 0.9rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, #ef4444 32%, var(--surface-border));
    background: color-mix(in srgb, #ef4444 7%, var(--surface-card));
    font-size: 0.8rem;
    line-height: 1.45;
    color: var(--text-color);
}

.delete-apt-pin-notice i {
    margin-top: 0.12rem;
    font-size: 1rem;
    color: #dc2626;
    flex-shrink: 0;
}

.delete-apt-pin-notice strong {
    display: inline-block;
    font-weight: 700;
}

.delete-apt-pin-notice p {
    margin: 0.2rem 0 0;
    color: var(--text-secondary-color);
}

.delete-apt-pin-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.delete-apt-pin-label {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-color);
}

.delete-apt-pin-input {
    text-align: center;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: 0.55em;
    padding-left: 0.95rem;
}

.delete-apt-footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}

.delete-apt-btn {
    width: auto !important;
    white-space: nowrap;
}
</style>
