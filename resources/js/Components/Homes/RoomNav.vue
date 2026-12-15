<script setup>
// The home's rooms beside its devices; each jumps to its room's section
defineProps({
    // Each as { key, name }, the key being the id of the room's section
    rooms: {
        type: Array,
        required: true,
    },
});

const jump_to = (key) => document.getElementById(key)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
</script>

<template>
    <nav class="room-nav" aria-label="Rooms">
        <a
            v-for="room in rooms"
            :key="room.key"
            :href="`#${room.key}`"
            class="room-nav__item"
            @click.prevent="jump_to(room.key)"
        >
            <q-icon name="sym_r_meeting_room" size="22px" />
            <span class="ellipsis">{{ room.name }}</span>
        </a>
    </nav>
</template>

<style scoped>
.room-nav {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.room-nav__item {
    display: flex;
    align-items: center;
    gap: 16px;
    min-height: 56px;
    padding: 0 20px;
    border-radius: 28px;
    color: var(--md-on-surface);
    font-size: 16px;
    font-weight: 500;
    text-decoration: none;
    transition: background-color 0.2s ease;
}

.room-nav__item:hover {
    background: color-mix(in srgb, var(--md-on-surface) 8%, transparent);
}

.room-nav__item:focus-visible {
    outline: 3px solid var(--md-primary);
    outline-offset: -3px;
}

.room-nav__item .q-icon {
    color: var(--md-on-surface-variant);
}
</style>
