<?php

namespace App\Providers;

use App\Models\ModelMeta;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->applyTunedModelParams();
    }

    /**
     * Merge calibration-tuned coefficients (persisted by `model:tune`) over the
     * static config('model.*') defaults, so the live algorithm uses the learned
     * values. Stored as a flat map of dot-keys, e.g. ['weights.elo' => 0.7].
     * Fail-safe: if the DB/table isn't available (e.g. during migrate) the
     * static defaults stand.
     */
    private function applyTunedModelParams(): void
    {
        try {
            $tuned = ModelMeta::get('tuned');
        } catch (\Throwable) {
            return;
        }

        if (! is_array($tuned)) {
            return;
        }

        foreach ($tuned as $key => $value) {
            config(["model.{$key}" => $value]);
        }
    }
}
