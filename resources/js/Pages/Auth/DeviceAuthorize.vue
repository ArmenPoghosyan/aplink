<script setup>
// Lets the aplink phone app in, once the user has checked its code. Anyone
// could send a link with a code of theirs, so it says to approve only a code
// the user's own phone shows right now.
import { Head } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';

defineProps({
    client: Object,
    user: Object,
    scopes: Array,
    authToken: String,
    user_code: String,
    csrfToken: String,
});
</script>

<template>
    <GuestLayout title="Sign in to the aplink app">
        <Head title="Sign in to the app" />

        <div class="text-body1">
            <strong>{{ client.name }}</strong> asks to use your account
            <span class="text-muted">({{ user.email }})</span>.
        </div>

        <div class="device-code q-my-lg">{{ user_code }}</div>

        <div v-if="scopes.length" class="q-mb-md">
            <q-list dense>
                <q-item v-for="scope in scopes" :key="scope.id" class="q-px-none">
                    <q-item-section avatar style="min-width: 32px">
                        <q-icon name="sym_r_check_circle" color="positive" />
                    </q-item-section>
                    <q-item-section>{{ scope.description }}</q-item-section>
                </q-item>
            </q-list>
        </div>

        <div class="text-body2 text-muted">
            Only approve if your phone shows this same code right now. If someone sent you this link, cancel.
        </div>

        <!--
            Plain forms on purpose: Passport answers with a redirect back to
            /oauth/device, which must be a full browser navigation.
        -->
        <div class="row justify-end q-gutter-sm q-mt-lg">
            <form method="POST" action="/oauth/device/authorize">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="_method" value="DELETE" />
                <input type="hidden" name="auth_token" :value="authToken" />

                <q-btn type="submit" flat no-caps label="Cancel" />
            </form>

            <form method="POST" action="/oauth/device/authorize">
                <input type="hidden" name="_token" :value="csrfToken" />
                <input type="hidden" name="auth_token" :value="authToken" />

                <q-btn type="submit" color="primary" unelevated no-caps label="Approve" />
            </form>
        </div>
    </GuestLayout>
</template>

<style scoped>
.device-code {
    padding: 16px;
    border-radius: 16px;
    background: var(--md-surface-container-high);
    font-size: 28px;
    font-weight: 600;
    letter-spacing: 0.2em;
    text-align: center;
}
</style>
