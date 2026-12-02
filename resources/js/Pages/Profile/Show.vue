<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PublicProfileLayout from '@/Layouts/PublicProfileLayout.vue';
import CreationCard from '@/Components/Creations/CreationCard.vue';
import ConfigSkinRenderer from '@/Components/ProfileSkins/ConfigSkinRenderer.vue';
import LevelEmblem from '@/Components/LevelEmblem.vue';
import { badgeImageFor } from '@/Utils/levelBadge';
import { toast } from '@/Utils/Alert';

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    averageGrade: {
        type: Number,
        default: 0,
    },
    totalCompleted: {
        type: Number,
        default: 0,
    },
    classAverages: {
        type: Array,
        default: () => [],
    },
    creations: {
        type: Array,
        default: () => [],
    },
    creationStats: {
        type: Object,
        default: () => ({
            total_public: 0,
            total_appreciations_received: 0,
        }),
    },
    activeSkin: {
        type: Object,
        default: null,
    },
});

const skinTemplate = computed(() => String(props.activeSkin?.template_key || 'default'));
const skinRendererType = computed(() => {
    if (props.activeSkin?.renderer_type) {
        return String(props.activeSkin.renderer_type);
    }

    return props.activeSkin?.project_entry_path ? 'project_static' : 'vue_template';
});
const usesConfigSkinLayout = computed(() => skinRendererType.value === 'config');
const usesCustomSkinLayout = computed(() => skinRendererType.value === 'vue_template' && ['asset_showcase', 'arcade_cabinet', 'void_phantom'].includes(skinTemplate.value));
const assetUrl = (path) => path ? `/storage/${path}` : '';
const withCacheVersion = (url, version) => {
    if (!url || !version) return url;
    return `${url}${url.includes('?') ? '&' : '?'}v=${encodeURIComponent(version)}`;
};
const projectFrame = ref(null);
const projectPostTimers = ref([]);
const usesProjectSkinLayout = computed(() => skinRendererType.value === 'project_static' && Boolean(props.activeSkin?.project_entry_path));
const usesDefaultProfileLayout = computed(() => !usesProjectSkinLayout.value && !usesConfigSkinLayout.value && !usesCustomSkinLayout.value);
const projectSkinUrl = computed(() => withCacheVersion(assetUrl(props.activeSkin?.project_entry_path), props.activeSkin?.updated_at || props.activeSkin?.id));
const profilePhotoUrl = computed(() => {
    if (props.user?.profile_photo) {
        return `/storage/${props.user.profile_photo}`;
    }

    return `https://api.dicebear.com/7.x/pixel-art/svg?seed=${props.user?.username || props.user?.name || 'guild-member'}`;
});
const activeSkinName = computed(() => props.activeSkin?.name || 'Default Profile');
const assetSkinStyle = computed(() => {
    const skin = props.activeSkin || {};
    const backgroundImage = assetUrl(skin.background_image_path);

    return {
        '--skin-gradient': skin.hero_gradient || 'linear-gradient(135deg, #070b11 0%, #131827 100%)',
        '--skin-accent': skin.accent_color || '#4ed4d4',
        '--skin-border': skin.border_color || '#3d415f',
        '--skin-glow': skin.glow_color || 'rgba(78,212,212,0.28)',
        '--skin-stat-bg': skin.stat_panel_bg || '#141b29',
        '--skin-text': skin.text_primary || '#4ed4d4',
        '--skin-bg-image': backgroundImage ? `url('${backgroundImage}')` : 'none',
        '--skin-panel-image': skin.panel_image_path ? `url('${assetUrl(skin.panel_image_path)}')` : 'none',
        '--skin-decoration-image': skin.decoration_image_path ? `url('${assetUrl(skin.decoration_image_path)}')` : 'none',
    };
});
const statCards = computed(() => [
    { label: 'Grade AVG', value: `${props.averageGrade || 0}%`, hint: 'Quest Score' },
    { label: 'Quest Clear', value: props.totalCompleted || 0, hint: 'Finished Logs' },
    { label: 'Creation', value: creationCount.value, hint: 'Public Works' },
    { label: 'Respect', value: appreciationCount.value, hint: 'Appreciations' },
]);
const profileStats = computed(() => ({
    averageGrade: props.averageGrade || 0,
    totalCompleted: props.totalCompleted || 0,
    creationCount: creationCount.value,
    appreciationCount: appreciationCount.value,
}));
const projectProfilePayload = computed(() => ({
    type: 'dooptech:profile-skin-data',
    user: props.user,
    badge: props.user?.level_progress?.badge || null,
    badgeImage: badgeImageFor(props.user?.level_progress?.badge),
    activeSkin: props.activeSkin,
    stats: profileStats.value,
    classAverages: props.classAverages,
    creations: creationItems.value,
    urls: {
        profilePhoto: profilePhotoUrl.value,
        hallOfCreations: route('hall.creations.index'),
        lobby: route('lobby'),
    },
}));

const toProjectSkinMessagePayload = () => JSON.parse(JSON.stringify(projectProfilePayload.value));

const togglingId = ref(0);
const creationItems = ref(Array.isArray(props.creations) ? props.creations : []);

const relativeRoute = (name, params = {}) => route(name, params, false);

const userExp = computed(() => Number(props.user?.exp ?? 0));
const userGold = computed(() => Number(props.user?.gold ?? 0));
const userLvl = computed(() => Number(props.user?.lvl ?? 1));
const levelProgress = computed(() => props.user?.level_progress || {});
const userLevelTitle = computed(() => levelProgress.value?.title || 'Novice');
const userBadge = computed(() => levelProgress.value?.badge || null);
const userExpProgress = computed(() => Number(levelProgress.value?.progress_percent ?? 0));
const userExpInLevel = computed(() => Number(levelProgress.value?.exp_in_level ?? 0));
const userExpNeeded = computed(() => Number(levelProgress.value?.exp_needed ?? 0));
const userIsMaxLevel = computed(() => Boolean(levelProgress.value?.is_max_level));
const creationCount = computed(() => Number(props.creationStats?.total_public ?? creationItems.value.length ?? 0));
const appreciationCount = computed(() => Number(props.creationStats?.total_appreciations_received ?? 0));
const classAverageItems = computed(() => Array.isArray(props.classAverages) ? props.classAverages : []);
const userSkills = computed(() => {
    if (Array.isArray(props.user?.skills)) {
        return props.user.skills.filter(Boolean);
    }

    const rawSkills = String(props.user?.skills || '')
        .split(',')
        .map((skill) => skill.trim())
        .filter(Boolean);

    return rawSkills;
});

const roleLabel = computed(() => String(props.user?.role || 'Adventurer').replaceAll('_', ' ').toUpperCase());

const replaceCreationCard = (creationId, nextCreation) => {
    const targetId = Number(creationId || 0);

    if (!targetId || !nextCreation) {
        return;
    }

    creationItems.value = creationItems.value.map((item) => {
        if (Number(item?.id || 0) !== targetId) {
            return item;
        }

        return {
            ...item,
            ...nextCreation,
        };
    });
};

const refreshCreationCard = async (creationId) => {
    const response = await window.axios.get(relativeRoute('api.hall.show', { creation: creationId }));
    const nextCreation = response.data?.data || null;

    if (nextCreation) {
        replaceCreationCard(creationId, nextCreation);
    }
};

const getAppreciationErrorMessage = (error) => {
    const status = Number(error?.response?.status || 0);
    const serverMessage = String(error?.response?.data?.message || '').trim();

    if (status === 401) {
        return 'Session expired. Please log in again.';
    }

    if (status === 419) {
        return 'Session mismatch detected. Reload the page and try again.';
    }

    if (serverMessage !== '') {
        return serverMessage;
    }

    return 'Unable to update appreciation.';
};

const openDetail = (creation) => {
    router.visit(relativeRoute('hall.creations.show', { creation: creation.slug || creation.id }));
};

const openInsight = (creation) => {
    openDetail(creation);
};

const toggleAppreciation = async (creation) => {
    if (!creation?.id || togglingId.value === Number(creation.id)) {
        return;
    }

    togglingId.value = Number(creation.id);

    try {
        if (creation.is_appreciated) {
            const response = await window.axios.delete(relativeRoute('api.creations.appreciate.destroy', { creation: creation.id }));
            creation.is_appreciated = false;
            creation.appreciations_count = Number(response.data?.appreciations_count || creation.appreciations_count || 0);
        } else {
            const response = await window.axios.post(relativeRoute('api.creations.appreciate.store', { creation: creation.id }));
            creation.is_appreciated = true;
            creation.appreciations_count = Number(response.data?.appreciations_count || creation.appreciations_count || 0);
        }

        await refreshCreationCard(creation.id);
    } catch (error) {
        console.error('profile creation appreciation failed', {
            status: error?.response?.status,
            message: error?.response?.data?.message,
            url: error?.config?.url,
            method: error?.config?.method,
        });
        toast.error('ACTION_FAILED', getAppreciationErrorMessage(error));
    } finally {
        togglingId.value = 0;
    }
};

const postProjectSkinData = () => {
    const target = projectFrame.value?.contentWindow;
    if (!target) {
        return;
    }

    target.postMessage(toProjectSkinMessagePayload(), '*');
};

const clearProjectSkinPostTimers = () => {
    projectPostTimers.value.forEach((timer) => window.clearTimeout(timer));
    projectPostTimers.value = [];
};

const queueProjectSkinData = () => {
    clearProjectSkinPostTimers();

    [0, 120, 350, 750, 1500].forEach((delay) => {
        const timer = window.setTimeout(postProjectSkinData, delay);
        projectPostTimers.value.push(timer);
    });
};

const handleProjectSkinMessage = (event) => {
    const payload = event.data || {};
    if (payload.type !== 'dooptech:profile-skin-ready') {
        return;
    }

    postProjectSkinData();
};

watch(projectProfilePayload, () => {
    if (usesProjectSkinLayout.value) {
        queueProjectSkinData();
    }
});

onMounted(() => {
    window.addEventListener('message', handleProjectSkinMessage);
});

onBeforeUnmount(() => {
    clearProjectSkinPostTimers();
    window.removeEventListener('message', handleProjectSkinMessage);
});
</script>

<template>
    <PublicProfileLayout :full-bleed="usesProjectSkinLayout" :hide-footer="usesProjectSkinLayout" :light-surface="usesDefaultProfileLayout">
        <Head :title="`${user.username || user.name} | Profile`" />

        <div v-if="usesProjectSkinLayout" class="project-skin-shell">
            <iframe
                ref="projectFrame"
                :src="projectSkinUrl"
                :title="`${activeSkinName} profile skin`"
                class="project-skin-frame"
                sandbox="allow-scripts allow-popups allow-forms allow-top-navigation-by-user-activation"
                @load="queueProjectSkinData"
            />
        </div>

        <ConfigSkinRenderer
            v-else-if="usesConfigSkinLayout"
            :user="user"
            :active-skin="activeSkin"
            :stats="profileStats"
            :class-averages="classAverages"
            :creations="creationItems"
            :profile-photo-url="profilePhotoUrl"
            :hall-of-creations-url="route('hall.creations.index')"
        />

        <div
            v-else-if="usesCustomSkinLayout"
            class="profile-skin-stage font-['Press_Start_2P'] text-[10px]"
            :class="`profile-skin-stage--${skinTemplate}`"
            :style="assetSkinStyle"
        >
            <section class="skin-hero-shell">
                <div class="skin-bg" />
                <div class="skin-decoration" />

                <div class="skin-hero-grid">
                    <div class="skin-avatar-zone">
                        <div class="skin-avatar-frame">
                            <img
                                :src="profilePhotoUrl"
                                :alt="user.username || user.name"
                                class="skin-avatar-image"
                            >
                            <img
                                v-if="activeSkin?.avatar_frame_image_path"
                                :src="assetUrl(activeSkin.avatar_frame_image_path)"
                                :alt="`${activeSkinName} avatar frame`"
                                class="skin-avatar-frame-asset"
                            >
                        </div>
                        <p class="skin-equipped-label">{{ activeSkinName }}</p>
                    </div>

                    <div class="skin-identity-zone">
                        <p class="skin-kicker">{{ skinTemplate === 'arcade_cabinet' ? 'PLAYER SELECT' : 'PUBLIC HERO CARD' }}</p>
                        <h1 class="skin-title">{{ user.username || user.name }}</h1>
                        <div class="skin-tags">
                            <span>{{ roleLabel }}</span>
                            <span v-if="user.location">{{ user.location }}</span>
                            <span v-if="user.experience">{{ user.experience }}</span>
                        </div>
                        <p class="skin-bio">
                            {{ user.bio || 'Profil publik adventurer ini sedang memakai cosmetic skin khusus dari shop.' }}
                        </p>

                        <div class="skin-level-row">
                            <div class="skin-level-progress">
                                <div class="skin-progress">
                                    <div class="skin-progress__bar" :style="{ width: `${userExpProgress}%` }" />
                                </div>
                                <div class="skin-progress-caption">
                                    <span>LVL {{ userLvl }} / {{ userLevelTitle }}</span>
                                    <span v-if="!userIsMaxLevel">EXP {{ userExpInLevel }} / {{ userExpNeeded }}</span>
                                    <span v-else>MAX LEVEL</span>
                                    <span>{{ userGold }} G</span>
                                </div>
                            </div>

                            <LevelEmblem v-if="userBadge" :badge="userBadge" :size="64" class="skin-level-emblem" />
                        </div>
                    </div>
                </div>
            </section>

            <section class="skin-stat-grid">
                <article
                    v-for="stat in statCards"
                    :key="stat.label"
                    class="skin-stat-card"
                >
                    <p>{{ stat.label }}</p>
                    <strong>{{ stat.value }}</strong>
                    <span>{{ stat.hint }}</span>
                </article>
            </section>

            <section class="skin-content-grid">
                <div class="skin-main-panel">
                    <div class="skin-section-heading">
                        <div>
                            <p>{{ skinTemplate === 'arcade_cabinet' ? 'INSERT COIN TO VIEW' : 'SHOWCASE FEED' }}</p>
                            <h2>Creator Artifacts</h2>
                        </div>
                        <Link :href="route('hall.creations.index')" class="skin-action-link">Hall</Link>
                    </div>

                    <div v-if="creationItems.length > 0" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <CreationCard
                            v-for="creation in creationItems"
                            :key="creation.id"
                            :creation="creation"
                            :busy="togglingId === Number(creation.id)"
                            @open="openDetail"
                            @appreciate="toggleAppreciation"
                            @insight="openInsight"
                        />
                    </div>
                    <div v-else class="skin-empty">
                        <p>No public creations yet</p>
                        <span>Profil ini belum menampilkan creation publik di Hall of Creations.</span>
                    </div>
                </div>

                <aside class="skin-side-panel">
                    <div class="skin-section-heading skin-section-heading--compact">
                        <div>
                            <p>JOB MODULE</p>
                            <h2>{{ user.job_name || 'Unassigned Job' }}</h2>
                        </div>
                    </div>
                    <div class="skin-job-asset">
                        <img
                            v-if="user.job_emblem_path"
                            :src="`/storage/${user.job_emblem_path}`"
                            :alt="`${user.job_name} emblem`"
                        >
                        <img v-else src="/images/logo.png" alt="default job">
                    </div>

                    <div class="skin-note-list">
                        <div v-if="user.name">
                            <span>Display</span>
                            <p>{{ user.name }}</p>
                        </div>
                        <div v-if="userSkills.length > 0">
                            <span>Skills</span>
                            <p>{{ userSkills.join(' / ') }}</p>
                        </div>
                        <div v-if="classAverageItems.length > 0">
                            <span>Class Data</span>
                            <p>{{ classAverageItems.length }} grade channel</p>
                        </div>
                        <div>
                            <span>Skin Template</span>
                            <p>{{ skinTemplate }}</p>
                        </div>
                    </div>
                </aside>
            </section>
        </div>

        <div v-else class="portfolio-page">
            <section class="portfolio-hero">
                <div class="portfolio-hero__topline">
                    <p class="portfolio-eyebrow">Public Adventurer File</p>
                    <span class="portfolio-tag">ID // {{ user.id }}</span>
                </div>

                <div class="portfolio-hero__grid">
                    <div class="portfolio-avatar-zone">
                        <div class="portfolio-avatar">
                            <img
                                v-if="user.profile_photo"
                                :src="`/storage/${user.profile_photo}`"
                                :alt="user.username || user.name"
                            >
                            <img
                                v-else
                                :src="`https://api.dicebear.com/7.x/pixel-art/svg?seed=${user.username || user.name || 'guild-member'}`"
                                :alt="user.username || user.name"
                            >
                        </div>
                        <span class="portfolio-avatar-label">{{ userLevelTitle }}</span>
                    </div>

                    <div class="portfolio-identity">
                        <p class="portfolio-kicker">Visited Adventurer</p>
                        <h1 class="portfolio-name">{{ user.username || user.name }}</h1>

                        <div class="portfolio-chips">
                            <span class="portfolio-chip portfolio-chip--role">{{ roleLabel }}</span>
                            <span v-if="user.location" class="portfolio-chip">{{ user.location }}</span>
                            <span v-if="user.experience" class="portfolio-chip">{{ user.experience }}</span>
                        </div>

                        <p class="portfolio-bio">
                            {{ user.bio || 'Adventurer profile connected to the Hall of Creations. Explore their best public artifacts and current job path.' }}
                        </p>

                        <div class="portfolio-actions">
                            <Link :href="route('hall.creations.index')" class="portfolio-btn portfolio-btn--primary">
                                Hall of Creations
                            </Link>
                            <Link :href="route('lobby')" class="portfolio-btn portfolio-btn--ghost">
                                Leaderboard
                            </Link>
                        </div>
                    </div>
                </div>

                <div class="portfolio-level">
                    <div class="portfolio-level__progress">
                        <div class="portfolio-progress">
                            <div class="portfolio-progress__bar" :style="{ width: `${userExpProgress}%` }" />
                        </div>

                        <div class="portfolio-progress__caption">
                            <span>LVL {{ userLvl }} — {{ userLevelTitle }}</span>
                            <span v-if="!userIsMaxLevel">EXP {{ userExpInLevel }} / {{ userExpNeeded }}</span>
                            <span v-else>MAX LEVEL</span>
                            <span>{{ userGold }} G</span>
                        </div>
                    </div>

                    <LevelEmblem v-if="userBadge" :badge="userBadge" :size="64" variant="light" class="portfolio-level__emblem" />
                </div>
            </section>

            <section class="portfolio-stats" aria-label="Profile statistics">
                <article class="portfolio-stat">
                    <p class="portfolio-stat__label">Overall Grade AVG</p>
                    <div class="portfolio-stat__row">
                        <span class="portfolio-stat__value portfolio-stat__value--emerald">{{ averageGrade || 0 }}%</span>
                        <span class="portfolio-stat__hint">Quest Score</span>
                    </div>
                </article>

                <article class="portfolio-stat">
                    <p class="portfolio-stat__label">Quests Completed</p>
                    <div class="portfolio-stat__row">
                        <span class="portfolio-stat__value portfolio-stat__value--teal">{{ totalCompleted || 0 }}</span>
                        <span class="portfolio-stat__hint">Finished Logs</span>
                    </div>
                </article>

                <article class="portfolio-stat">
                    <p class="portfolio-stat__label">Public Creations</p>
                    <div class="portfolio-stat__row">
                        <span class="portfolio-stat__value portfolio-stat__value--amber">{{ creationCount }}</span>
                        <span class="portfolio-stat__hint">Visible Works</span>
                    </div>
                </article>

                <article class="portfolio-stat">
                    <p class="portfolio-stat__label">Appreciations</p>
                    <div class="portfolio-stat__row">
                        <span class="portfolio-stat__value portfolio-stat__value--rose">{{ appreciationCount }}</span>
                        <span class="portfolio-stat__hint">From Hall</span>
                    </div>
                </article>
            </section>

            <section class="portfolio-panel">
                <header class="portfolio-panel__head">
                    <div>
                        <p class="portfolio-panel__eyebrow">Academic Log</p>
                        <h2 class="portfolio-panel__title">Average Grade Per Class</h2>
                    </div>
                    <span class="portfolio-panel__meta">Per-class breakdown</span>
                </header>

                <div v-if="classAverageItems.length > 0" class="portfolio-class-grid">
                    <article
                        v-for="classItem in classAverageItems"
                        :key="`${classItem.study_group_id ?? 'general'}-${classItem.class_name}`"
                        class="portfolio-class-card"
                    >
                        <p class="portfolio-class-card__name">
                            {{ classItem.class_name }}
                            <span v-if="classItem.weighted" class="portfolio-pill portfolio-pill--emerald">Nilai kelompok</span>
                        </p>
                        <div class="portfolio-class-card__score">
                            <span class="portfolio-class-card__value">{{ classItem.average_grade ?? 0 }}%</span>
                            <span class="portfolio-class-card__meta">{{ classItem.total_quests ?? 0 }} Quest</span>
                        </div>
                        <p class="portfolio-class-card__meta">
                            Completed {{ classItem.completed_quests ?? 0 }} / {{ classItem.total_quests ?? 0 }}
                        </p>
                        <div v-if="classItem.weighted" class="portfolio-class-card__groups">
                            <p class="portfolio-class-card__groups-title">Rincian kelompok</p>
                            <div
                                v-for="groupRow in classItem.groups"
                                :key="groupRow.group_id ?? 'ungrouped'"
                                class="portfolio-class-card__group-row"
                            >
                                <span>
                                    {{ groupRow.name }}
                                    <span class="portfolio-muted">· {{ groupRow.weight_percent }}% · {{ groupRow.completed_count }}/{{ groupRow.quest_count }}</span>
                                </span>
                                <span :class="groupRow.is_ungrouped ? 'portfolio-muted' : 'portfolio-score'">{{ groupRow.score }}</span>
                            </div>
                        </div>
                    </article>
                </div>

                <p v-else class="portfolio-empty-copy">
                    Belum ada data quest per kelas.
                </p>
            </section>

            <section class="portfolio-content">
                <div class="portfolio-content__main">
                    <section class="portfolio-panel portfolio-panel--showcase">
                        <header class="portfolio-panel__head">
                            <div>
                                <p class="portfolio-panel__eyebrow">Best Visit Scenario</p>
                                <h2 class="portfolio-panel__title">Creator Showcase</h2>
                            </div>
                            <span class="portfolio-panel__meta">Public artifacts from this profile</span>
                        </header>

                        <div v-if="creationItems.length > 0" class="portfolio-creation-grid">
                            <CreationCard
                                v-for="creation in creationItems"
                                :key="creation.id"
                                :creation="creation"
                                :busy="togglingId === Number(creation.id)"
                                variant="light"
                                @open="openDetail"
                                @appreciate="toggleAppreciation"
                                @insight="openInsight"
                            />
                        </div>

                        <div v-else class="portfolio-empty">
                            <p class="portfolio-empty__title">No public creations yet</p>
                            <p class="portfolio-empty__copy">
                                Profil ini belum menampilkan creation publik di Hall of Creations.
                            </p>
                        </div>
                    </section>
                </div>

                <aside class="portfolio-content__side">
                    <section class="portfolio-panel">
                        <h3 class="portfolio-side-title">Job Module</h3>

                        <div class="portfolio-job-art">
                            <img
                                v-if="user.job_emblem_path"
                                :src="`/storage/${user.job_emblem_path}`"
                                :alt="`${user.job_name} emblem`"
                            >
                            <img
                                v-else
                                src="/images/logo.png"
                                alt="default job"
                            >
                        </div>

                        <div class="portfolio-job-meta">
                            <p class="portfolio-meta-label">Current Path</p>
                            <p class="portfolio-job-name">{{ user.job_name || 'Unassigned Job' }}</p>
                        </div>
                    </section>

                    <section class="portfolio-panel">
                        <h3 class="portfolio-side-title">Profile Notes</h3>

                        <div class="portfolio-notes">
                            <div>
                                <p class="portfolio-meta-label">Display Name</p>
                                <p class="portfolio-note-value">{{ user.name || user.username }}</p>
                            </div>

                            <div v-if="user.location">
                                <p class="portfolio-meta-label">Location</p>
                                <p class="portfolio-note-value">{{ user.location }}</p>
                            </div>

                            <div v-if="user.experience">
                                <p class="portfolio-meta-label">Experience</p>
                                <p class="portfolio-note-value">{{ user.experience }}</p>
                            </div>

                            <div v-if="userSkills.length > 0">
                                <p class="portfolio-meta-label">Skills</p>
                                <div class="portfolio-skills">
                                    <span v-for="skill in userSkills" :key="skill" class="portfolio-skill">
                                        {{ skill }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="user.bio">
                                <p class="portfolio-meta-label">Bio</p>
                                <p class="portfolio-note-value portfolio-note-value--bio">{{ user.bio }}</p>
                            </div>

                            <p v-if="!user.bio && !user.location && !user.experience && userSkills.length === 0" class="portfolio-empty-copy">
                                Belum ada skill publik yang dibagikan di profil ini.
                            </p>
                        </div>
                    </section>
                </aside>
            </section>
        </div>
    </PublicProfileLayout>
</template>

<style scoped>
.project-skin-shell {
    flex: 1 1 auto;
    min-height: 0;
    width: 100%;
    overflow: hidden;
    background: #05070b;
}

.project-skin-frame {
    display: block;
    height: 100%;
    min-height: 0;
    width: 100%;
    border: 0;
    background: #05070b;
}

.profile-skin-stage {
    position: relative;
    isolation: isolate;
    min-height: calc(100vh - 180px);
    color: var(--skin-text, #4ed4d4);
}

.skin-hero-shell,
.skin-main-panel,
.skin-side-panel,
.skin-stat-card {
    position: relative;
    overflow: hidden;
    border: 2px solid var(--skin-border, #3d415f);
    background-color: color-mix(in srgb, var(--skin-stat-bg, #141b29) 88%, black);
}

.skin-hero-shell {
    min-height: 430px;
    padding: clamp(1rem, 4vw, 3rem);
}

.skin-bg {
    position: absolute;
    inset: 0;
    background-image: linear-gradient(90deg, rgba(0, 0, 0, 0.74), rgba(0, 0, 0, 0.22)), var(--skin-bg-image), var(--skin-gradient);
    background-position: center;
    background-size: cover;
}

.skin-decoration {
    position: absolute;
    inset: 0;
    background-image: var(--skin-decoration-image);
    background-position: right bottom;
    background-repeat: no-repeat;
    background-size: min(42vw, 420px);
    opacity: 0.9;
    pointer-events: none;
}

.skin-hero-grid {
    position: relative;
    z-index: 1;
    display: grid;
    grid-template-columns: minmax(180px, 280px) minmax(0, 1fr);
    gap: clamp(1rem, 4vw, 3rem);
    align-items: end;
    min-height: 350px;
}

.skin-avatar-zone {
    display: grid;
    gap: 0.9rem;
    justify-items: center;
}

.skin-avatar-frame {
    position: relative;
    width: min(56vw, 230px);
    aspect-ratio: 1;
    border: 3px solid var(--skin-accent, #4ed4d4);
    background: #05070b;
    box-shadow: 0 0 28px var(--skin-glow, rgba(78, 212, 212, 0.35));
}

.skin-avatar-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.skin-avatar-frame-asset {
    position: absolute;
    inset: -14%;
    width: 128%;
    height: 128%;
    object-fit: contain;
    pointer-events: none;
}

.skin-equipped-label,
.skin-kicker,
.skin-progress-caption,
.skin-stat-card p,
.skin-stat-card span,
.skin-section-heading p,
.skin-note-list span {
    text-transform: uppercase;
}

.skin-equipped-label {
    max-width: 100%;
    border: 1px solid var(--skin-accent, #4ed4d4);
    background: rgba(0, 0, 0, 0.66);
    padding: 0.6rem 0.8rem;
    text-align: center;
    font-size: 7px;
    overflow-wrap: anywhere;
}

.skin-identity-zone {
    display: grid;
    gap: 1rem;
    max-width: 820px;
}

.skin-kicker {
    color: var(--skin-accent, #4ed4d4);
    font-size: 8px;
    letter-spacing: 0.24em;
}

.skin-title {
    color: #fff;
    font-size: clamp(1.25rem, 5vw, 3.7rem);
    line-height: 1.08;
    overflow-wrap: anywhere;
}

.skin-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    font-size: 7px;
    text-transform: uppercase;
    color: #dbeafe;
}

.skin-tags span {
    border: 1px solid color-mix(in srgb, var(--skin-accent, #4ed4d4) 70%, white);
    background: rgba(0, 0, 0, 0.55);
    padding: 0.45rem 0.65rem;
}

.skin-bio {
    max-width: 72ch;
    color: #d1d5db;
    font-size: 8px;
    line-height: 1.9;
    text-transform: uppercase;
}

.skin-progress {
    height: 18px;
    border: 2px solid var(--skin-border, #3d415f);
    background: rgba(0, 0, 0, 0.7);
    padding: 3px;
}

.skin-progress__bar {
    height: 100%;
    background: var(--skin-accent, #4ed4d4);
    box-shadow: 0 0 18px var(--skin-glow, rgba(78, 212, 212, 0.4));
    transition: width 0.7s ease;
}

.skin-progress-caption {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0.7rem;
    color: #94a3b8;
    font-size: 7px;
}

.skin-level-row {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-top: 1rem;
}

.skin-level-emblem {
    flex-shrink: 0;
}

.skin-level-progress {
    flex: 1;
    min-width: 0;
}

.skin-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.9rem;
    margin-top: 1rem;
}

.skin-stat-card {
    min-height: 120px;
    padding: 1rem;
    background-image: linear-gradient(135deg, rgba(255,255,255,0.04), transparent), var(--skin-panel-image);
    background-position: center;
    background-size: cover;
}

.skin-stat-card p {
    color: #94a3b8;
    font-size: 7px;
}

.skin-stat-card strong {
    display: block;
    margin-top: 1rem;
    color: #fff;
    font-size: clamp(1rem, 3vw, 1.8rem);
    line-height: 1;
}

.skin-stat-card span {
    display: block;
    margin-top: 0.8rem;
    color: var(--skin-accent, #4ed4d4);
    font-size: 7px;
}

.skin-content-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 360px);
    gap: 1rem;
    margin-top: 1rem;
}

.skin-main-panel,
.skin-side-panel {
    padding: 1rem;
    background-image: linear-gradient(180deg, rgba(0,0,0,0.12), rgba(0,0,0,0.42)), var(--skin-panel-image);
    background-position: center;
    background-size: cover;
}

.skin-section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
    border-bottom: 1px solid color-mix(in srgb, var(--skin-border, #3d415f) 75%, transparent);
    padding-bottom: 1rem;
}

.skin-section-heading p {
    color: var(--skin-accent, #4ed4d4);
    font-size: 7px;
    letter-spacing: 0.22em;
}

.skin-section-heading h2 {
    margin-top: 0.45rem;
    color: #fff;
    font-size: 11px;
    text-transform: uppercase;
    overflow-wrap: anywhere;
}

.skin-action-link {
    border: 1px solid var(--skin-accent, #4ed4d4);
    padding: 0.6rem 0.8rem;
    color: var(--skin-accent, #4ed4d4);
    text-transform: uppercase;
}

.skin-empty {
    display: grid;
    min-height: 260px;
    place-content: center;
    border: 1px dashed var(--skin-border, #3d415f);
    text-align: center;
    color: #94a3b8;
}

.skin-empty p {
    color: #fff;
    text-transform: uppercase;
}

.skin-empty span {
    margin-top: 0.8rem;
    max-width: 420px;
    font-size: 8px;
    line-height: 1.8;
    text-transform: uppercase;
}

.skin-job-asset {
    display: grid;
    min-height: 190px;
    place-items: center;
    border: 1px solid var(--skin-border, #3d415f);
    background: rgba(0, 0, 0, 0.44);
}

.skin-job-asset img {
    max-height: 180px;
    width: 100%;
    object-fit: contain;
}

.skin-note-list {
    display: grid;
    gap: 0.8rem;
    margin-top: 1rem;
}

.skin-note-list div {
    border: 1px solid color-mix(in srgb, var(--skin-border, #3d415f) 65%, transparent);
    background: rgba(0, 0, 0, 0.35);
    padding: 0.75rem;
}

.skin-note-list span {
    display: block;
    color: #94a3b8;
    font-size: 7px;
}

.skin-note-list p {
    margin-top: 0.5rem;
    color: #fff;
    font-size: 8px;
    line-height: 1.6;
    overflow-wrap: anywhere;
    text-transform: uppercase;
}

.profile-skin-stage--arcade_cabinet {
    background: #050505;
}

.profile-skin-stage--arcade_cabinet .skin-hero-shell {
    border-width: 8px;
    border-color: #111827;
    border-radius: 18px 18px 42px 42px;
    box-shadow: inset 0 0 0 8px #0f172a, 0 18px 0 #020617;
}

.profile-skin-stage--arcade_cabinet .skin-hero-grid {
    align-items: center;
}

.profile-skin-stage--arcade_cabinet .skin-avatar-frame,
.profile-skin-stage--arcade_cabinet .skin-stat-card,
.profile-skin-stage--arcade_cabinet .skin-main-panel,
.profile-skin-stage--arcade_cabinet .skin-side-panel {
    border-radius: 0;
    box-shadow: 6px 6px 0 rgba(0, 0, 0, 0.75);
}

.profile-skin-stage--void_phantom .skin-hero-shell {
    clip-path: polygon(0 0, 100% 0, 100% 88%, 96% 100%, 0 100%);
}

.profile-skin-stage--void_phantom .skin-avatar-frame {
    transform: rotate(-2deg);
}

.profile-skin-stage--asset_showcase .skin-hero-shell {
    min-height: 520px;
    border: 0;
}

.profile-skin-stage--asset_showcase .skin-hero-grid {
    align-items: center;
}

@media (max-width: 900px) {
    .skin-hero-grid,
    .skin-content-grid {
        grid-template-columns: 1fr;
    }

    .skin-stat-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .skin-stat-grid {
        grid-template-columns: 1fr;
    }
}

.portfolio-page {
    --ink: #122335;
    --ink-soft: #2f4a5f;
    --muted: #5b7386;
    --teal: #087f7f;
    --teal-deep: #075e63;
    --teal-soft: #d9eeea;
    --cream: #fff9ed;
    --paper: #f4edda;
    --line: #cbbfa5;
    display: flex;
    flex-direction: column;
    gap: clamp(1rem, 2.4vw, 1.75rem);
    width: 100%;
    max-width: 82rem;
    margin-inline: auto;
    color: var(--ink);
    font-family: 'Press Start 2P', cursive;
    font-size: 10px;
    line-height: 1.7;
}

.portfolio-hero,
.portfolio-panel,
.portfolio-stat,
.portfolio-class-card {
    position: relative;
    border: 3px solid var(--ink);
    background: var(--cream);
    box-shadow: 6px 6px 0 rgba(18, 35, 53, 0.16);
}

.portfolio-hero {
    overflow: hidden;
    padding: clamp(1rem, 3vw, 1.75rem);
    background:
        linear-gradient(90deg, rgba(8, 127, 127, 0.05) 1px, transparent 1px),
        linear-gradient(0deg, rgba(8, 127, 127, 0.05) 1px, transparent 1px),
        var(--cream);
    background-size: 20px 20px;
}

.portfolio-hero::before {
    content: '';
    position: absolute;
    inset: 0 0 auto;
    height: 6px;
    background: repeating-linear-gradient(90deg, var(--teal) 0 12px, #facc15 12px 24px, #be123c 24px 36px);
    opacity: 0.9;
}

.portfolio-hero__topline {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: clamp(0.9rem, 2.4vw, 1.4rem);
    padding-top: 0.35rem;
}

.portfolio-eyebrow,
.portfolio-kicker,
.portfolio-panel__eyebrow,
.portfolio-stat__label,
.portfolio-meta-label,
.portfolio-panel__meta,
.portfolio-avatar-label,
.portfolio-stat__hint {
    font-size: 7px;
    letter-spacing: 0.2em;
    text-transform: uppercase;
}

.portfolio-eyebrow,
.portfolio-panel__eyebrow {
    color: var(--teal);
}

.portfolio-tag {
    border: 2px solid var(--ink);
    background: #facc15;
    padding: 0.35rem 0.5rem;
    color: var(--ink);
    font-size: 7px;
    line-height: 1.4;
    text-transform: uppercase;
}

.portfolio-hero__grid {
    display: grid;
    grid-template-columns: minmax(0, 160px) minmax(0, 1fr);
    align-items: center;
    gap: clamp(1rem, 3vw, 2rem);
}

.portfolio-avatar-zone {
    display: grid;
    justify-items: center;
    gap: 0.6rem;
}

.portfolio-avatar {
    width: clamp(104px, 16vw, 148px);
    aspect-ratio: 1;
    overflow: hidden;
    border: 4px solid var(--teal);
    background: var(--ink);
    box-shadow: 5px 5px 0 rgba(8, 127, 127, 0.35);
    clip-path: polygon(0 0, calc(100% - 10px) 0, 100% 10px, 100% 100%, 10px 100%, 0 calc(100% - 10px));
}

.portfolio-avatar img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    image-rendering: pixelated;
}

.portfolio-avatar-label {
    border: 2px solid var(--ink);
    background: var(--teal-soft);
    padding: 0.3rem 0.5rem;
    color: var(--teal-deep);
    text-align: center;
    line-height: 1.4;
}

.portfolio-identity {
    min-width: 0;
}

.portfolio-kicker {
    color: var(--teal);
}

.portfolio-name {
    margin-top: 0.4rem;
    color: var(--ink);
    font-size: clamp(1rem, 2.6vw, 1.65rem);
    line-height: 1.45;
    text-transform: uppercase;
    overflow-wrap: anywhere;
}

.portfolio-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
    margin-top: 0.9rem;
}

.portfolio-chip {
    border: 2px solid var(--line);
    background: #fffdf7;
    padding: 0.35rem 0.5rem;
    color: var(--ink-soft);
    font-size: 7px;
    line-height: 1.4;
    text-transform: uppercase;
}

.portfolio-chip--role {
    border-color: var(--teal);
    background: var(--teal-soft);
    color: var(--teal-deep);
}

.portfolio-bio {
    max-width: 72ch;
    margin-top: 0.9rem;
    color: var(--ink-soft);
    font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
    font-size: 0.92rem;
    line-height: 1.65;
}

.portfolio-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-top: 1.1rem;
}

.portfolio-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    padding: 0.6rem 0.9rem;
    border: 2px solid var(--teal-deep);
    background: var(--teal);
    color: #fff;
    font-size: 8px;
    line-height: 1.4;
    text-transform: uppercase;
    box-shadow: inset 0 2px #4ed4d4, 0 4px var(--teal-deep);
    transition: background-color 140ms ease, transform 120ms ease;
}

.portfolio-btn:hover {
    background: #066466;
}

.portfolio-btn:active {
    transform: translateY(2px);
    box-shadow: inset 0 2px #4ed4d4, 0 2px var(--teal-deep);
}

.portfolio-btn--ghost {
    background: #fffdf7;
    color: var(--teal-deep);
    border-color: var(--teal);
    box-shadow: inset 0 -2px #d9eeea, 0 4px #b9d9d4;
}

.portfolio-btn--ghost:hover {
    background: var(--teal-soft);
}

.portfolio-level {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-top: clamp(1rem, 2.5vw, 1.5rem);
    padding-top: clamp(1rem, 2.5vw, 1.4rem);
    border-top: 2px dashed var(--line);
}

.portfolio-level__progress {
    flex: 1;
    min-width: 0;
}

.portfolio-level__emblem {
    flex-shrink: 0;
}

.portfolio-progress {
    height: 18px;
    border: 2px solid var(--ink);
    background: var(--ink);
    padding: 3px;
}

.portfolio-progress__bar {
    height: 100%;
    background: repeating-linear-gradient(90deg, #0aa5a5 0 8px, var(--teal) 8px 10px);
    transition: width 0.7s ease;
}

.portfolio-progress__caption {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.5rem;
    color: var(--muted);
    font-size: 7px;
    line-height: 1.5;
    text-transform: uppercase;
}

.portfolio-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: clamp(0.6rem, 1.6vw, 1rem);
}

.portfolio-stat {
    padding: clamp(0.75rem, 2vw, 1rem);
}

.portfolio-stat__label {
    color: var(--muted);
}

.portfolio-stat__row {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.75rem;
}

.portfolio-stat__value {
    color: var(--ink);
    font-size: clamp(1.1rem, 2.8vw, 1.6rem);
    line-height: 1;
}

.portfolio-stat__value--emerald { color: #047857; }
.portfolio-stat__value--teal { color: #0e7490; }
.portfolio-stat__value--amber { color: #b45309; }
.portfolio-stat__value--rose { color: #be123c; }

.portfolio-stat__hint {
    color: var(--muted);
    font-size: 7px;
    text-align: right;
    line-height: 1.4;
}

.portfolio-panel {
    padding: clamp(1rem, 2.6vw, 1.5rem);
}

.portfolio-panel__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1rem;
    padding-bottom: 0.9rem;
    border-bottom: 2px solid var(--line);
}

.portfolio-panel__title {
    margin-top: 0.45rem;
    color: var(--ink);
    font-size: clamp(0.72rem, 1.6vw, 0.95rem);
    line-height: 1.5;
    text-transform: uppercase;
}

.portfolio-panel__meta {
    color: var(--muted);
    font-size: 7px;
    text-align: right;
}

.portfolio-class-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
}

.portfolio-class-card {
    padding: 0.85rem;
    background: #fffdf7;
    box-shadow: 4px 4px 0 rgba(18, 35, 53, 0.1);
}

.portfolio-class-card__name {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    color: var(--ink);
    font-size: 8px;
    line-height: 1.5;
    text-transform: uppercase;
}

.portfolio-pill {
    border: 1px solid currentColor;
    padding: 0.15rem 0.3rem;
    font-size: 7px;
    line-height: 1.2;
}

.portfolio-pill--emerald {
    color: #047857;
    background: #ecfdf5;
}

.portfolio-class-card__score {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.6rem;
}

.portfolio-class-card__value {
    color: #047857;
    font-size: 0.95rem;
    line-height: 1;
}

.portfolio-class-card__meta {
    color: var(--muted);
    font-size: 7px;
    line-height: 1.5;
    text-transform: uppercase;
}

.portfolio-class-card__groups {
    margin-top: 0.7rem;
    padding-top: 0.6rem;
    border-top: 1px solid var(--line);
}

.portfolio-class-card__groups-title {
    color: var(--teal-deep);
    font-size: 7px;
    text-transform: uppercase;
}

.portfolio-class-card__group-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.35rem;
    color: var(--ink-soft);
    font-size: 7px;
    line-height: 1.5;
}

.portfolio-muted { color: var(--muted); }
.portfolio-score { color: #047857; }

.portfolio-content {
    display: grid;
    grid-template-columns: minmax(0, 3fr) minmax(260px, 1fr);
    gap: clamp(0.75rem, 2vw, 1.25rem);
    align-items: start;
}

.portfolio-content__main,
.portfolio-content__side {
    display: flex;
    flex-direction: column;
    gap: clamp(0.75rem, 2vw, 1.25rem);
    min-width: 0;
}

.portfolio-panel--showcase {
    height: 100%;
}

.portfolio-creation-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.9rem;
}

.portfolio-empty {
    display: flex;
    min-height: 280px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border: 2px dashed var(--line);
    background: #fffdf7;
    padding: 1.5rem;
    text-align: center;
}

.portfolio-empty__title {
    color: var(--ink);
    font-size: 9px;
    text-transform: uppercase;
}

.portfolio-empty__copy,
.portfolio-empty-copy {
    max-width: 34rem;
    margin-top: 0.6rem;
    color: var(--muted);
    font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
    font-size: 0.85rem;
    line-height: 1.6;
}

.portfolio-empty-copy {
    margin-top: 0;
}

.portfolio-side-title {
    margin-bottom: 0.9rem;
    padding-bottom: 0.7rem;
    border-bottom: 2px solid var(--line);
    color: var(--teal-deep);
    font-size: 8px;
    line-height: 1.5;
    text-transform: uppercase;
}

.portfolio-job-art {
    display: grid;
    min-height: 160px;
    place-items: center;
    overflow: hidden;
    border: 2px solid var(--line);
    background: #fffdf7;
}

.portfolio-job-art img {
    width: 100%;
    height: 100%;
    max-height: 180px;
    object-fit: contain;
    image-rendering: pixelated;
}

.portfolio-job-meta {
    margin-top: 0.8rem;
    border: 2px solid var(--line);
    background: #fffdf7;
    padding: 0.7rem;
}

.portfolio-meta-label {
    color: var(--muted);
    font-size: 7px;
    line-height: 1.5;
}

.portfolio-job-name,
.portfolio-note-value {
    margin-top: 0.4rem;
    color: var(--ink);
    font-size: 9px;
    line-height: 1.6;
    text-transform: uppercase;
    overflow-wrap: anywhere;
}

.portfolio-note-value--bio {
    font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
    font-size: 0.88rem;
    line-height: 1.55;
    text-transform: none;
}

.portfolio-notes {
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
}

.portfolio-skills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    margin-top: 0.5rem;
}

.portfolio-skill {
    border: 2px solid #a7d7c9;
    background: #ecfdf5;
    padding: 0.3rem 0.45rem;
    color: #047857;
    font-size: 7px;
    line-height: 1.4;
    text-transform: uppercase;
}

@media (max-width: 1200px) {
    .portfolio-creation-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 1100px) {
    .portfolio-class-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
    .portfolio-content {
        grid-template-columns: minmax(0, 1fr);
    }

    .portfolio-content__side {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: start;
    }
}

@media (max-width: 720px) {
    .portfolio-hero__grid {
        grid-template-columns: minmax(0, 1fr);
        justify-items: start;
    }

    .portfolio-avatar-zone {
        justify-items: start;
    }

    .portfolio-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .portfolio-content__side {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 520px) {
    .portfolio-stats,
    .portfolio-class-grid,
    .portfolio-creation-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .portfolio-level {
        gap: 0.6rem;
    }

    .portfolio-panel__meta {
        text-align: left;
    }
}
</style>
