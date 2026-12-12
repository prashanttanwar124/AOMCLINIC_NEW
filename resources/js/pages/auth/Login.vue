<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { ref } from 'vue';
import { store } from '@/actions/Laravel/Fortify/Http/Controllers/AuthenticatedSessionController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { privacy as privacyRoute, terms as termsRoute } from '@/routes/legal';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Staff Sign In',
        description:
            'Enter your email and password to access the clinic workspace',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const remember = ref(false);
</script>

<template>
    <div class="staff-login">
        <Head title="Staff Login" />

        <div v-if="status" class="inline-status">
            <Message severity="success" :closable="false">{{ status }}</Message>
        </div>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="auth-form"
        >
            <div class="form-grid">
                <div class="field">
                    <label for="email">Email address</label>
                    <InputText
                        id="email"
                        type="email"
                        name="email"
                        required
                        autofocus
                        autocomplete="email"
                        placeholder="email@example.com"
                        fluid
                        :invalid="!!errors.email"
                    />
                    <InputError :message="errors.email" />
                </div>

                <div class="field">
                    <div class="field-row">
                        <label for="password">Password</label>
                        <TextLink v-if="canResetPassword" :href="request()">
                            Forgot password?
                        </TextLink>
                    </div>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Password"
                        :invalid="!!errors.password"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="remember-row">
                    <Checkbox v-model="remember" input-id="remember" binary />
                    <input
                        type="hidden"
                        name="remember"
                        :value="remember ? '1' : '0'"
                    />
                    <label for="remember">Remember me</label>
                </div>
                <InputError :message="errors.remember" />

                <Button
                    type="submit"
                    label="Log in"
                    icon="pi pi-sign-in"
                    :loading="processing"
                    fluid
                    data-test="login-button"
                />
            </div>
        </Form>

        <p class="staff-login__legal">
            By signing in, you agree to the clinic's
            <Link :href="termsRoute()" class="staff-login__legal-link">
                Terms &amp; Conditions
            </Link>
            and
            <Link :href="privacyRoute()" class="staff-login__legal-link">
                Privacy Policy</Link
            >.
        </p>
    </div>
</template>

<style scoped>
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

.staff-login__legal {
    margin: 1rem 0 0;
    padding-top: 0.75rem;
    border-top: 1px solid var(--surface-border);
    font-size: 0.8rem;
    line-height: 1.5;
    color: var(--text-secondary-color);
    text-align: center;
}

.staff-login__legal-link {
    display: inline;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--primary-color);
    font-family: inherit;
    font-size: inherit;
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}
</style>
