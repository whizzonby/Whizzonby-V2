<?php

/*
 * E2E helper (Sprint 6), run through `php artisan tinker`. Creates, publishes, withdraws and
 * removes ONE temporary "[TEST]" article and author through the real Insights workflow, so the
 * twelve editorial drafts are never published. Step from the E2E_STEP environment variable.
 */

use App\Modules\Identity\Models\User;
use App\Modules\Insights\ArticleWorkflow;
use App\Modules\Insights\Models\Article;
use App\Modules\Insights\Models\Author;
use App\Modules\Insights\Models\Topic;

$slug = 'e2e-test-article';
$step = getenv('E2E_STEP') ?: 'publish';
$actor = User::role('super-administrator')->orderBy('id')->firstOrFail();
$wf = app(ArticleWorkflow::class);
auth()->setUser($actor);

if ($step === 'publish') {
    $author = Author::query()->firstOrNew(['slug' => 'e2e-test-author']);
    $author->fill(['display_name' => '[TEST] E2E Author', 'is_organisation' => true])->save();
    $author->forceFill(['is_public' => true, 'verified_at' => now()])->saveQuietly();
    $topic = Topic::query()->where('slug', 'cloud-and-devops')->firstOrFail();
    $a = Article::query()->where('slug', $slug)->first() ?? new Article;
    if (! $a->exists) {
        $a->fill(['title' => '[TEST] E2E published article', 'slug' => $slug, 'summary' => 'A temporary article for end-to-end tests.',
            'article_type' => 'technical_article', 'primary_topic_id' => $topic->id, 'author_id' => $author->id,
            'body' => [
                ['type' => 'heading', 'level' => 2, 'text' => 'First section'],
                ['type' => 'paragraph', 'html' => 'Temporary end-to-end test content with <a href="/services/cloud-devops">a link</a>.'],
                ['type' => 'heading', 'level' => 2, 'text' => 'Second section'],
                ['type' => 'code', 'language' => 'bash', 'code' => 'echo "hello"'],
                ['type' => 'table', 'caption' => 'Test table', 'header' => ['A', 'B'], 'rows' => [['1', '2']]],
            ],
            'references' => [['title' => 'Example reference', 'url' => 'https://example.com/', 'accessed_on' => '2026-12-01']]])->save();
    }
    if ($a->live_version_id === null) {
        $wf->submitForReview($a->refresh(), $actor);
        $wf->approve($a->refresh(), $actor);
        $wf->publish($a->refresh(), $actor);
    }
    echo 'ok';
} elseif ($step === 'withdraw') {
    $wf->withdraw(Article::query()->where('slug', $slug)->firstOrFail(), $actor, 'E2E withdrawal');
    echo 'ok';
} elseif ($step === 'cleanup') {
    $a = Article::query()->where('slug', $slug)->first();
    if ($a) {
        if ($a->live_version_id !== null) {
            $wf->withdraw($a, $actor, 'E2E cleanup');
        }
        // Only this temporary [TEST] fixture: its history rows go too (normally they are permanent).
        Illuminate\Support\Facades\DB::transaction(function () use ($a) {
            Illuminate\Support\Facades\DB::table('articles')->where('id', $a->id)->update(['live_version_id' => null, 'approved_version_id' => null]);
            Illuminate\Support\Facades\DB::table('article_events')->where('article_id', $a->id)->delete();
            Illuminate\Support\Facades\DB::table('article_versions')->where('article_id', $a->id)->delete();
            Illuminate\Support\Facades\DB::table('articles')->where('id', $a->id)->delete();
        });
    }
    Author::query()->where('slug', 'e2e-test-author')->delete();
    App\Modules\Content\PublicContent::bump();
    echo 'ok';
}
