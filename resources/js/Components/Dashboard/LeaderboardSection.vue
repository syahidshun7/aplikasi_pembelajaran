<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { badgeImageFor } from '@/Utils/levelBadge';

const props = defineProps({
    items: {
        type: Array,
        default: () => [],
    },
    leaderboards: {
        type: Object,
        default: () => ({}),
    },
    metadata: {
        type: Object,
        default: () => ({}),
    },
    classOptions: {
        type: Array,
        default: () => [],
    },
    selectedClassGroupId: {
        type: [Number, String],
        default: null,
    },
    classLoading: {
        type: Boolean,
        default: false,
    },
    mode: {
        type: String,
        default: 'global',
    },
});

const emit = defineEmits(['update:mode', 'update:selectedClassGroupId']);

const validModes = ['global', 'class'];
const modeAliases = {
    job: 'global',
    overall: 'global',
    party: 'class',
};
const modeMetaMap = {
    global: {
        label: 'Global',
        title: 'Top Adventurers - Global',
        rankTitle: 'Rank #1 Global',
        emptyCopy: 'Belum ada data rank global pada jurusan kamu.',
    },
    class: {
        label: 'Kelas Saya',
        title: 'Top Adventurers - Kelas Saya',
        rankTitle: 'Rank #1 Kelas',
        emptyCopy: 'Pilih kelas untuk melihat rank, atau join study group jika belum punya kelas.',
    },
};

const normalizeMode = (value) => {
    if (typeof value !== 'string') {
        return 'global';
    }

    const normalized = value.trim().toLowerCase();
    const resolved = modeAliases[normalized] ?? normalized;
    return validModes.includes(resolved) ? resolved : 'global';
};

const selectedMode = computed({
    get: () => normalizeMode(props.mode),
    set: (nextMode) => emit('update:mode', normalizeMode(nextMode)),
});
const normalizedSelectedClassGroupId = computed({
    get: () => {
        const parsed = Number.parseInt(props.selectedClassGroupId, 10);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
    },
    set: (nextValue) => {
        const parsed = Number.parseInt(nextValue, 10);
        emit('update:selectedClassGroupId', Number.isFinite(parsed) && parsed > 0 ? parsed : null);
    },
});

const modeOptions = computed(() => validModes.map((key) => ({
    key,
    label: modeMetaMap[key].label,
})));

const activeModeMeta = computed(() => modeMetaMap[selectedMode.value] ?? modeMetaMap.global);
const activeScopeLabel = computed(() => {
    if (selectedMode.value === 'class') {
        return String(props.metadata?.class_scope_label || 'Belum Join Kelas');
    }

    return String(props.metadata?.global_scope_label || 'Unassigned Job');
});

const activeItems = computed(() => {
    const source = props.leaderboards && typeof props.leaderboards === 'object'
        ? props.leaderboards[selectedMode.value]
        : null;

    if (Array.isArray(source)) {
        return source.slice(0, 10);
    }

    return Array.isArray(props.items) ? props.items.slice(0, 10) : [];
});

const hasProfileRoute = (player) => Boolean(player?.username);

const formatClassAverage = (value) => {
    const parsed = Number(value);
    const normalized = Number.isFinite(parsed) ? parsed : 0;
    return `${normalized.toFixed(1)}% AVG`;
};

const resolvePlayerScoreLabel = (player) => {
    if (selectedMode.value === 'class') {
        return formatClassAverage(player?.class_average_grade);
    }

    return `${Number(player?.__score ?? 0)} PTS`;
};

const badgeImage = (player) => badgeImageFor(player?.level_badge);

const resolveLevelTitleSymbol = (title) => {
    const normalized = String(title || '').trim().toLowerCase();

    const symbolMap = {
        novice: '◇',
        apprentice: '◈',
        adept: '⬟',
        expert: '★',
        master: '♛',
        legend: '✦',
    };

    return symbolMap[normalized] || '✦';
};
</script>

<template>
    <section class="dashboard-section-shell">
        <div class="dashboard-section-header">
            <div>
                <p class="dashboard-section-header__eyebrow text-cyan-300/80">Leaderboard</p>
                <h2 class="dashboard-section-header__title text-cyan-300">{{ activeModeMeta.title }}</h2>
                <p class="mt-2 text-[7px] uppercase tracking-[0.18em] text-slate-400">{{ activeScopeLabel }}</p>
            </div>
            <span class="rounded-full border border-cyan-400/20 bg-cyan-400/10 px-3 py-2 text-[8px] uppercase text-cyan-100">
                Ranking Live
            </span>
        </div>

        <div class="mb-4 flex flex-wrap gap-2 border border-slate-800 bg-[#0d1117] p-2">
            <button
                v-for="option in modeOptions"
                :key="option.key"
                type="button"
                class="rounded border px-3 py-2 text-[8px] uppercase transition-all"
                :class="selectedMode === option.key
                    ? 'border-cyan-300 bg-cyan-500/20 text-cyan-100 shadow-[0_0_14px_rgba(34,211,238,0.35)]'
                    : 'border-slate-700 bg-slate-900/60 text-slate-300 hover:border-cyan-500/50 hover:text-cyan-200'"
                @click="selectedMode = option.key"
            >
                {{ option.label }}
            </button>
        </div>

        <div v-if="selectedMode === 'class'" class="leaderboard-class-picker mb-4 flex flex-wrap items-center gap-2 border border-slate-800 bg-[#0d1117] p-2">
            <label class="text-[8px] uppercase tracking-[0.16em] text-slate-400">
                Pilih Kelas
            </label>

            <select
                v-model.number="normalizedSelectedClassGroupId"
                class="leaderboard-class-select min-w-0 border border-slate-700 bg-slate-900 px-3 py-2 text-[8px] uppercase text-cyan-100 outline-none transition-all focus:border-cyan-400 sm:min-w-[180px]"
                :disabled="props.classOptions.length === 0 || classLoading"
            >
                <option
                    v-if="props.classOptions.length === 0"
                    :value="null"
                >
                    Belum Join Kelas
                </option>
                <option
                    v-for="group in props.classOptions"
                    :key="group.id"
                    :value="group.id"
                >
                    {{ group.name }}
                </option>
            </select>

            <span v-if="classLoading" class="text-[7px] uppercase tracking-[0.14em] text-cyan-300/80">
                Memuat leaderboard...
            </span>
        </div>

        <div v-if="activeItems.length > 0" class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)]">
            <article class="leaderboard-champion-card min-w-0 overflow-hidden border border-cyan-400/20 bg-[#0d1117] p-5 shadow-[0_0_30px_rgba(34,211,238,0.1)]">
                <p class="leaderboard-rank-title text-[7px] uppercase tracking-[0.24em] text-cyan-300/70">{{ activeModeMeta.rankTitle }} {{ selectedMode === 'class' ? activeScopeLabel : '' }}</p>
                <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center">
                    <div class="relative">
                        <div class="absolute -left-2 -top-2 rounded-full border border-yellow-500/40 bg-yellow-500/10 px-2 py-1 text-[7px] uppercase text-yellow-300">
                            Champion
                        </div>
                        <div class="h-20 w-20 overflow-hidden rounded-[20px] border-2 border-cyan-300/40 bg-slate-800">
                            <img v-if="activeItems[0]?.profile_photo" :src="'/storage/' + activeItems[0].profile_photo" loading="lazy" decoding="async" class="h-full w-full object-cover">
                            <img v-else :src="activeItems[0].__dicebear_src" loading="lazy" decoding="async" class="h-full w-full">
                        </div>
                    </div>
                    <div class="min-w-0 flex-1 overflow-hidden">
                        <h3 class="leaderboard-champion-name text-[12px] uppercase text-white">{{ activeItems[0].username || activeItems[0].name }}</h3>
                        <p class="mt-2 text-[8px] uppercase text-slate-400">{{ activeItems[0].role || 'Adventurer' }}</p>
                        <div class="mt-4 flex flex-wrap items-center gap-2 text-[8px] uppercase">
                            <span class="flex items-center gap-2 rounded-full border border-cyan-400/20 bg-cyan-400/10 px-2 py-1 text-cyan-100">
                                <img v-if="badgeImage(activeItems[0])" :src="badgeImage(activeItems[0])" alt="" class="leaderboard-level-emblem leaderboard-level-emblem--lg">
                                LVL {{ activeItems[0].level || 1 }} — {{ activeItems[0].level_title || 'Novice' }}
                            </span>
                            <span class="rounded-full border border-emerald-400/20 bg-emerald-400/10 px-2 py-1 text-emerald-100">{{ resolvePlayerScoreLabel(activeItems[0]) }}</span>
                        </div>
                    </div>
                </div>
            </article>

            <div class="space-y-3">
                <component
                    v-for="(player, index) in activeItems"
                    :key="player.id"
                    :is="hasProfileRoute(player) ? Link : 'div'"
                    :href="hasProfileRoute(player) ? route('profiles.show', { user: player.username }) : undefined"
                    class="leaderboard-row grid grid-cols-[2.5rem_2.75rem_minmax(0,1fr)] items-center gap-3 overflow-hidden border border-slate-800 bg-[#0d1117] p-3 transition-all"
                    :class="hasProfileRoute(player) ? 'hover:border-cyan-500/60' : 'opacity-90'"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-cyan-400/20 bg-cyan-400/10 text-[9px] uppercase text-cyan-100">
                        #{{ index + 1 }}
                    </div>

                    <div class="h-11 w-11 shrink-0 overflow-hidden rounded-[14px] border border-slate-700 bg-slate-800">
                        <img v-if="player.profile_photo" :src="'/storage/' + player.profile_photo" loading="lazy" decoding="async" class="h-full w-full object-cover">
                        <img v-else :src="player.__dicebear_src" loading="lazy" decoding="async" class="h-full w-full">
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="leaderboard-row-top grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-2">
                            <span class="leaderboard-player-name min-w-0 text-[9px] uppercase text-white">{{ player.username || player.name }}</span>
                            <span class="flex items-center gap-1.5 text-[8px] uppercase text-cyan-300" :title="`LVL ${player.level || 1} - ${player.level_title || 'Novice'}`">
                                <span>LVL {{ player.level || 1 }}</span>
                                <img v-if="badgeImage(player)" :src="badgeImage(player)" alt="" class="leaderboard-level-emblem">
                                <span v-else>{{ resolveLevelTitleSymbol(player.level_title) }}</span>
                            </span>
                        </div>
                        <div class="leaderboard-row-bottom mt-2 flex min-w-0 items-center justify-between gap-2 text-[7px] uppercase text-slate-500">
                            <span>{{ resolvePlayerScoreLabel(player) }}</span>
                            <span>{{ hasProfileRoute(player) ? 'Visit >' : 'Unavailable' }}</span>
                        </div>
                    </div>
                </component>
            </div>
        </div>

        <div v-else class="dashboard-empty-state">
            <div class="dashboard-empty-state__icon">#</div>
            <h3 class="dashboard-empty-state__title text-cyan-300">No Players Found</h3>
            <p class="dashboard-empty-state__copy">{{ activeModeMeta.emptyCopy }}</p>
        </div>
    </section>
</template>

<style scoped>
.dashboard-section-shell {
    @apply border-2 border-[#3d415f] bg-[#1a1c2c] p-5 shadow-[0_18px_50px_rgba(2,8,16,0.46)];
}

.dashboard-section-header {
    @apply mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-slate-700 pb-4;
}

.dashboard-section-header__eyebrow {
    @apply text-[7px] uppercase tracking-[0.24em];
}

.dashboard-section-header__title {
    @apply text-[10px] uppercase tracking-widest sm:text-xs;
}

.dashboard-empty-state {
    @apply flex min-h-[260px] flex-col items-center justify-center border-2 border-dashed border-slate-800 p-6 text-center;
}

.dashboard-empty-state__icon {
    @apply mb-4 text-4xl italic text-slate-600;
}

.dashboard-empty-state__title {
    @apply mb-2 text-[12px] font-bold uppercase tracking-[0.2em];
}

.dashboard-empty-state__copy {
    @apply max-w-[280px] text-[9px] uppercase leading-relaxed text-slate-500;
}

.leaderboard-class-picker {
    min-width: 0;
}

.leaderboard-class-select {
    width: 100%;
    max-width: 100%;
}

.leaderboard-rank-title {
    max-width: 100%;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.leaderboard-champion-name,
.leaderboard-player-name {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.leaderboard-row {
    min-width: 0;
}

.leaderboard-row-top span:last-child {
    max-width: 48%;
    text-align: right;
    line-height: 1.2;
    overflow-wrap: anywhere;
    min-width: 0;
}

.leaderboard-row-bottom span:first-child {
    flex-shrink: 0;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.leaderboard-row-bottom span:last-child {
    min-width: 0;
    text-align: right;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.leaderboard-level-emblem {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    object-fit: contain;
    image-rendering: pixelated;
}

.leaderboard-level-emblem--lg {
    width: 16px;
    height: 16px;
}

@media (max-width: 420px) {
    .dashboard-section-shell {
        padding: 1rem;
    }

    .leaderboard-champion-card {
        padding: 1rem;
    }

    .leaderboard-row {
        grid-template-columns: 2.25rem 2.5rem minmax(0, 1fr);
        gap: 0.5rem;
        padding: 0.75rem;
    }

    .leaderboard-row-top {
        grid-template-columns: minmax(0, 1fr) max-content;
    }

    .leaderboard-row-top span:last-child {
        max-width: 3.75rem;
    }

    .leaderboard-row-bottom {
        display: grid;
        grid-template-columns: minmax(0, 1fr) max-content;
    }
}

@media (min-width: 640px) {
    .leaderboard-row-top span:last-child {
        max-width: none;
    }
}
</style>
