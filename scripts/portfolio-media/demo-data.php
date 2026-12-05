<?php
// Local-only demo data for the portfolio recordings, loaded by reseed-demo.sh on top of the seeders.
use App\Models\{Movie, MovieReport, TvSeries, TvSeriesDescription, TvShow, TvShowDescription, AiJob};
use App\Services\JobStatusService;

$series = [['Breaking Bad', 2008], ['The Crown', 2016], ['Dark', 2017], ['Chernobyl', 2019], ['Squid Game', 2021]];
foreach ($series as [$title, $year]) {
    $s = TvSeries::factory()->create(['title' => $title, 'slug' => \Str::slug("$title $year"), 'first_air_date' => "$year-01-01"]);
    $d = TvSeriesDescription::factory()->create(['tv_series_id' => $s->id, 'locale' => 'en-US']);
    $s->update(['default_description_id' => $d->id]);
}
foreach ([['Top Gear', 2002], ['MasterChef', 2010]] as [$title, $year]) {
    $s = TvShow::factory()->create(['title' => $title, 'slug' => \Str::slug("$title $year"), 'first_air_date' => "$year-01-01"]);
    $d = TvShowDescription::factory()->create(['tv_show_id' => $s->id, 'locale' => 'en-US']);
    $s->update(['default_description_id' => $d->id]);
}
$movies = Movie::whereNotNull('default_description_id')->take(6)->get();
$messages = ['Release year in the description is wrong.', 'The plot summary mixes up two characters.', 'Director name is misspelled.', 'Description repeats the same sentence twice.'];
foreach ($movies as $i => $m) {
    MovieReport::factory()->create(['movie_id' => $m->id, 'description_id' => $m->default_description_id, 'message' => $messages[$i % 4], 'suggested_fix' => null]);
}
$svc = app(JobStatusService::class);
$all = Movie::take(14)->get();
foreach ($all as $i => $m) {
    $id = (string) \Str::uuid();
    $svc->initializeStatus($id, 'MOVIE', $m->slug, 0.9, $i % 2 ? 'pl-PL' : 'en-US', 'modern');
    $status = $i < 10 ? 'DONE' : ($i < 12 ? 'FAILED' : 'PENDING');
    $payload = ['status' => $status, 'entity' => 'MOVIE', 'slug' => $m->slug];
    if ($status === 'FAILED') {
        $payload['error'] = ['type' => 'AI_API_ERROR', 'message' => 'AI API returned an error', 'user_message' => 'AI service is temporarily unavailable. Please try again later.'];
    }
    $svc->updateStatus($id, $payload);
    AiJob::where('payload_json->job_id', $id)->update(['created_at' => now()->subHours(30 - $i * 2)]);
}
foreach ([["The Polish descriptions read naturally, great job!", "praise"], ["Search could also match original titles.", "feature"], ["A TV series page showed an empty description for a moment.", "bug"]] as [$message, $category]) {
    App\Models\ApplicationFeedback::create(["message" => $message, "category" => $category, "status" => App\Models\ApplicationFeedback::STATUS_PENDING]);
}
echo 'series=' . TvSeries::count() . ' shows=' . TvShow::count() . ' reports=' . MovieReport::count() . ' ai_jobs=' . AiJob::count() . PHP_EOL;
