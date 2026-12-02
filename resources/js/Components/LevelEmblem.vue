<script setup>
import { computed, ref, watch } from 'vue';
import { badgeImageFor } from '@/Utils/levelBadge';

const props = defineProps({
    badge: {
        type: Object,
        default: null,
    },
    size: {
        type: Number,
        default: 56,
    },
    showLabel: {
        type: Boolean,
        default: true,
    },
    variant: {
        type: String,
        default: 'dark',
    },
});

const imageFailed = ref(false);
const image = computed(() => badgeImageFor(props.badge));
const stars = computed(() => '★'.repeat(Math.max(1, Math.min(3, Number(props.badge?.stars ?? 1)))));
const isLight = computed(() => props.variant === 'light');
const emblemStyle = computed(() => ({
    '--emblem-size': `${props.size}px`,
    '--emblem-color': props.badge?.color || '#4ed4d4',
    '--emblem-label-color': isLight.value ? '#122335' : (props.badge?.color || '#4ed4d4'),
    '--emblem-glow-color': isLight.value
        ? 'color-mix(in srgb, #122335 22%, transparent)'
        : `color-mix(in srgb, ${props.badge?.color || '#4ed4d4'} 55%, transparent)`,
}));

watch(() => props.badge?.key, () => {
    imageFailed.value = false;
});
</script>

<template>
    <span v-if="badge" class="level-emblem" :style="emblemStyle">
        <img
            v-if="image && !imageFailed"
            :src="image"
            alt=""
            class="level-emblem__image"
            @error="imageFailed = true"
        >
        <span v-else class="level-emblem__fallback" aria-hidden="true">{{ badge.icon }}</span>
        <span v-if="showLabel" class="level-emblem__label">
            {{ badge.family }}
            <span class="level-emblem__stars" :aria-label="`${badge.stars} bintang`">{{ stars }}</span>
        </span>
    </span>
</template>

<style scoped>
.level-emblem {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.level-emblem__image {
    width: var(--emblem-size);
    height: var(--emblem-size);
    object-fit: contain;
    image-rendering: pixelated;
    filter: drop-shadow(0 0 10px var(--emblem-glow-color));
}

.level-emblem__fallback {
    display: grid;
    place-items: center;
    width: var(--emblem-size);
    height: var(--emblem-size);
    color: var(--emblem-label-color);
    font-size: calc(var(--emblem-size) * 0.55);
    line-height: 1;
}

.level-emblem__label {
    color: var(--emblem-label-color);
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 0.12em;
    line-height: 1;
    text-transform: uppercase;
    white-space: nowrap;
}

.level-emblem__stars {
    margin-left: 2px;
}
</style>
