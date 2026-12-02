<script setup>
import { Link } from '@inertiajs/vue3';
import AssessmentLayout from './AssessmentLayout.vue';

defineProps({
    post: Object,
    summary: Object,
    responses: Object,
    questions: Array,
    scale: Array,
});

const formatDate = (value) => value
    ? new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
    : '-';
const formatScore = (value) => Number(value ?? 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
const toneClass = (tone) => `tone-${tone || 'neutral'}`;
</script>

<template>
    <AssessmentLayout title="Hasil Survei" :subtitle="post.title" breadcrumb="Komunitas & pengguna">
        <template #action>
            <a class="primary" :href="route('redesign.doopnews.results.export', post.slug)">Unduh CSV</a>
            <Link class="secondary" :href="route('redesign.doopnews')">Kembali</Link>
        </template>

        <section class="survey-hero" :class="toneClass(summary.interpretation.tone)">
            <div>
                <p class="survey-hero__kicker">System Usability Scale</p>
                <h2>{{ post.title }}</h2>
                <p class="muted">{{ post.excerpt || 'Hasil agregat respons survei SUS.' }}</p>
                <p v-if="post.version_label" class="survey-hero__version">Versi {{ post.version_label }}</p>
            </div>
            <div class="survey-hero__score">
                <span>Rata-rata skor SUS</span>
                <strong>{{ formatScore(summary.average) }}</strong>
                <small>{{ summary.interpretation.label }} · Grade {{ summary.interpretation.grade }}</small>
            </div>
        </section>

        <section class="survey-metrics">
            <article class="panel survey-metric">
                <span>Responden</span>
                <strong>{{ summary.total }}</strong>
                <small>satu respons per pengguna</small>
            </article>
            <article class="panel survey-metric">
                <span>Skor tertinggi</span>
                <strong>{{ summary.max !== null ? formatScore(summary.max) : '—' }}</strong>
                <small>dari seluruh respons</small>
            </article>
            <article class="panel survey-metric">
                <span>Pernyataan</span>
                <strong>{{ questions.length }}</strong>
                <small>skala 1–5</small>
            </article>
            <article class="panel survey-metric">
                <span>Interpretasi</span>
                <strong>{{ summary.interpretation.label }}</strong>
                <small>rata-rata keseluruhan</small>
            </article>
        </section>

        <div class="survey-columns">
            <section class="panel">
                <h2>Distribusi skor</h2>
                <p class="muted">Sebaran responden berdasarkan kategori skor SUS.</p>
                <div class="band-list">
                    <div v-for="band in summary.bands" :key="band.key" class="band-row" :class="toneClass(band.key)">
                        <div class="band-row__label">
                            <strong>{{ band.label }}</strong>
                            <small>{{ band.range }}</small>
                        </div>
                        <div class="band-row__bar">
                            <span :style="{ width: `${band.percentage}%` }"></span>
                        </div>
                        <div class="band-row__count">
                            <strong>{{ band.count }}</strong>
                            <small>{{ band.percentage }}%</small>
                        </div>
                    </div>
                </div>
            </section>

            <section class="panel">
                <h2>Rata-rata per pernyataan</h2>
                <p class="muted">Rata-rata jawaban pada skala 1–5.</p>
                <div class="question-averages">
                    <div v-for="question in summary.questions" :key="question.number" class="question-average">
                        <span class="question-average__num">{{ question.number }}</span>
                        <p>{{ question.text }}</p>
                        <strong>{{ question.average ?? '—' }}</strong>
                    </div>
                </div>
            </section>
        </div>

        <section class="panel">
            <div class="survey-table-head">
                <div>
                    <h2>Respons responden</h2>
                    <p class="muted">Klik "Lihat" untuk melihat jawaban tiap pernyataan.</p>
                </div>
                <span class="survey-count">{{ responses.total }} respons</span>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Responden</th>
                            <th>Skor SUS</th>
                            <th>Interpretasi</th>
                            <th>Waktu submit</th>
                            <th>Jawaban</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="response in responses.data" :key="response.uuid">
                            <td>
                                <strong>{{ response.user?.name || 'Responden' }}</strong><br>
                                <span class="muted">{{ response.user?.username ? '@' + response.user.username : '-' }}</span>
                            </td>
                            <td><strong>{{ formatScore(response.sus_score) }}</strong></td>
                            <td>
                                <span class="survey-pill" :class="toneClass(response.interpretation.tone)">
                                    {{ response.interpretation.label }}
                                </span>
                            </td>
                            <td>{{ formatDate(response.submitted_at) }}</td>
                            <td>
                                <details class="answer-details">
                                    <summary>Lihat</summary>
                                    <div class="answer-grid">
                                        <span v-for="question in questions" :key="question.number">
                                            <small>Q{{ question.number }}</small>
                                            <strong>{{ response.answers[question.number] ?? '—' }}</strong>
                                        </span>
                                    </div>
                                </details>
                            </td>
                        </tr>
                        <tr v-if="!responses.data?.length">
                            <td colspan="5" class="muted">Belum ada respons untuk survei ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="responses.links?.length > 3" class="pager">
                <Link
                    v-for="(link, index) in responses.links"
                    :key="index"
                    :href="link.url || '#'"
                    :class="{ active: link.active, disabled: !link.url }"
                    v-html="link.label"
                />
            </div>
        </section>
    </AssessmentLayout>
</template>

<style scoped>
.survey-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 20px;
    border: 1px solid #dce6e8;
    border-left: 6px solid var(--tone, #00857c);
    border-radius: 12px;
    background: #fff;
    padding: 24px;
}

.survey-hero__kicker {
    margin: 0 0 8px;
    color: #70858c;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.survey-hero h2 {
    margin: 0 0 6px;
}

.survey-hero__version {
    margin: 8px 0 0;
    color: #007f78;
    font-size: 12px;
    font-weight: 700;
}

.survey-hero__score {
    display: grid;
    min-width: 190px;
    justify-items: center;
    border: 1px solid var(--tone, #00857c);
    border-radius: 10px;
    background: var(--tone-soft, #e5f5f1);
    padding: 16px 20px;
    text-align: center;
}

.survey-hero__score span {
    color: #607b83;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
}

.survey-hero__score strong {
    color: var(--tone, #00857c);
    font-size: 38px;
    line-height: 1.1;
}

.survey-hero__score small {
    color: #19333d;
    font-size: 11px;
    font-weight: 700;
}

.survey-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.survey-metric {
    display: grid;
    gap: 4px;
}

.survey-metric span {
    color: #70858c;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
}

.survey-metric strong {
    color: #19333d;
    font-size: 26px;
    line-height: 1.15;
}

.survey-metric small {
    color: #70858c;
    font-size: 11px;
}

.survey-columns {
    display: grid;
    grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    gap: 20px;
    margin-bottom: 20px;
}

.band-list {
    display: grid;
    gap: 14px;
    margin-top: 16px;
}

.band-row {
    display: grid;
    grid-template-columns: 120px minmax(0, 1fr) 80px;
    align-items: center;
    gap: 12px;
}

.band-row__label {
    display: grid;
}

.band-row__label strong {
    color: var(--tone, #19333d);
    font-size: 12px;
}

.band-row__label small,
.band-row__count small {
    color: #70858c;
    font-size: 10px;
}

.band-row__bar {
    height: 12px;
    overflow: hidden;
    border: 1px solid #dce6e8;
    border-radius: 999px;
    background: #f0f5f6;
}

.band-row__bar span {
    display: block;
    height: 100%;
    border-radius: 999px;
    background: var(--tone, #00857c);
    transition: width 220ms ease;
}

.band-row__count {
    display: grid;
    justify-items: end;
}

.band-row__count strong {
    color: #19333d;
    font-size: 14px;
}

.question-averages {
    display: grid;
    gap: 10px;
    margin-top: 16px;
}

.question-average {
    display: grid;
    grid-template-columns: 28px minmax(0, 1fr) 44px;
    align-items: center;
    gap: 10px;
    border-bottom: 1px solid #e5edef;
    padding-bottom: 10px;
}

.question-average:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.question-average__num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    background: #e5f5f1;
    padding: 4px 0;
    color: #007f78;
    font-size: 11px;
    font-weight: 800;
}

.question-average p {
    margin: 0;
    color: #19333d;
    font-size: 12px;
    line-height: 1.45;
}

.question-average strong {
    color: #007f78;
    font-size: 14px;
    text-align: right;
}

.survey-table-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
}

.survey-table-head h2 {
    margin-bottom: 4px;
}

.survey-count {
    border-radius: 999px;
    background: #e5f5f1;
    padding: 6px 12px;
    color: #007f78;
    font-size: 11px;
    font-weight: 700;
}

.survey-pill {
    display: inline-flex;
    border-radius: 999px;
    background: var(--tone-soft, #e5f5f1);
    padding: 4px 10px;
    color: var(--tone, #007f78);
    font-size: 11px;
    font-weight: 700;
}

.answer-details summary {
    cursor: pointer;
    color: #007f78;
    font-size: 12px;
    font-weight: 700;
}

.answer-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 6px;
    margin-top: 8px;
}

.answer-grid span {
    display: grid;
    justify-items: center;
    border: 1px solid #dce6e8;
    border-radius: 6px;
    background: #f7fafb;
    padding: 5px 2px;
}

.answer-grid small {
    color: #70858c;
    font-size: 9px;
}

.answer-grid strong {
    color: #19333d;
    font-size: 12px;
}

.tone-excellent { --tone: #0f766e; --tone-soft: #e5f5f1; }
.tone-good { --tone: #0284c7; --tone-soft: #e6f2fb; }
.tone-poor { --tone: #b45309; --tone-soft: #fdf0dd; }
.tone-awful { --tone: #b91c1c; --tone-soft: #fbe7e7; }
.tone-neutral { --tone: #64748b; --tone-soft: #eef2f5; }

@media (max-width: 950px) {
    .survey-columns {
        grid-template-columns: 1fr;
    }

    .survey-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 620px) {
    .survey-metrics {
        grid-template-columns: 1fr;
    }

    .survey-hero {
        padding: 18px;
    }

    .survey-hero__score {
        width: 100%;
    }

    .band-row {
        grid-template-columns: 1fr auto;
        gap: 6px 12px;
    }

    .band-row__bar {
        grid-column: 1 / -1;
        grid-row: 2;
    }

    .band-row__count {
        grid-column: 2;
        grid-row: 1;
    }

    .answer-grid {
        grid-template-columns: repeat(5, minmax(34px, 1fr));
    }
}
</style>
