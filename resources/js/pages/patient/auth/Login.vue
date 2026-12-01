<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import { store } from '@/actions/App/Http/Controllers/Patient/Auth/AuthenticatedPatientSessionController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';

defineOptions({
    layout: {
        title: 'Welcome back',
        description: 'Sign in with your phone number or email to book & manage your visits',
    },
});
</script>

<template>
    <div class="care-login">
        <Head title="Sign In" />

        <div class="care-login__badge">
            <i class="pi pi-heart-fill"></i>
            <span>Wellness &amp; Care Portal</span>
        </div>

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
                    <label for="password">Password</label>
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
    padding: 0.32rem 0.75rem;
    border-radius: 999px;
    background: #eef7f3;
    border: 1px solid #cce3d8;
    color: #0f766e;
    font-size: 0.76rem;
    font-weight: 700;
}

.care-login :deep(.p-inputtext),
.care-login :deep(.p-password-input) {
    min-height: 2.85rem;
    font-size: 1rem;
    border-radius: 10px;
}

.care-login__submit {
    min-height: 2.95rem;
    border-radius: 12px !important;
    font-size: 0.96rem !important;
}

.remember-row {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    font-size: 0.88rem;
    color: var(--text-secondary-color);
}

.remember-row label {
    cursor: pointer;
    user-select: none;
}
</style>
