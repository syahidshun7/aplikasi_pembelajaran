<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    post: { type: Object, required: true },
    questions: { type: Array, default: () => [] },
    scale: { type: Array, default: () => [] },
    submitted: { type: Boolean, default: false },
    submittedAt: { type: String, default: null },
    isLight: { type: Boolean, default: false },
});

const form = useForm({
    answers: Object.fromEntries(props.questions.map((question) => [question.number, null])),
});

const answeredCount = computed(() => Object.values(form.answers).filter((value) => value !== null && value !== '').length);
const remaining = computed(() => Math.max(0, props.questions.length - answeredCount.value));
const isComplete = computed(() => props.questions.length > 0 && remaining.value === 0);
const progress = computed(() => (props.questions.length > 0 ? Math.round((answeredCount.value / props.questions.length) * 100) : 0));

const formatDate = (value) => value
    ? new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
    : '-';
const isChosen = (number, value) => Number(form.answers[number]) === Number(value);

const submit = () => {
    if (!isComplete.value) {
        return;
    }

    form.post(route('doopnews.survey.store', props.post.slug), {
        preserveScroll: true,
    });
};
</script>

<template>
    <section class="sus-card" :class="{ 'sus-card--light': isLight }" aria-labelledby="sus-card-title">
        <header class="sus-card__head">
            <div>
                <p class="sus-card__kicker">System Usability Scale</p>
                <h2 id="sus-card-title" class="sus-card__title">Petunjuk Pengisian:</h2>
            </div>
        </header>

        <div v-if="submitted" class="sus-confirmation" role="status">
            <span class="sus-confirmation__icon" aria-hidden="true">✓</span>
            <div>
                <h3>Jawaban sudah terkirim</h3>
                <p>Terima kasih. Jawabanmu sudah tersimpan dan tidak dapat diubah lagi.</p>
                <p class="sus-confirmation__meta">Dikirim {{ formatDate(submittedAt) }}</p>
            </div>
        </div>

        <form v-else class="sus-form" @submit.prevent="submit">
            <div class="sus-instructions">
                <p>Berikan penilaian terhadap setiap pernyataan di bawah ini sesuai dengan pengalaman Anda saat menggunakan sistem/aplikasi ini, dengan skala:</p>
                <ul class="sus-legend">
                    <li v-for="option in scale" :key="option.value">
                        <span class="sus-legend__bullet" aria-hidden="true"></span>
                        <span><strong>{{ option.value }}</strong> = {{ option.label }} ({{ option.short }})</span>
                    </li>
                </ul>
            </div>

            <div class="sus-progress" :aria-label="`${answeredCount} dari ${questions.length} pernyataan terjawab`">
                <div class="sus-progress__track">
                    <span :style="{ width: `${progress}%` }"></span>
                </div>
                <span class="sus-progress__text">{{ answeredCount }}/{{ questions.length }} terjawab</span>
            </div>

            <div class="sus-scale-table">
                <div class="sus-scale-table__head" aria-hidden="true">
                    <span>No</span>
                    <span>Pernyataan</span>
                    <div class="sus-scale-table__choices">
                        <span v-for="option in scale" :key="option.value">{{ option.value }} <small>({{ option.short }})</small></span>
                    </div>
                </div>

                <fieldset v-for="question in questions" :key="question.number" class="sus-scale-table__row">
                    <legend class="sr-only">Pernyataan {{ question.number }}: {{ question.text }}</legend>
                    <span class="sus-scale-table__num" aria-hidden="true">{{ question.number }}</span>
                    <span class="sus-scale-table__statement">{{ question.text }}</span>
                    <div class="sus-scale-table__choices">
                        <label
                            v-for="option in scale"
                            :key="option.value"
                            class="sus-radio"
                            :class="{ 'sus-radio--active': isChosen(question.number, option.value) }"
                        >
                            <input
                                v-model.number="form.answers[question.number]"
                                type="radio"
                                :name="`sus-question-${question.number}`"
                                :value="option.value"
                            >
                            <span class="sus-radio__dot" aria-hidden="true"></span>
                            <span class="sus-radio__label" aria-hidden="true">{{ option.value }} <small>({{ option.short }})</small></span>
                            <span class="sr-only">{{ option.label }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors[`answers.${question.number}`]" class="sus-error" role="alert">
                        {{ form.errors[`answers.${question.number}`] }}
                    </p>
                </fieldset>
            </div>

            <p v-if="form.errors.answers" class="sus-error" role="alert">{{ form.errors.answers }}</p>

            <div class="sus-actions">
                <button type="submit" class="sus-button" :disabled="form.processing || !isComplete">
                    {{ form.processing ? 'Mengirim...' : 'Kirim jawaban' }}
                </button>
                <span v-if="!isComplete" class="sus-actions__hint">{{ remaining }} pernyataan belum dijawab</span>
                <span v-else class="sus-actions__hint sus-actions__hint--ready">Semua pernyataan sudah dijawab. Jawaban hanya bisa dikirim satu kali.</span>
            </div>
        </form>
    </section>
</template>

<style scoped>
.sus-card {
    --sus-bg: #111827;
    --sus-panel: #0f172a;
    --sus-border: #3d415f;
    --sus-line: #263244;
    --sus-text: #e2e8f0;
    --sus-muted: #94a3b8;
    --sus-heading: #ffffff;
    --sus-kicker: #fbbf24;
    --sus-accent: #22c7c7;
    --sus-accent-strong: #009999;
    --sus-danger: #fca5a5;
    --sus-success: #86efac;
    --sus-shadow: 8px 8px 0 rgba(0, 0, 0, 0.32);
    margin-top: 1.5rem;
    border: 2px solid var(--sus-border);
    background: var(--sus-bg);
    padding: 1.25rem;
    box-shadow: var(--sus-shadow);
    color: var(--sus-text);
}

.sus-card--light {
    --sus-bg: #f7f7f7;
    --sus-panel: #fbfefe;
    --sus-border: #087f7f;
    --sus-line: #d5e2e2;
    --sus-text: #202020;
    --sus-muted: #626262;
    --sus-heading: #202020;
    --sus-kicker: #b77900;
    --sus-accent: #007f7f;
    --sus-accent-strong: #009999;
    --sus-danger: #b91c1c;
    --sus-success: #047857;
    --sus-shadow: 8px 8px 0 rgba(32, 32, 32, 0.14);
}

.sus-card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    border-bottom: 2px solid var(--sus-line);
    padding-bottom: 1rem;
}

.sus-card__kicker {
    margin: 0 0 0.5rem;
    color: var(--sus-kicker);
    font-size: 7px;
    letter-spacing: 0.22em;
    text-transform: uppercase;
}

.sus-card__title {
    margin: 0;
    color: var(--sus-heading);
    font-size: 12px;
    line-height: 1.6;
    text-transform: uppercase;
}

.sus-instructions {
    margin: 1rem 0 1.25rem;
    color: var(--sus-text);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
}

.sus-instructions p {
    margin: 0 0 0.75rem;
    font-size: 13px;
    line-height: 1.65;
}

.sus-legend {
    display: grid;
    gap: 6px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.sus-legend li {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    line-height: 1.5;
}

.sus-legend strong {
    color: var(--sus-heading);
}

.sus-legend__bullet {
    width: 7px;
    height: 7px;
    flex-shrink: 0;
    border: 1px solid var(--sus-muted);
    border-radius: 50%;
}

.sus-progress {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin: 0 0 1rem;
}

.sus-progress__track {
    flex: 1;
    height: 8px;
    border: 1px solid var(--sus-border);
    background: var(--sus-panel);
    overflow: hidden;
}

.sus-progress__track span {
    display: block;
    height: 100%;
    background: linear-gradient(90deg, var(--sus-accent-strong), var(--sus-accent));
    transition: width 180ms ease;
}

.sus-progress__text {
    flex-shrink: 0;
    color: var(--sus-muted);
    font-size: 7px;
    text-transform: uppercase;
}

.sus-scale-table {
    display: block;
}

.sus-scale-table__head,
.sus-scale-table__row {
    display: grid;
    grid-template-columns: 44px minmax(0, 1fr) 340px;
    align-items: center;
    gap: 16px;
}

.sus-scale-table__head {
    padding: 10px 8px;
    border-bottom: 2px solid var(--sus-line);
    color: var(--sus-muted);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 11px;
    font-weight: 700;
}

.sus-scale-table__head > span:first-child,
.sus-scale-table__head > span:nth-child(2) {
    font-size: 9px;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.sus-scale-table__head small {
    font-size: 9px;
    font-weight: 500;
}

.sus-scale-table__choices {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 8px;
    text-align: center;
}

.sus-scale-table__row {
    margin: 0;
    padding: 14px 8px;
    border: 0;
    border-bottom: 1px solid var(--sus-line);
    min-width: 0;
    min-inline-size: 0;
}

.sus-scale-table__num {
    color: var(--sus-muted);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 13px;
}

.sus-scale-table__statement {
    color: var(--sus-text);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 14px;
    line-height: 1.6;
}

.sus-radio {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 28px;
    cursor: pointer;
}

.sus-radio input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
}

.sus-radio__dot {
    display: inline-flex;
    width: 20px;
    height: 20px;
    align-items: center;
    justify-content: center;
    border: 2px solid var(--sus-muted);
    border-radius: 50%;
    transition: border-color 140ms ease;
}

.sus-radio__dot::after {
    content: '';
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: transparent;
    transform: scale(0.6);
    transition: background 140ms ease, transform 140ms ease;
}

.sus-radio:hover .sus-radio__dot {
    border-color: var(--sus-accent);
}

.sus-radio--active .sus-radio__dot {
    border-color: var(--sus-accent);
}

.sus-radio--active .sus-radio__dot::after {
    background: var(--sus-accent);
    transform: scale(1);
}

.sus-radio:focus-within .sus-radio__dot {
    outline: 2px solid var(--sus-accent);
    outline-offset: 2px;
}

.sus-radio__label {
    display: none;
}

.sus-error {
    grid-column: 1 / -1;
    margin: 6px 0 0;
    color: var(--sus-danger);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 12px;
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
    border: 2px solid var(--sus-accent-strong);
    background: var(--sus-accent-strong);
    padding: 0.7rem 1.2rem;
    color: #ffffff;
    font-size: 8px;
    text-transform: uppercase;
    box-shadow: 4px 4px 0 rgba(0, 0, 0, 0.3);
    transition: background 140ms ease, transform 140ms ease;
}

.sus-button:hover:not(:disabled) {
    background: var(--sus-accent);
    transform: translateY(-1px);
}

.sus-button:disabled {
    cursor: not-allowed;
    opacity: 0.55;
}

.sus-actions__hint {
    color: var(--sus-danger);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 12px;
}

.sus-actions__hint--ready {
    color: var(--sus-success);
}

.sus-confirmation {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    margin-top: 1rem;
    border: 1px solid var(--sus-line);
    background: var(--sus-panel);
    padding: 1rem;
}

.sus-confirmation__icon {
    display: inline-flex;
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border: 2px solid var(--sus-success);
    border-radius: 50%;
    color: var(--sus-success);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 20px;
    line-height: 1;
}

.sus-confirmation h3 {
    margin: 0 0 0.4rem;
    color: var(--sus-heading);
    font-size: 12px;
    text-transform: uppercase;
}

.sus-confirmation p {
    margin: 0 0 0.4rem;
    color: var(--sus-text);
    font-family: Inter, ui-sans-serif, system-ui, sans-serif;
    font-size: 13px;
    line-height: 1.6;
}

.sus-confirmation__meta {
    color: var(--sus-muted) !important;
    font-size: 12px !important;
}

@media (max-width: 820px) {
    .sus-scale-table__head,
    .sus-scale-table__row {
        grid-template-columns: 36px minmax(0, 1fr) 280px;
        gap: 12px;
    }
}

@media (max-width: 700px) {
    .sus-scale-table__head {
        display: none;
    }

    .sus-scale-table__row {
        grid-template-columns: 28px minmax(0, 1fr);
        gap: 8px 10px;
        margin-bottom: 10px;
        border: 1px solid var(--sus-line);
        border-radius: 10px;
        padding: 12px;
    }

    .sus-scale-table__num {
        grid-column: 1;
        grid-row: 1;
        align-self: start;
    }

    .sus-scale-table__statement {
        grid-column: 2;
        grid-row: 1;
    }

    .sus-scale-table__choices {
        grid-column: 1 / -1;
        grid-row: 2;
        margin-top: 4px;
        gap: 4px;
    }

    .sus-radio {
        min-height: 0;
        flex-direction: column;
        gap: 4px;
    }

    .sus-radio__label {
        display: block;
        color: var(--sus-muted);
        font-family: Inter, ui-sans-serif, system-ui, sans-serif;
        font-size: 8px;
        line-height: 1.2;
        white-space: nowrap;
    }

    .sus-radio__label small {
        font-size: 7px;
    }

    .sus-error {
        grid-column: 1 / -1;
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

    .sus-button {
        width: 100%;
    }
}
</style>
