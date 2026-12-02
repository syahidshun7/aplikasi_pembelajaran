<script setup>
import { computed, ref, watch } from 'vue';
import { badgeImageFor } from '@/Utils/levelBadge';

const props = defineProps({
    badge: {
        type: Object,
        default: null,
    },
    size: {
        type: String,
        default: 'md',
    },
    showTitle: {
        type: Boolean,
        default: true,
    },
    showNext: {
        type: Boolean,
        default: false,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const imageFailed = ref(false);
const badgeImage = computed(() => badgeImageFor(props.badge));
const stars = computed(() => '★'.repeat(Math.max(1, Math.min(3, Number(props.badge?.stars ?? 1)))));

watch(() => props.badge?.key, () => {
    imageFailed.value = false;
});
const ariaLabel = computed(() => {
    if (!props.badge) {
        return 'Badge level';
    }

    return `Badge ${props.badge.family} ${props.badge.stars} bintang, ${props.badge.title}`;
});
</script>

<template>
    <span
        v-if="badge"
        class="level-badge-wrap"
        :class="[`level-badge-wrap--${size}`, { 'level-badge-wrap--compact': compact }]"
    >
        <span
            class="level-badge"
            :style="{ '--badge-color': badge.color }"
            role="img"
            :aria-label="ariaLabel"
        >
            <span class="level-badge__icon" aria-hidden="true">
                <img
                    v-if="badgeImage && !imageFailed"
                    :src="badgeImage"
                    alt=""
                    class="level-badge__image"
                    @error="imageFailed = true"
                >
                <template v-else>{{ badge.icon }}</template>
            </span>
            <span class="level-badge__body">
                <span v-if="!compact" class="level-badge__family">
                    {{ badge.family }}
                    <span class="level-badge__stars" :aria-label="`${badge.stars} bintang`">{{ stars }}</span>
                </span>
                <span v-else class="level-badge__stars" :aria-label="`${badge.stars} bintang`">{{ stars }}</span>
                <span v-if="!compact && showTitle" class="level-badge__title">{{ badge.title }}</span>
            </span>
        </span>
        <small v-if="showNext && badge.next" class="level-badge__next">
            Berikutnya: {{ badge.next.label }} · {{ badge.next.title }} · LVL {{ badge.next.level }}
        </small>
    </span>
</template>

<style scoped>
.level-badge-wrap {
    display: inline-flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    min-width: 0;
    vertical-align: middle;
}

.level-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    border: 2px solid var(--badge-color);
    background: #0d1117;
    color: var(--badge-color);
    box-shadow: 3px 3px 0 rgba(0, 0, 0, 0.35);
    line-height: 1;
    white-space: nowrap;
}

.level-badge__icon {
    display: grid;
    place-items: center;
    font-size: 13px;
    line-height: 1;
}

.level-badge__image {
    display: block;
    width: 18px;
    height: 18px;
    object-fit: contain;
    image-rendering: pixelated;
}

.level-badge__body {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}

.level-badge__family {
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.level-badge__stars {
    margin-left: 2px;
    font-size: 9px;
    letter-spacing: 0.06em;
}

.level-badge__title {
    color: #94a3b8;
    font-size: 8px;
    font-weight: 600;
    letter-spacing: 0.1em;
    text-transform: uppercase;
}

.level-badge__next {
    color: #94a3b8;
    font-size: 8px;
    letter-spacing: 0.04em;
    line-height: 1.3;
}

/* xs */
.level-badge-wrap--xs .level-badge {
    gap: 4px;
    padding: 3px 6px;
    box-shadow: 2px 2px 0 rgba(0, 0, 0, 0.35);
}

.level-badge-wrap--xs .level-badge__icon {
    font-size: 10px;
}

.level-badge-wrap--xs .level-badge__image {
    width: 14px;
    height: 14px;
}

.level-badge-wrap--xs .level-badge__stars {
    font-size: 8px;
}

/* sm */
.level-badge-wrap--sm .level-badge {
    padding: 4px 8px;
}

.level-badge-wrap--sm .level-badge__icon {
    font-size: 11px;
}

.level-badge-wrap--sm .level-badge__image {
    width: 16px;
    height: 16px;
}

.level-badge-wrap--sm .level-badge__family {
    font-size: 9px;
}

/* md (default) */
.level-badge-wrap--md .level-badge {
    padding: 6px 10px;
}

/* lg */
.level-badge-wrap--lg .level-badge {
    gap: 9px;
    padding: 8px 12px;
}

.level-badge-wrap--lg .level-badge__icon {
    font-size: 17px;
}

.level-badge-wrap--lg .level-badge__image {
    width: 26px;
    height: 26px;
}

.level-badge-wrap--lg .level-badge__family {
    font-size: 12px;
}

.level-badge-wrap--lg .level-badge__title {
    font-size: 9px;
}
</style>
