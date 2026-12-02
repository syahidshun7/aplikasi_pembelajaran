<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    post: { type: Object, required: true },
    questions: { type: Array, default: () => [] },
    scale: { type: Array, default: () => [] },
    initialAnswers: { type: Object, default: null },
    score: { type: Number, default: null },
    interpretation: { type: Object, default: null },
    submittedAt: { type: String, default: null },
    isLight: { type: Boolean, default: false },
});

const form = useForm({
    answers: Object.fromEntries(
        props.questions.map((question) => [
            question.number,
            props.initialAnswers?.[question.number] ?? props.initialAnswers?.[String(question.number)] ?? null,
        ]),
    ),
});

const hasSubmitted = computed(() => props.score !== null && props.score !== undefined);
const isEditing = ref(!hasSubmitted.value);
const answeredCount = computed(() => Object.values(form.answers).filter((value) => value !== null && value !== '').length);
const remaining = computed(() => Math.max(0, props.questions.length - answeredCount.value));
const isComplete = computed(() => props.questions.length > 0 && remaining.value === 0);
const progress = computed(() => (props.questions.length > 0 ? Math.round((answeredCount.value / props.questions.length) * 100) : 0));

const formatDate = (value) => value
    ? new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
    : '-';
const formatScore = (value) => Number(value ?? 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
const isChosen = (number, value) => Number(form.answers[number]) === Number(value);

const submit = () => {
    if (!isComplete.value) {
        return;
    }

    form.post(route('doopnews.survey.store', props.post.slug), {
        preserveScroll: true,
        onSuccess: () => {
            isEditing.value = false;
        },
    });
};

watch(() => props.score, (value) => {
    if (value !== null && value !== undefined) {
        isEditing.value = false;
    }
});
</script>

<template>
    <section class="sus-card" :class="{ 'sus-card--light': isLight }" aria-labelledby="sus-card-title">
        <header class="sus-card__head">
            <div>
                <p class="sus-card__kicker">System Usability Scale</p>
                <h2 id="sus-card-title" class="sus-card__title">Penilaian Pengalaman Pengguna</h2>
                <p class="sus-card__sub">10 pernyataan · skala 1–5 · sekitar 3 menit</p>
            </div>
            <div v-if="hasSubmitted" class="sus-card__score" :class="`sus-tone--${interpretation?.tone || 'neutral'}`">
                <span>Skor SUS</span>
                <strong>{{ formatScore(score) }}</strong>
                <small>{{ interpretation?.label || '—' }}</small>
            </div>
        </header>

        <div v-if="hasSubmitted && !isEditing" class="sus-result" role="status">
            <div class="sus-result__badge" :class="`sus-tone--${interpretation?.tone || 'neutral'}`">
                <strong>{{ formatScore(score) }}</strong>
                <span>dari 100</span>
            </div>
            <div class="sus-result__body">
                <h3>{{ interpretation?.label || 'Sudah diisi' }}</h3>
                <p>Terima kasih, jawaban kamu sudah tersimpan. Satu pengguna hanya memiliki satu respons per survei, tetapi kamu masih bisa memperbarui jawaban.</p>
                <p class="sus-result__meta">Terakhir dikirim {{ formatDate(submittedAt) }}</p>
                <button type="button" class="sus-button sus-button--ghost" @click="isEditing = true">Perbarui jawaban</button>
            </div>
        </div>

        <form v-else class="sus-form" @submit.prevent="submit">
            <div class="sus-progress" :aria-label="`${answeredCount} dari ${questions.length} pernyataan terjawab`">
                <div class="sus-progress__track">
                    <span :style="{ width: `${progress}%` }"></span>
                </div>
                <span class="sus-progress__text">{{ answeredCount }}/{{ questions.length }} terjawab</span>
            </div>

            <ol class="sus-questions">
                <li v-for="question in questions" :key="question.number" class="sus-question">
                    <div class="sus-question__text">
                        <span class="sus-question__number">{{ String(question.number).padStart(2, '0') }}</span>
                        <p>{{ question.text }}</p>
                    </div>

                    <fieldset class="sus-options">
                        <legend class="sr-only">Pilih jawaban untuk pernyataan {{ question.number }}</legend>
                        <label
                            v-for="option in scale"
                            :key="option.value"
                            class="sus-option"
                            :class="{ 'sus-option--active': isChosen(question.number, option.value) }"
                        >
                            <input
                                v-model.number="form.answers[question.number]"
                                type="radio"
                                :name="`sus-question-${question.number}`"
                                :value="option.value"
                            >
                            <span class="sus-option__value">{{ option.value }}</span>
                            <span class="sus-option__label">{{ option.short }}</span>
                            <span class="sr-only">{{ option.label }}</span>
                        </label>
                    </fieldset>

                    <p v-if="form.errors[`answers.${question.number}`]" class="sus-error" role="alert">
                        {{ form.errors[`answers.${question.number}`] }}
                    </p>
                </li>
            </ol>

            <p v-if="form.errors.answers" class="sus-error" role="alert">{{ form.errors.answers }}</p>

            <div class="sus-actions">
                <button type="submit" class="sus-button" :disabled="form.processing || !isComplete">
                    {{ form.processing ? 'Mengirim...' : (hasSubmitted ? 'Perbarui jawaban' : 'Kirim jawaban') }}
                </button>
                <span v-if="!isComplete" class="sus-actions__hint">{{ remaining }} pernyataan belum dijawab</span>
                <span v-else class="sus-actions__hint sus-actions__hint--ready">Semua pernyataan sudah dijawab.</span>
            </div>
        </form>
    </section>
</template>

<style scoped>
.sus-card {
    margin-top: 1.5rem;
    border: 2px solid #3d415f;
    background: #111827;
    padding: 1.25rem;
    box-shadow: 8px 8px 0 rgba(0, 0, 0, 0.32);
    color: #e2e8f0;
}

.sus-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    border-bottom: 2px solid #1f4f57;
    padding-bottom: 1rem;
}

.sus-card__kicker {
    margin: 0 0 0.5rem;
    color: #fbbf24;
    font-size: 7px;
    letter-spacing: 0.22em;
    text-transform: uppercase;
}

.sus-card__title {
    margin: 0;
    color: #ffffff;
    font-size: 12px;
    line-height: 1.6;
    text-transform: uppercase;
}

.sus-card__sub {
    margin: 0.6rem 0 0;
    color: #94a3b8;
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 12px;
    line-height: 1.5;
}

.sus-card__score {
    display: grid;
    min-width: 110px;
    justify-items: center;
    border: 2px solid var(--tone, #009999);
    background: var(--tone-soft, rgba(0, 153, 153, 0.12));
    padding: 0.6rem 0.9rem;
    text-align: center;
}

.sus-card__score span {
    color: #cbd5e1;
    font-size: 6px;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.sus-card__score strong {
    color: var(--tone, #22c7c7);
    font-size: 18px;
    line-height: 1.2;
}

.sus-card__score small {
    color: #e2e8f0;
    font-size: 7px;
    text-transform: uppercase;
}

.sus-progress {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin: 1rem 0;
}

.sus-progress__track {
    flex: 1;
    height: 8px;
    border: 1px solid #334155;
    background: #0b1120;
    overflow: hidden;
}

.sus-progress__track span {
    display: block;
    height: 100%;
    background: linear-gradient(90deg, #009999, #22c7c7);
    transition: width 180ms ease;
}

.sus-progress__text {
    flex-shrink: 0;
    color: #94a3b8;
    font-size: 7px;
    text-transform: uppercase;
}

.sus-questions {
    display: grid;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.sus-question {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 0.85fr);
    gap: 1rem;
    align-items: center;
    border: 1px solid #334155;
    background: #0f172a;
    padding: 0.85rem;
}

.sus-question__text {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
}

.sus-question__number {
    flex-shrink: 0;
    border: 1px solid #009999;
    background: rgba(0, 153, 153, 0.12);
    padding: 0.2rem 0.35rem;
    color: #22c7c7;
    font-size: 7px;
    line-height: 1.4;
}

.sus-question__text p {
    margin: 0;
    color: #e2e8f0;
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 13px;
    line-height: 1.6;
}

.sus-options {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 0.35rem;
    margin: 0;
    padding: 0;
    border: 0;
}

.sus-option {
    position: relative;
    display: grid;
    cursor: pointer;
    justify-items: center;
    gap: 0.15rem;
    border: 1px solid #475569;
    background: #111827;
    padding: 0.4rem 0.15rem;
    text-align: center;
    transition: border-color 140ms ease, background 140ms ease, transform 140ms ease;
}

.sus-option:hover {
    border-color: #22c7c7;
    transform: translateY(-1px);
}

.sus-option--active {
    border-color: #22c7c7;
    background: #009999;
    box-shadow: 0 0 0 2px rgba(34, 199, 199, 0.25);
}

.sus-option input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
}

.sus-option:focus-within {
    outline: 2px solid #22c7c7;
    outline-offset: 2px;
}

.sus-option__value {
    color: #ffffff;
    font-size: 12px;
    line-height: 1.2;
}

.sus-option__label {
    color: #94a3b8;
    font-size: 6px;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.sus-option--active .sus-option__label {
    color: #e6fffb;
}

.sus-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.85rem;
    margin-top: 1rem;
}

.sus-button {
    cursor: pointer;
    border: 2px solid #006f6f;
    background: #009999;
    padding: 0.7rem 1.2rem;
    color: #ffffff;
    font-size: 8px;
    text-transform: uppercase;
    box-shadow: 4px 4px 0 rgba(0, 0, 0, 0.3);
    transition: background 140ms ease, transform 140ms ease;
}

.sus-button:hover:not(:disabled) {
    background: #007f7f;
    transform: translateY(-1px);
}

.sus-button:disabled {
    cursor: not-allowed;
    opacity: 0.55;
}

.sus-button--ghost {
    border-color: #475569;
    background: transparent;
    box-shadow: none;
    color: #22c7c7;
}

.sus-actions__hint {
    color: #fca5a5;
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 12px;
}

.sus-actions__hint--ready {
    color: #86efac;
}

.sus-error {
    grid-column: 1 / -1;
    margin: 0;
    color: #fca5a5;
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 12px;
}

.sus-result {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 1.25rem;
    margin-top: 1rem;
    border: 1px solid #334155;
    background: #0f172a;
    padding: 1rem;
}

.sus-result__badge {
    display: grid;
    min-width: 120px;
    justify-items: center;
    border: 2px solid var(--tone, #009999);
    background: var(--tone-soft, rgba(0, 153, 153, 0.12));
    padding: 0.85rem 1rem;
    text-align: center;
}

.sus-result__badge strong {
    color: var(--tone, #22c7c7);
    font-size: 26px;
    line-height: 1.1;
}

.sus-result__badge span {
    color: #94a3b8;
    font-size: 7px;
    text-transform: uppercase;
}

.sus-result__body {
    flex: 1;
    min-width: 220px;
}

.sus-result__body h3 {
    margin: 0 0 0.4rem;
    color: #ffffff;
    font-size: 12px;
    text-transform: uppercase;
}

.sus-result__body p {
    margin: 0 0 0.5rem;
    color: #cbd5e1;
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 13px;
    line-height: 1.6;
}

.sus-result__meta {
    color: #94a3b8 !important;
    font-size: 12px !important;
}

.sus-tone--excellent { --tone: #0f766e; --tone-soft: rgba(16, 185, 129, 0.14); }
.sus-tone--good { --tone: #0284c7; --tone-soft: rgba(2, 132, 199, 0.14); }
.sus-tone--poor { --tone: #b45309; --tone-soft: rgba(180, 83, 9, 0.16); }
.sus-tone--awful { --tone: #b91c1c; --tone-soft: rgba(185, 28, 28, 0.16); }
.sus-tone--neutral { --tone: #64748b; --tone-soft: rgba(100, 116, 139, 0.16); }

.sus-card--light {
    border-color: #087f7f !important;
    background: #f7f7f7 !important;
    color: #202020 !important;
    box-shadow: 8px 8px 0 rgba(32, 32, 32, 0.14) !important;
}

.sus-card--light .sus-card__head {
    border-color: rgba(0, 153, 153, 0.36) !important;
}

.sus-card--light .sus-card__kicker {
    color: #b77900 !important;
}

.sus-card--light .sus-card__title {
    color: #202020 !important;
}

.sus-card--light .sus-card__sub,
.sus-card--light .sus-progress__text,
.sus-card--light .sus-result__meta {
    color: #626262 !important;
}

.sus-card--light .sus-card__score {
    background: var(--tone-soft, #e3f5f5) !important;
}

.sus-card--light .sus-card__score span {
    color: #4b5563 !important;
}

.sus-card--light .sus-card__score small {
    color: #202020 !important;
}

.sus-card--light .sus-progress__track {
    border-color: #cbd5e1 !important;
    background: #e8eeee !important;
}

.sus-card--light .sus-question {
    border-color: #d5e2e2 !important;
    background: #fbfefe !important;
}

.sus-card--light .sus-question__text p {
    color: #202020 !important;
}

.sus-card--light .sus-option {
    border-color: #cbd5e1 !important;
    background: #ffffff !important;
}

.sus-card--light .sus-option__value {
    color: #202020 !important;
}

.sus-card--light .sus-option__label {
    color: #626262 !important;
}

.sus-card--light .sus-option--active {
    border-color: #007f7f !important;
    background: #009999 !important;
}

.sus-card--light .sus-option--active .sus-option__value,
.sus-card--light .sus-option--active .sus-option__label {
    color: #ffffff !important;
}

.sus-card--light .sus-result {
    border-color: #d5e2e2 !important;
    background: #fbfefe !important;
}

.sus-card--light .sus-result__body h3 {
    color: #202020 !important;
}

.sus-card--light .sus-result__body p {
    color: #4b5563 !important;
}

.sus-card--light .sus-result__badge span {
    color: #626262 !important;
}

.sus-card--light .sus-actions__hint {
    color: #b91c1c !important;
}

.sus-card--light .sus-actions__hint--ready {
    color: #047857 !important;
}

.sus-card--light .sus-error {
    color: #b91c1c !important;
}

@media (max-width: 820px) {
    .sus-question {
        grid-template-columns: 1fr;
        gap: 0.7rem;
    }
}

@media (max-width: 560px) {
    .sus-card {
        padding: 0.9rem;
        box-shadow: 5px 5px 0 rgba(0, 0, 0, 0.28);
    }

    .sus-card__title {
        font-size: 11px;
    }

    .sus-card__score {
        width: 100%;
    }

    .sus-option {
        padding: 0.5rem 0.1rem;
    }

    .sus-option__label {
        font-size: 5px;
    }

    .sus-button {
        width: 100%;
    }

    .sus-result__badge {
        width: 100%;
    }
}
</style>
