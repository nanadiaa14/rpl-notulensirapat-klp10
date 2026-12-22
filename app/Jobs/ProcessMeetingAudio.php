<?php

namespace App\Jobs;

use App\Models\Meeting;
use App\Models\Transcript;
use App\Services\TranscriptionService;
use App\Support\AiErrorClassifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ProcessMeetingAudio implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** Batas waktu satu percobaan, termasuk mencoba semua model cadangan. */
    public int $timeout = 900;

    /** Jeda (detik) sebelum percobaan ke-2 s.d. ke-6, total sekitar 34 menit. */
    public array $backoff = [60, 180, 300, 600, 900];

    public function __construct(
        public Meeting $meeting,
        public bool $overwriteSummary = false,
    ) {}

    public function handle(TranscriptionService $service): void
    {
        if ($this->meeting->isFinalized()) {
            return;
        }

        $lastError = 'Pemrosesan AI gagal.';

        foreach ($this->modelsToTry($service) as $model) {
            try {
                $this->runWithModel($service, $model);
                $this->transcript()?->update(['processing_error' => null]);

                return;
            } catch (RuntimeException $e) {
                $lastError = $e->getMessage();

                Log::info('Model AI gagal, mencoba alternatif berikutnya', [
                    'meeting_id' => $this->meeting->id,
                    'model' => $model,
                    'error' => $lastError,
                ]);

                if (AiErrorClassifier::isPermanent($lastError)) {
                    $this->markFailed($lastError);

                    return;
                }
            }
        }

        // driver sync tidak bisa menjadwalkan ulang, jadi langsung tandai gagal
        $canRetry = $this->job && $this->job->getConnectionName() !== 'sync';

        if ($canRetry && $this->attempts() < $this->tries) {
            $delay = $this->backoff[$this->attempts() - 1] ?? end($this->backoff);

            $this->transcript()?->update([
                'processing_status' => 'pending',
                'processing_error' => 'Percobaan ke-'.$this->attempts().' gagal: '.$lastError
                    .' Sistem mencoba ulang otomatis dalam '.intdiv($delay, 60).' menit.',
            ]);

            $this->release($delay);

            return;
        }

        $this->markFailed($lastError);
    }

    /** Dipanggil Laravel bila job mati di luar kendali handle(), misalnya timeout. */
    public function failed(?Throwable $e): void
    {
        $this->markFailed($e?->getMessage() ?? 'Pemrosesan dihentikan.');

        Log::warning('Job ProcessMeetingAudio gagal', [
            'meeting_id' => $this->meeting->id,
            'error' => $e?->getMessage(),
        ]);
    }

    /**
     * Driver Gemini: model utama lalu model cadangan dari GEMINI_FALLBACK_MODELS.
     * Driver lain: satu kali jalan (null = pakai konfigurasi apa adanya).
     */
    private function modelsToTry(TranscriptionService $service): array
    {
        if ($service->activeDriver() !== 'gemini') {
            return [null];
        }

        return array_values(array_unique(array_filter([
            (string) config('services.gemini.model'),
            ...(array) config('services.gemini.fallback_models', []),
        ])));
    }

    private function runWithModel(TranscriptionService $service, ?string $model): void
    {
        $original = config('services.gemini.model');

        if ($model !== null) {
            config(['services.gemini.model' => $model]);
        }

        try {
            $service->transcribeAndSummarize($this->meeting, $this->overwriteSummary);
        } finally {
            config(['services.gemini.model' => $original]);
        }
    }

    private function markFailed(string $message): void
    {
        $this->transcript()?->update([
            'processing_status' => 'failed',
            'processing_error' => $message,
        ]);
    }

    private function transcript(): ?Transcript
    {
        return Transcript::where('meeting_id', $this->meeting->id)->first();
    }
}