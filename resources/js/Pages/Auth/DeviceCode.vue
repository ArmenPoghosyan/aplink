<script setup>
// The page the aplink phone app opens to sign in: its code comes filled in,
// and approving it is the next page. Approved or denied, Passport sends the
// browser back here to say so.
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

const props = defineProps({
    user_code: {
        type: String,
        default: '',
    },
    // The code wasn't found, or has run out
    error: {
        type: String,
        default: null,
    },
    // authorization-approved or authorization-denied, after either
    status: {
        type: String,
        default: null,
    },
});

const code = ref(props.user_code);
</script>

<template>
    <GuestLayout v-if="status === 'authorization-approved'" title="You're signed in" subtitle="Go back to the aplink app: it opens your homes in a moment.">
        <Head title="Signed in" />
        <div class="row justify-center">
            <q-icon name="sym_r_check_circle" color="positive" size="64px" />
        </div>
    </GuestLayout>

    <GuestLayout v-else-if="status === 'authorization-denied'" title="Not signed in" subtitle="The app wasn't let in. Start again from the app to sign in.">
        <Head title="Not signed in" />
    </GuestLayout>

    <GuestLayout v-else title="Sign in to the aplink app" subtitle="Check that this is the code your app shows.">
        <Head title="Sign in to the app" />

        <!-- A plain form: Passport answers with a redirect to the next page -->
        <form method="GET" action="/oauth/device">
            <q-input
                v-model="code"
                name="user_code"
                outlined
                autofocus
                label="Code"
                input-class="text-uppercase"
                :error="!!error"
                :error-message="error"
            >
                <template #prepend><q-icon name="sym_r_smartphone" /></template>
            </q-input>

            <div class="row justify-end q-mt-md">
                <q-btn type="submit" color="primary" unelevated no-caps label="Continue" :disable="!code" />
            </div>
        </form>
    </GuestLayout>
</template>
