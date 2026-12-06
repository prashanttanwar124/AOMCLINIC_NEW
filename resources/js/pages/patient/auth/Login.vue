<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { store } from '@/actions/App/Http/Controllers/Patient/Auth/AuthenticatedPatientSessionController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { request as forgotPassword } from '@/routes/patient/password';

defineOptions({
    layout: {
        title: 'Welcome back',
        description:
            'Sign in with your phone number or email to book & manage your visits',
    },
});

defineProps<{
    status?: string | null;
}>();
</script>

<template>
    <div class="care-login">
        <Head title="Sign In" />

        <div class="care-login__badge">
            <i class="pi pi-heart-fill"></i>
            <span>Patient Portal</span>
        </div>

        <Message v-if="status" severity="success" :closable="false">
            {{ status }}
        </Message>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="auth-form"
        >
            <div class="form-grid">
                <div class="field">
                    <label for="email">Phone Number or Email</label>
                    <InputText
                        id="email"
                        type="text"
                        name="email"
                        required
                        autofocus
                        autocomplete="username"
                        placeholder="9876543210 or you@example.com"
                        fluid
                        class="care-login__input"
                        :invalid="!!errors.email"
                    />
                    <InputError :message="errors.email" />
                </div>

                <div class="field">
                    <div class="field-row">
                        <label for="password">Password</label>
                        <TextLink
                            :href="forgotPassword()"
                            class="care-login__forgot-link"
                            data-test="patient-forgot-password-link"
                        >
                            Forgot password?
                        </TextLink>
                    </div>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        :invalid="!!errors.password"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="remember-row">
                    <Checkbox input-id="remember" name="remember" binary />
                    <label for="remember">Keep me signed in</label>
                </div>

                <Button
                    type="submit"
                    label="Continue"
                    icon="pi pi-arrow-right"
                    icon-pos="right"
                    :loading="processing"
                    fluid
                    class="care-login__submit"
                    data-test="patient-login-button"
                />
            </div>
        </Form>
    </div>
</template>

<style scoped>
.care-login {
    display: flex;
    flex-direction: column;
    gap: 1.1rem;
}

.care-login__badge {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    gap: 0.45rem;
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    background: #eef7f3;
    border: 1px solid #cce3d8;
    color: #0f766e;
    font-size: 0.9rem;
    font-weight: 700;
}

.care-login :deep(.field label) {
    font-size: 1rem;
    font-weight: 700;
    color: #13221e;
}

.care-login :deep(.p-inputtext),
.care-login :deep(.p-password-input) {
    min-height: 3.25rem;
    font-size: 1.08rem;
    border-radius: 12px;
}

.care-login__submit {
    min-height: 3.3rem;
    border-radius: 12px !important;
    font-size: 1.08rem !important;
    font-weight: 700 !important;
}

.care-login__forgot-link {
    font-size: 0.95rem;
    font-weight: 700;
}

.remember-row {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    font-size: 1rem;
    font-weight: 600;
    color: #334155;
}

.remember-row label {
    cursor: pointer;
    user-select: none;
}
</style>
