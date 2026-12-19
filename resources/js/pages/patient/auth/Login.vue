<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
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
const remember = ref(false);
</script>

<template>
    <div class="care-login">
        <Head title="Sign In" />

        <div class="care-login__badge">
            <i class="pi pi-heart-fill"></i>
            <span>Care Space</span>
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

                <div class="remember-row">
                    <Checkbox v-model="remember" input-id="remember" binary />
                    <input
                        type="hidden"
                        name="remember"
                        :value="remember ? '1' : '0'"
                    />
                    <label for="remember">Keep me signed in</label>
                </div>
                <InputError :message="errors.remember" />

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

.care-login__legal {
    margin: 0.15rem 0 0;
    padding-top: 0.75rem;
    border-top: 1px solid #e7f0ec;
    font-size: 0.86rem;
    line-height: 1.55;
    color: #4b615a;
    text-align: center;
}

.care-login__legal-link {
    display: inline;
    padding: 0;
    border: 0;
    background: transparent;
    color: #0f766e;
    font-family: inherit;
    font-size: inherit;
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}

.care-login__legal-link:hover {
    color: #115e59;
}
</style>
