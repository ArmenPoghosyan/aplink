<script setup>
// One automation's board: its owners change it, the others in the home see it
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useStore } from 'vuex';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AutomationBoard from '@/Components/Automations/AutomationBoard.vue';
import { link_to } from '@/composables/use_link';

const props = defineProps({
    uuid: {
        type: String,
        required: true,
    },
});

const store = useStore();

const automation = computed(() => store.getters['automations/find'](props.uuid));
const home = computed(() => automation.value && store.getters['homes/find'](automation.value.home_uuid));
</script>

<template>
    <AuthenticatedLayout fill>
        <Head :title="automation?.name ?? 'Automation'" />

        <AutomationBoard
            v-if="automation"
            :key="automation.uuid"
            :automation="automation"
            :editable="Boolean(home?.can_manage)"
        />

        <div v-else class="automation-gone">
            <q-icon name="sym_r_account_tree" size="40px" />
            <div class="md-title q-mt-md">This automation was removed</div>
            <q-btn
                unelevated
                no-caps
                class="btn-tonal q-mt-lg"
                label="Back to automations"
                v-bind="link_to(route('automations.index'))"
            />
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.automation-gone {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 56px 24px;
    border-radius: 28px;
    background: var(--md-surface-container-low);
    text-align: center;
}
</style>
