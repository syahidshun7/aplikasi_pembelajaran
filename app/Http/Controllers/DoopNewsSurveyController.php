<?php

namespace App\Http\Controllers;

use App\Models\DoopNewsPost;
use App\Models\SurveyResponse;
use App\Support\SusSurvey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DoopNewsSurveyController extends Controller
{
    public function store(Request $request, DoopNewsPost $post): RedirectResponse
    {
        $this->ensureSurveyPost($post);
        abort_unless(
            $post->status === DoopNewsPost::STATUS_PUBLISHED && $post->published_at?->lte(now()),
            404,
        );

        $validated = $request->validate([
            'answers' => ['required', 'array', 'size:10'],
            'answers.*' => ['required', 'integer', 'between:1,5'],
        ]);

        $answers = SusSurvey::normalizeAnswers($validated['answers']);

        $response = SurveyResponse::firstOrCreate(
            [
                'doop_news_post_id' => $post->id,
                'user_id' => $request->user()->id,
            ],
            [
                'answers_json' => $answers,
                'sus_score' => SusSurvey::score($answers),
                'submitted_at' => now(),
            ],
        );

        if (! $response->wasRecentlyCreated) {
            return back()->with('message', 'Kamu sudah mengirim jawaban untuk survei ini.');
        }

        return back()->with('message', 'Jawaban survei berhasil dikirim.');
    }

    public function results(DoopNewsPost $post): Response
    {
        $this->ensureSurveyPost($post);

        $allResponses = $post->surveyResponses()->get();
        $responses = $post->surveyResponses()
            ->with('user:id,name,username')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (SurveyResponse $response): array => [
                'uuid' => $response->uuid,
                'user' => $response->user?->only(['id', 'name', 'username']),
                'sus_score' => round((float) $response->sus_score, 2),
                'interpretation' => SusSurvey::interpretation((float) $response->sus_score),
                'answers' => SusSurvey::normalizeAnswers((array) $response->answers_json),
                'submitted_at' => $response->submitted_at?->toIso8601String(),
            ]);

        return Inertia::render('Redesign/AdminDashboard/SurveyResults', [
            'post' => $post->only(['id', 'slug', 'title', 'excerpt', 'version_label', 'published_at']),
            'summary' => SusSurvey::summarize($allResponses),
            'responses' => $responses,
            'questions' => SusSurvey::questions(),
            'scale' => SusSurvey::scale(),
        ]);
    }

    public function export(DoopNewsPost $post): StreamedResponse
    {
        $this->ensureSurveyPost($post);

        $responses = $post->surveyResponses()
            ->with('user:id,name,username')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();
        $questions = SusSurvey::questions();

        return response()->streamDownload(function () use ($responses, $questions): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            $header = ['Nama', 'Username', 'Skor SUS', 'Interpretasi', 'Waktu Submit'];
            foreach ($questions as $question) {
                $header[] = 'Q'.$question['number'];
            }
            fputcsv($out, $header, ',', '"', '');

            foreach ($responses as $response) {
                $answers = SusSurvey::normalizeAnswers((array) $response->answers_json);
                $score = (float) $response->sus_score;
                $row = [
                    $this->safeCell($response->user?->name ?: '-'),
                    $this->safeCell($response->user?->username ?: '-'),
                    number_format($score, 2, ',', '.'),
                    SusSurvey::interpretation($score)['label'],
                    $response->submitted_at?->format('Y-m-d H:i') ?: '-',
                ];

                foreach ($questions as $question) {
                    $row[] = $answers[$question['number']];
                }

                fputcsv($out, $row, ',', '"', '');
            }

            fclose($out);
        }, 'hasil-survei-'.$post->slug.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function ensureSurveyPost(DoopNewsPost $post): void
    {
        abort_unless($post->category === DoopNewsPost::CATEGORY_SURVEY, 404);
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[=+@\-\t\r\n]/', $value) ? "'".$value : $value;
    }
}
