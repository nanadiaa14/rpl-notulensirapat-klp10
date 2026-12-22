<?php

use App\Jobs\ProcessMeetingAudio;
use App\Models\Transcript;
use App\Support\AiErrorClassifier;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('notulensi:retry-failed {--max-per-day=3}', function () {
    $maxPerDay = (int) $this->option('max-per-day');
    $queued = 0;

    Transcript::with('meeting')
        ->where('processing_status', 'failed')
        ->where('updated_at', '<=', now()->subMinutes(30))
        ->each(function (Transcript $transcript) use ($maxPerDay, &$queued) {
            $meeting = $transcript->meeting;

            if (! $meeting || $meeting->isFinalized()) {
                return;
            }
            if (! $meeting->audio_path || ! Storage::disk('local')->exists($meeting->audio_path)) {
                return;
            }
            if (AiErrorClassifier::isPermanent((string) $transcript->processing_error)) {
                return;
            }

            $key = 'notulensi-auto-retry:'.$transcript->id.':'.now()->toDateString();
            if ((int) Cache::get($key, 0) >= $maxPerDay) {
                return;
            }
            Cache::put($key, (int) Cache::get($key, 0) + 1, now()->endOfDay());

            $transcript->update([
                'processing_status' => 'pending',
                'processing_error' => 'Dijadwalkan ulang otomatis oleh sistem.',
            ]);
            ProcessMeetingAudio::dispatch($meeting);
            $queued++;
        });

    $this->info("{$queued} transkrip dimasukkan kembali ke antrean.");
})->purpose('Mengantrekan ulang transkrip AI yang gagal karena error sementara');

Schedule::command('notulensi:retry-failed')->everyThirtyMinutes()->withoutOverlapping();