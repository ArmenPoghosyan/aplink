<script setup>
import { ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useStore } from 'vuex';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { link_to } from '@/composables/use_link';
import { form_errors } from '@/composables/use_errors';

defineProps({
    is_first_home: {
        type: Boolean,
        default: true,
    },
});

const store = useStore();
const user = usePage().props.auth.user;

const name_suggestions = ['My Home', 'Apartment', 'Country House', 'Office'];

const form = ref({
    name: '',
});

// What the server refused, by field
const errors = ref({});
const saving = ref(false);

// The stores load the new home, then it opens
const submit = async () => {
    saving.value = true;

    try {
        const home = await store.dispatch('homes/create', form.value.name);

        router.visit(route('homes.show', home.uuid));
    } catch (error) {
        errors.value = form_errors(error);
        saving.value = false;
    }
};

const log_out = () => router.post(route('logout'));
</script>

<template>
    <GuestLayout
        :title="is_first_home ? 'Create your home' : 'Add a home'"
        subtitle="All your devices live in a home. Give it a name, then add rooms to organize them."
    >
        <Head title="Create a home" />

        <q-form class="column" style="gap: 16px" @submit="submit">
            <q-input
                v-model="form.name"
                outlined
                autofocus
                label="Home name"
                :error="!!errors.name"
                :error-message="errors.name"
            >
                <template #prepend><q-icon name="sym_r_home" /></template>
            </q-input>

            <div class="row" style="gap: 8px">
                <button
                    v-for="suggestion in name_suggestions"
                    :key="suggestion"
                    type="button"
                    class="md-chip"
                    @click="form.name = suggestion"
                >
                    <q-icon name="sym_r_home" size="18px" />
                    {{ suggestion }}
                </button>
            </div>

            <q-btn
                type="submit"
                color="primary"
                label="Create home"
                size="lg"
                no-caps
                unelevated
                class="full-width"
                :loading="saving"
            />
        </q-form>

        <template #footer>
            <template v-if="is_first_home">
                <span class="text-muted">Signed in as {{ user.email }}</span>
                <q-btn flat dense no-caps color="primary" label="Log out" class="q-ml-xs" @click="log_out" />
            </template>
            <q-btn
                v-else
                flat
                dense
                no-caps
                color="primary"
                icon="sym_r_arrow_back"
                label="Back to my home"
                v-bind="link_to(route('dashboard'))"
            />
        </template>
    </GuestLayout>
</template>
