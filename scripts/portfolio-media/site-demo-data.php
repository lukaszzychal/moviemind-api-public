<?php

// Prepares the LOCAL demo data for the public site recordings (run through artisan tinker).
use App\Models\{ApiKey, Movie, SubscriptionPlan, TvSeries, TvShow};

// Production gives the public demo key its own plan with generation; mirror that locally.
$plan = SubscriptionPlan::firstOrCreate(['name' => 'public'], [
    'display_name' => 'Public demo',
    'description' => 'Shared demo key for the public site',
    'monthly_limit' => 100,
    'rate_limit_per_minute' => 10,
    'features' => ['read', 'generate'],
    'is_active' => true,
]);
ApiKey::where('is_public', true)->where('is_active', true)->update(['plan_id' => $plan->id]);

// Factory descriptions are placeholder text; drop them so real AI ones are generated.
foreach ([TvSeries::class, TvShow::class] as $model) {
    $model::query()->update(['default_description_id' => null]);
    foreach ($model::all() as $item) {
        $item->descriptions()->delete();
    }
}

// The walkthrough generates this Polish description live.
Movie::where('slug', 'the-dark-knight-2008')->first()?->descriptions()->where('locale', 'pl-PL')->delete();

echo 'series=' . TvSeries::count() . ' shows=' . TvShow::count() . PHP_EOL;
