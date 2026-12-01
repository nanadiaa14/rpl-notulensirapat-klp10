<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Models\Transcript;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class TranscriptionService
{
    private const GEMINI_INLINE_MAX_BYTES = 18 * 1024 * 1024;

    public function activeDriver(): ?string
    {
        $configured = strtolower((string) config('services.transcription.driver', 'gemini'));
        $geminiReady = filled(config('services.gemini.api_key'));
        $openaiReady = filled(config('services.openai.api_key'));

        if ($configured === 'openai') {
            if ($openaiReady) {
                return 'openai';
            }

            return $geminiReady ? 'gemini' : null;
        }

        if ($geminiReady) {
            return 'gemini';
        }

        return $openaiReady ? 'openai' : null;
    }

    public function isConfigured(): bool
    {
        return $this->activeDriver() !== null;
    }

    /**
     * @return array{transcript: Transcript, meeting_note: MeetingNote|null}
     */
    public function transcribeAndSummarize(Meeting $meeting, bool $overwriteSummary = false): array
    {
        if (! $meeting->audio_path || ! Storage::disk('local')->exists($meeting->audio_path)) {
            throw new RuntimeException('Audio rapat belum diunggah.');
        }

        $driver = $this->activeDriver();
        if (! $driver) {
            throw new RuntimeException('Layanan transkripsi AI belum dikonfigurasi. Isi GEMINI_API_KEY atau OPENAI_API_KEY pada file .env.');
        }

        $transcript = Transcript::updateOrCreate(
            ['meeting_id' => $meeting->id],
            [
                'processing_status' => 'processing',
                'raw_text' => $meeting->transcript?->raw_text ?? '',
            ]
        );

        try {
            $bytes = Storage::disk('local')->get($meeting->audio_path);
            if ($bytes === null || $bytes === '') {
                throw new RuntimeException('Berkas audio kosong atau tidak dapat dibaca.');
            }

            $mimeType = $this->resolveMimeType($meeting->audio_path);

            $result = $driver === 'openai'
                ? $this->transcribeWithOpenAi($meeting, $bytes, $mimeType)
                : $this->transcribeWithGemini($meeting, $bytes, $mimeType);

            $rawText = trim((string) ($result['raw_text'] ?? ''));
            if ($rawText === '') {
                throw new RuntimeException('AI tidak menghasilkan teks transkrip dari audio.');
            }

            $normalizedText = trim((string) ($result['normalized_text'] ?? $rawText));
            $segments = $this->normalizeSegments($result['segments'] ?? []);

            $transcript->update([
                'raw_text' => $rawText,
                'normalized_text' => $normalizedText !== '' ? $normalizedText : $rawText,
                'segments' => $segments ?: null,
                'processing_status' => 'completed',
            ]);

            $summaryHtml = HtmlSanitizer::clean((string) ($result['summary_html'] ?? ''));
            if ($summaryHtml === '') {
                $summaryHtml = $this->paragraphsFromText($normalizedText !== '' ? $normalizedText : $rawText);
            }

            $existingNote = $meeting->meetingNote()->first();
            if (! $existingNote) {
                $existingNote = MeetingNote::create([
                    'meeting_id' => $meeting->id,
                    'summary' => $summaryHtml,
                    'status' => 'draft',
                ]);
            } elseif ($existingNote->status === 'draft' && ($overwriteSummary || trim(strip_tags((string) $existingNote->summary)) === '')) {
                $existingNote->update([
                    'summary' => $summaryHtml,
                ]);
            }

            return [
                'transcript' => $transcript->fresh(),
                'meeting_note' => $existingNote->fresh(),
            ];
        } catch (Throwable $e) {
            $transcript->update(['processing_status' => 'failed']);

            Log::warning('Gagal memproses transkripsi AI', [
                'meeting_id' => $meeting->id,
                'driver' => $driver,
                'error' => $e->getMessage(),
            ]);

            if ($e instanceof RuntimeException) {
                throw $e;
            }

            throw new RuntimeException('Gagal memproses transkripsi audio dengan AI: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array{raw_text: string, normalized_text: string, segments: array<int, array{start: float|null, end: float|null, text: string}>, summary_html: string}
     */
    private function transcribeWithGemini(Meeting $meeting, string $bytes, string $mimeType): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $uploadedFileName = null;

        try {
            if (strlen($bytes) > self::GEMINI_INLINE_MAX_BYTES) {
                $upload = $this->uploadToGeminiFilesApi($baseUrl, $apiKey, $bytes, $mimeType);
                $uploadedFileName = $upload['name'];
                $mediaPart = [
                    'fileData' => [
                        'mimeType' => $mimeType,
                        'fileUri' => $upload['uri'],
                    ],
                ];
            } else {
                $mediaPart = [
                    'inlineData' => [
                        'mimeType' => $mimeType,
                        'data' => base64_encode($bytes),
                    ],
                ];
            }

            $response = Http::timeout(180)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->post("{$baseUrl}/models/{$model}:generateContent", [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $this->buildGeminiPrompt($meeting)],
                                $mediaPart,
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (! $response->successful()) {
                $apiMsg = $response->json('error.message') ?? ('HTTP '.$response->status());
                throw new RuntimeException('Gemini API mengembalikan error: '.$apiMsg);
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = $this->decodeJsonText($text);

            return [
                'raw_text' => (string) ($decoded['raw_text'] ?? ''),
                'normalized_text' => (string) ($decoded['normalized_text'] ?? ($decoded['raw_text'] ?? '')),
                'segments' => is_array($decoded['segments'] ?? null) ? $decoded['segments'] : [],
                'summary_html' => (string) ($decoded['summary_html'] ?? ''),
            ];
        } finally {
            if ($uploadedFileName) {
                try {
                    Http::timeout(15)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->delete($baseUrl.'/'.ltrim($uploadedFileName, '/'));
                } catch (Throwable) {
                    // Abaikan kegagalan pembersihan file sementara di Gemini Files API.
                }
            }
        }
    }

    /**
     * @return array{name: string, uri: string}
     */
    private function uploadToGeminiFilesApi(string $baseUrl, string $apiKey, string $bytes, string $mimeType): array
    {
        $uploadUrl = str_contains($baseUrl, '/v1beta')
            ? str_replace('/v1beta', '/upload/v1beta/files?uploadType=media', $baseUrl)
            : $baseUrl.'/upload/v1beta/files?uploadType=media';

        $response = Http::timeout(180)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
            ->withBody($bytes, $mimeType)
            ->post($uploadUrl);

        if (! $response->successful()) {
            $apiMsg = $response->json('error.message') ?? ('HTTP '.$response->status());
            throw new RuntimeException('Gagal mengunggah audio ke Gemini Files API: '.$apiMsg);
        }

        $name = (string) data_get($response->json(), 'file.name', '');
        $uri = (string) data_get($response->json(), 'file.uri', '');

        if ($uri === '') {
            throw new RuntimeException('Respon Gemini Files API tidak menyertakan URI berkas.');
        }

        return ['name' => $name, 'uri' => $uri];
    }

    /**
     * @return array{raw_text: string, normalized_text: string, segments: array<int, array{start: float|null, end: float|null, text: string}>, summary_html: string}
     */
    private function transcribeWithOpenAi(Meeting $meeting, string $bytes, string $mimeType): array
    {
        $apiKey = (string) config('services.openai.api_key');
        $baseUrl = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
        $transcriptionModel = (string) config('services.openai.transcription_model', 'whisper-1');
        $summaryModel = (string) config('services.openai.summary_model', 'gpt-4o-mini');
        $filename = basename((string) $meeting->audio_path) ?: 'audio.webm';

        $sttResponse = Http::timeout(180)
            ->withToken($apiKey)
            ->attach('file', $bytes, $filename, ['Content-Type' => $mimeType])
            ->post("{$baseUrl}/audio/transcriptions", [
                'model' => $transcriptionModel,
                'language' => 'id',
                'response_format' => 'verbose_json',
            ]);

        if (! $sttResponse->successful()) {
            $apiMsg = $sttResponse->json('error.message') ?? ('HTTP '.$sttResponse->status());
            throw new RuntimeException('OpenAI Audio API mengembalikan error: '.$apiMsg);
        }

        $rawText = trim((string) ($sttResponse->json('text') ?? ''));
        $rawSegments = $sttResponse->json('segments');
        $segments = is_array($rawSegments) ? $rawSegments : [];

        if ($rawText === '') {
            throw new RuntimeException('OpenAI Audio API tidak mengembalikan teks transkrip.');
        }

        $chatResponse = Http::timeout(120)
            ->withToken($apiKey)
            ->post("{$baseUrl}/chat/completions", [
                'model' => $summaryModel,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Anda adalah asisten notulis rapat resmi berbahasa Indonesia. Balas HANYA dalam JSON valid.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $this->buildOpenAiSummaryPrompt($meeting, $rawText),
                    ],
                ],
            ]);

        if (! $chatResponse->successful()) {
            $apiMsg = $chatResponse->json('error.message') ?? ('HTTP '.$chatResponse->status());
            throw new RuntimeException('OpenAI Summary API mengembalikan error: '.$apiMsg);
        }

        $content = (string) data_get($chatResponse->json(), 'choices.0.message.content', '');
        $decoded = $this->decodeJsonText($content);

        return [
            'raw_text' => $rawText,
            'normalized_text' => (string) ($decoded['normalized_text'] ?? $rawText),
            'segments' => $segments,
            'summary_html' => (string) ($decoded['summary_html'] ?? ''),
        ];
    }

    private function buildGeminiPrompt(Meeting $meeting): string
    {
        $topics = is_array($meeting->topics) && count($meeting->topics)
            ? implode('; ', $meeting->topics)
            : '-';

        return <<<PROMPT
Transkripsikan rekaman audio rapat ini dalam Bahasa Indonesia secara akurat, lalu susun draf notulensi rapat yang rapi dan formal.

Konteks rapat:
- Judul: {$meeting->title}
- Lokasi: {$meeting->location}
- Pemimpin Rapat: {$meeting->meeting_leader}
- Notulis: {$meeting->notulis_display_name}
- Poin Inti Pembahasan: {$topics}

Kembalikan HANYA JSON valid dengan struktur persis berikut:
{
  "raw_text": "transkripsi mentah sesuai audio",
  "normalized_text": "transkripsi yang sudah dirapikan ejaan dan tanda bacanya",
  "segments": [
    {"start": 0.0, "end": 5.2, "text": "cuplikan kalimat"}
  ],
  "summary_html": "<p>Ringkasan pembukaan...</p><p><strong>Pembahasan Utama</strong></p><ul><li>Poin 1...</li></ul><p><strong>Kesimpulan & Tindak Lanjut</strong></p><ul><li>Keputusan...</li></ul>"
}

Aturan untuk summary_html: hanya gunakan tag <p>, <strong>, <em>, <ul>, <ol>, <li>, <br>. Jangan gunakan tag lain atau atribut class/id/style.
PROMPT;
    }

    private function buildOpenAiSummaryPrompt(Meeting $meeting, string $rawText): string
    {
        $topics = is_array($meeting->topics) && count($meeting->topics)
            ? implode('; ', $meeting->topics)
            : '-';

        return <<<PROMPT
Rapikan transkrip rapat berikut dan susun draf notulensi resmi dalam Bahasa Indonesia.

Konteks rapat:
- Judul: {$meeting->title}
- Lokasi: {$meeting->location}
- Pemimpin Rapat: {$meeting->meeting_leader}
- Notulis: {$meeting->notulis_display_name}
- Poin Inti Pembahasan: {$topics}

Transkrip mentah:
{$rawText}

Kembalikan HANYA JSON valid dengan kunci:
{
  "normalized_text": "teks transkrip yang dirapikan ejaan dan tanda bacanya",
  "summary_html": "<p>Ringkasan rapat terstruktur...</p>"
}

Aturan summary_html: hanya gunakan tag <p>, <strong>, <em>, <ul>, <ol>, <li>, <br>.
PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonText(string $text): array
    {
        $clean = trim($text);
        if (str_starts_with($clean, '```')) {
            $clean = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $clean);
        }

        $decoded = json_decode(trim($clean), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{.*\}/s', $clean, $matches)) {
            $decoded = json_decode($matches[0], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('Format respon JSON dari AI tidak valid.');
    }

    /**
     * @param  array<int, mixed>  $segments
     * @return array<int, array{start: float|null, end: float|null, text: string}>
     */
    private function normalizeSegments(array $segments): array
    {
        $normalized = [];

        foreach ($segments as $segment) {
            if (! is_array($segment)) {
                continue;
            }

            $text = trim((string) ($segment['text'] ?? ''));
            if ($text === '') {
                continue;
            }

            $normalized[] = [
                'start' => isset($segment['start']) && is_numeric($segment['start']) ? (float) $segment['start'] : null,
                'end' => isset($segment['end']) && is_numeric($segment['end']) ? (float) $segment['end'] : null,
                'text' => $text,
            ];
        }

        return $normalized;
    }

    private function paragraphsFromText(string $text): string
    {
        $lines = preg_split('/\R+/', trim($text)) ?: [];
        $paragraphs = array_filter(array_map('trim', $lines), fn (string $line): bool => $line !== '');

        return implode('', array_map(
            fn (string $line): string => '<p>'.e($line).'</p>',
            $paragraphs
        ));
    }

    private function resolveMimeType(string $path): string
    {
        $detected = Storage::disk('local')->mimeType($path);
        if (is_string($detected) && $detected !== '' && $detected !== 'application/octet-stream') {
            return $detected;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'm4a', 'mp4' => 'audio/mp4',
            'aac' => 'audio/aac',
            'ogg' => 'audio/ogg',
            default => 'audio/webm',
        };
    }
}
