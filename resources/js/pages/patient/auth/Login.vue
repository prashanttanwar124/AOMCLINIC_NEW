<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import { ref } from 'vue';
import { store } from '@/actions/App/Http/Controllers/Patient/Auth/AuthenticatedPatientSessionController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { privacy as privacyRoute, terms as termsRoute } from '@/routes/legal';
import { request as forgotPassword } from '@/routes/patient/password';

defineOptions({
    layout: {
        title: 'Wishing you good health',
        description:
            'Sign in with your phone number or email to manage appointments, tokens & medicines',
        showBlessing: true,
    },
});

const props = defineProps<{
    status?: string | null;
    prefillIdentifier?: string | null;
}>();

const identifier = ref(props.prefillIdentifier ?? '');
</script>

<template>
    <div class="care-login">
        <Head title="Sign In" />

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
                        v-model="identifier"
                        type="text"
                        name="email"
                        required
                        :autofocus="!prefillIdentifier"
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

                <p class="care-login__legal">
                    By signing in or registering with the clinic, you accept our
                    <Link
                        :href="termsRoute()"
                        class="care-login__legal-link"
                        data-test="patient-login-terms-link"
                    >
                        Terms &amp; Conditions
                    </Link>
                    and
                    <Link
                        :href="privacyRoute()"
                        class="care-login__legal-link"
                        data-test="patient-login-privacy-link"
                    >
                        Privacy Policy</Link
                    >.
                </p>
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

.care-login :deep(.field label) {
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--mc-ink, #11181c);
}

.care-login :deep(.p-inputtext),
.care-login :deep(.p-password-input) {
    min-height: 2.85rem;
    font-size: 0.96rem;
    border-radius: var(--mc-radius-control, 12px);
}

.care-login__submit {
    min-height: 3rem;
    border-radius: 999px !important;
    font-size: 0.95rem !important;
    font-weight: 600 !important;
    background: var(--mc-pill-dark, #141c1f) !important;
    border-color: var(--mc-pill-dark, #141c1f) !important;
    color: var(--mc-pill-dark-ink, #ffffff) !important;
}

.care-login__submit:hover:not(:disabled) {
    opacity: 0.9;
}

.care-login__forgot-link {
    font-size: 0.84rem;
    font-weight: 600;
}

.care-login__legal {
    margin: 0.2rem 0 0;
    padding-top: 0.85rem;
    border-top: 1px solid var(--mc-line, rgba(15, 23, 26, 0.08));
    font-size: 0.8rem;
    line-height: 1.55;
    color: var(--mc-ink-2, #4c5b61);
    text-align: center;
}

.care-login__legal-link {
    display: inline;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--mc-brand, #0b6e5c);
    font-family: inherit;
    font-size: inherit;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}

.care-login__legal-link:hover {
    color: var(--mc-brand-hover, #08594a);
}
</style>
