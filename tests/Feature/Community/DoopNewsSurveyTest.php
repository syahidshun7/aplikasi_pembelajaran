<?php

use App\Models\DoopNewsPost;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Support\SusSurvey;
use Inertia\Testing\AssertableInertia;

function makeSurveyPostForTest(User $author, array $overrides = []): DoopNewsPost
{
    return DoopNewsPost::create([
        'title' => 'Survei Kepuasan '.uniqid(),
        'category' => DoopNewsPost::CATEGORY_SURVEY,
        'status' => DoopNewsPost::STATUS_PUBLISHED,
        'body' => 'Intro dan instruksi survei.',
        'author_id' => $author->id,
        'submitted_at' => now(),
        'published_at' => now(),
        ...$overrides,
    ]);
}

function perfectSusAnswersForTest(): array
{
    $answers = [];

    foreach (SusSurvey::questionNumbers() as $number) {
        $answers[$number] = $number % 2 === 1 ? 5 : 1;
    }

    return $answers;
}

test('admin can create a survey post and users get the survey renderer', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $member = User::factory()->create(['role' => User::ROLE_USER]);

    $this->actingAs($admin)->post(route('admin.doopnews.store'), [
        'title' => 'Survei Usability DoopTech',
        'category' => DoopNewsPost::CATEGORY_SURVEY,
        'excerpt' => 'Bantu kami menilai pengalaman belajar.',
        'body' => 'Bacalah setiap pernyataan lalu pilih jawaban yang paling sesuai.',
        'version_label' => 'v1',
    ])->assertRedirect();

    $post = DoopNewsPost::where('title', 'Survei Usability DoopTech')->firstOrFail();

    expect($post->category)->toBe(DoopNewsPost::CATEGORY_SURVEY)
        ->and($post->status)->toBe(DoopNewsPost::STATUS_PUBLISHED);

    $this->actingAs($member)->get(route('doopnews.show', $post->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DoopNews/Show', false)
            ->where('post.category', 'survey')
            ->has('survey.questions', 10)
            ->has('survey.scale', 5)
            ->where('survey.submitted', false)
            ->missing('survey.score')
            ->missing('survey.interpretation')
            ->etc());
});

test('a user can submit only once and cannot change the stored answers', function () {
    $member = User::factory()->create(['role' => User::ROLE_USER]);
    $post = makeSurveyPostForTest(User::factory()->create(['role' => User::ROLE_ADMIN]));

    $neutral = array_fill_keys(SusSurvey::questionNumbers(), 3);

    $this->actingAs($member)
        ->post(route('doopnews.survey.store', $post->slug), ['answers' => $neutral])
        ->assertRedirect();

    $response = SurveyResponse::where('doop_news_post_id', $post->id)->where('user_id', $member->id)->firstOrFail();
    expect($response->sus_score)->toBe(50.0);

    $this->actingAs($member)
        ->post(route('doopnews.survey.store', $post->slug), ['answers' => perfectSusAnswersForTest()])
        ->assertRedirect()
        ->assertSessionHas('message', 'Kamu sudah mengirim jawaban untuk survei ini.');

    $responses = SurveyResponse::where('doop_news_post_id', $post->id)->where('user_id', $member->id)->get();

    expect($responses)->toHaveCount(1)
        ->and($responses->first()->sus_score)->toBe(50.0)
        ->and($responses->first()->answers_json[1])->toBe(3);
});

test('submitted survey shows a confirmation without exposing the score', function () {
    $member = User::factory()->create(['role' => User::ROLE_USER]);
    $post = makeSurveyPostForTest(User::factory()->create(['role' => User::ROLE_ADMIN]));

    $this->actingAs($member)
        ->post(route('doopnews.survey.store', $post->slug), [
            'answers' => perfectSusAnswersForTest(),
        ])
        ->assertRedirect();

    $this->actingAs($member)->get(route('doopnews.show', $post->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DoopNews/Show', false)
            ->where('survey.submitted', true)
            ->missing('survey.score')
            ->missing('survey.interpretation')
            ->missing('survey.answers')
            ->etc());
});

test('survey submission validates all ten answers', function () {
    $member = User::factory()->create(['role' => User::ROLE_USER]);
    $post = makeSurveyPostForTest(User::factory()->create(['role' => User::ROLE_ADMIN]));

    $this->actingAs($member)
        ->post(route('doopnews.survey.store', $post->slug), [
            'answers' => [1 => 5, 2 => 5, 3 => 5],
        ])
        ->assertSessionHasErrors('answers');

    $this->actingAs($member)
        ->post(route('doopnews.survey.store', $post->slug), [
            'answers' => array_fill_keys(SusSurvey::questionNumbers(), 9),
        ])
        ->assertSessionHasErrors('answers.1');

    expect(SurveyResponse::count())->toBe(0);
});

test('survey results and export are admin only', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $member = User::factory()->create(['role' => User::ROLE_USER]);
    $other = User::factory()->create(['role' => User::ROLE_USER]);
    $post = makeSurveyPostForTest($admin);

    SurveyResponse::create([
        'doop_news_post_id' => $post->id,
        'user_id' => $member->id,
        'answers_json' => perfectSusAnswersForTest(),
        'sus_score' => 100,
        'submitted_at' => now(),
    ]);
    SurveyResponse::create([
        'doop_news_post_id' => $post->id,
        'user_id' => $other->id,
        'answers_json' => array_fill_keys(SusSurvey::questionNumbers(), 3),
        'sus_score' => 50,
        'submitted_at' => now(),
    ]);

    $this->actingAs($member)->get(route('redesign.doopnews.results', $post->slug))->assertRedirect();

    $this->actingAs($admin)->get(route('redesign.doopnews.results', $post->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Redesign/AdminDashboard/SurveyResults', false)
            ->where('summary.total', 2)
            ->where('summary.average', 75)
            ->where('summary.max', 100)
            ->where('summary.min', 50)
            ->has('responses.data', 2)
            ->has('questions', 10)
            ->etc());

    $export = $this->actingAs($admin)->get(route('redesign.doopnews.results.export', $post->slug));

    $export->assertOk();
    expect((string) $export->headers->get('content-type'))->toContain('text/csv');

    $csv = $export->streamedContent();
    expect($csv)->toContain('Skor SUS')
        ->and($csv)->toContain($member->username)
        ->and($csv)->toContain('100,00');
});

test('survey category is excluded from user submission categories', function () {
    $member = User::factory()->create(['role' => User::ROLE_USER]);

    $this->actingAs($member)->get(route('doopnews.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DoopNews/Submit', false)
            ->where('categories', ['announcement', 'event', 'class', 'quest', 'community'])
            ->etc());

    $this->actingAs($member)->post(route('doopnews.store'), [
        'title' => 'Percobaan survei pengguna',
        'category' => DoopNewsPost::CATEGORY_SURVEY,
        'body' => 'Tidak boleh dibuat oleh pengguna biasa.',
    ])->assertSessionHasErrors('category');
});

test('mentors cannot create or change survey posts', function () {
    $mentor = User::factory()->create(['role' => User::ROLE_MENTOR]);

    $this->actingAs($mentor)->post(route('admin.doopnews.store'), [
        'title' => 'Survei dari mentor',
        'category' => DoopNewsPost::CATEGORY_SURVEY,
        'body' => 'Mentor tidak boleh membuat survei.',
    ])->assertSessionHasErrors('category');

    expect(DoopNewsPost::where('category', DoopNewsPost::CATEGORY_SURVEY)->count())->toBe(0);
});

test('non survey posts do not expose survey payload', function () {
    $member = User::factory()->create(['role' => User::ROLE_USER]);
    $post = DoopNewsPost::create([
        'title' => 'Pengumuman Biasa',
        'category' => DoopNewsPost::CATEGORY_ANNOUNCEMENT,
        'status' => DoopNewsPost::STATUS_PUBLISHED,
        'body' => 'Isi pengumuman.',
        'author_id' => User::factory()->create(['role' => User::ROLE_ADMIN])->id,
        'published_at' => now(),
    ]);

    $this->actingAs($member)->get(route('doopnews.show', $post->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DoopNews/Show', false)
            ->where('survey', null)
            ->etc());
});
