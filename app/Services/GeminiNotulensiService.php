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

class GeminiNotulensiService
{
    private const INLINE_MAX_BYTES = 15 * 1024 * 1024;

    private const HTTP_TIMEOUT_SECONDS = 600;

    private const MAKASSAR_SYSTEM_INSTRUCTION = 'Audio ini adalah rekaman rapat di Makassar, Sulawesi Selatan, yang menggunakan Bahasa Indonesia sehari-hari dengan dialek dan partikel khas Makassar (seperti: ji, mi, ki, pi, mo, bedeng, tabe, dll.). Pahami konteks pembicaraan dan istilah lokal secara akurat. Tulis hasil transkrip ucapan asli pada field `transkrip_mentah`, namun pada seluruh field ringkasan notulensi (`poin_pembahasan`, `isi_notulensi`, `kesimpulan`, `tindak_lanjut`), ubah kalimat percakapan tersebut menjadi Bahasa Indonesia formal dan baku (EYD) yang layak untuk dokumen resmi instansi tanpa menghilangkan inti keputusan.';

    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    /**
     * Memproses file audio meeting menjadi transkrip terstruktur dan draf notulensi resmi.
     *
     * @return array{
     *     transcript: Transcript,
     *     meeting_note: MeetingNote|null,
     *     structured: array{
     *         transkrip_mentah: string,
     *         transkrip_rapi: string,
     *         poin_pembahasan: array<int, string>,
     *         isi_notulensi: string,
     *         kesimpulan: array<int, string>,
     *         tindak_lanjut: array<int, string>
     *     }
     * }
     */
    public function processMeetingAudio(Meeting $meeting, bool $overwriteSummary = false): array
    {
        if (! $meeting->audio_path || ! Storage::disk('local')->exists($meeting->audio_path)) {
            throw new RuntimeException('Audio rapat belum diunggah.');
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY belum dikonfigurasi pada berkas .env.');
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
            $parsed = $this->processAudioBytes($meeting, $bytes, $mimeType);

            $rawText = trim($parsed['transkrip_mentah']);
            if ($rawText === '') {
                throw new RuntimeException('Gemini AI tidak menghasilkan teks transkrip dari audio.');
            }

            $normalizedText = trim($parsed['transkrip_rapi']) !== ''
                ? trim($parsed['transkrip_rapi'])
                : $rawText;

            $transcript->update([
                'raw_text' => $rawText,
                'normalized_text' => $normalizedText,
                'processing_status' => 'completed',
            ]);

            if ((! is_array($meeting->topics) || count($meeting->topics) === 0) && count($parsed['poin_pembahasan']) > 0) {
                $meeting->update(['topics' => $parsed['poin_pembahasan']]);
            }

            $summaryHtml = HtmlSanitizer::clean($this->buildFormalSummaryHtml($parsed));
            if ($summaryHtml === '') {
                $summaryHtml = $this->paragraphsFromText($normalizedText);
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
                'structured' => $parsed,
            ];
        } catch (Throwable $e) {
            $transcript->update(['processing_status' => 'failed']);

            Log::warning('Gagal memproses transkripsi audio melalui Gemini API', [
                'meeting_id' => $meeting->id,
                'error' => $e->getMessage(),
            ]);

            if ($e instanceof RuntimeException) {
                throw $e;
            }

            throw new RuntimeException('Gagal memproses transkripsi audio dengan Gemini AI: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Mengirim byte audio ke Gemini REST API dan mengembalikan struktur JSON sesuai schema notulensi.
     *
     * @return array{
     *     transkrip_mentah: string,
     *     transkrip_rapi: string,
     *     poin_pembahasan: array<int, string>,
     *     isi_notulensi: string,
     *     kesimpulan: array<int, string>,
     *     tindak_lanjut: array<int, string>
     * }
     */
    public function processAudioBytes(Meeting $meeting, string $bytes, string $mimeType): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        $model = (string) config('services.gemini.model');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY belum dikonfigurasi pada berkas .env.');
        }

        $uploadedFileName = null;

        try {
            if (strlen($bytes) > self::INLINE_MAX_BYTES) {
                $upload = $this->uploadToFilesApi($baseUrl, $apiKey, $bytes, $mimeType);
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

            $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->post("{$baseUrl}/models/{$model}:generateContent", [
                    'systemInstruction' => [
                        'parts' => [
                            ['text' => self::MAKASSAR_SYSTEM_INSTRUCTION],
                        ],
                    ],
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $this->buildUserPrompt($meeting)],
                                $mediaPart,
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->responseSchema(),
                    ],
                ]);

            if (! $response->successful()) {
                $apiMsg = $response->json('error.message') ?? ('HTTP '.$response->status());
                throw new RuntimeException('Gemini API mengembalikan error: '.$apiMsg);
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $finishReason = (string) data_get($response->json(), 'candidates.0.finishReason', '');

            // tanpa isi teks: log hanya untuk memantau panjang & alasan berhenti
            Log::info('Gemini selesai', [
                'meeting_id' => $meeting->id,
                'model' => $model,
                'finishReason' => $finishReason,
                'usage' => data_get($response->json(), 'usageMetadata'),
                'text_length' => strlen($text),
            ]);

            if ($finishReason === 'MAX_TOKENS') {
                throw new RuntimeException('Jawaban AI terpotong karena melebihi batas panjang output. Audio terlalu panjang untuk diproses sekaligus.');
            }

            if (in_array($finishReason, ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT'], true)) {
                throw new RuntimeException('Jawaban AI diblokir oleh Gemini (alasan: '.$finishReason.').');
            }

            $decoded = $this->decodeJsonText($text);

            return [
                'transkrip_mentah' => trim((string) ($decoded['transkrip_mentah'] ?? '')),
                'transkrip_rapi' => trim((string) ($decoded['transkrip_rapi'] ?? ($decoded['transkrip_mentah'] ?? ''))),
                'poin_pembahasan' => $this->normalizeStringList($decoded['poin_pembahasan'] ?? []),
                'isi_notulensi' => trim((string) ($decoded['isi_notulensi'] ?? '')),
                'kesimpulan' => $this->normalizeStringList($decoded['kesimpulan'] ?? []),
                'tindak_lanjut' => $this->normalizeStringList($decoded['tindak_lanjut'] ?? []),
            ];
        } finally {
            if ($uploadedFileName) {
                try {
                    Http::timeout(15)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->delete($baseUrl.'/'.ltrim($uploadedFileName, '/'));
                } catch (Throwable) {
                    // Abaikan kegagalan pembersihan berkas sementara di Gemini File API.
                }
            }
        }
    }

    /**
     * @param  array{
     *     transkrip_mentah: string,
     *     transkrip_rapi: string,
     *     poin_pembahasan: array<int, string>,
     *     isi_notulensi: string,
     *     kesimpulan: array<int, string>,
     *     tindak_lanjut: array<int, string>
     * }  $parsed
     */
    public function buildFormalSummaryHtml(array $parsed): string
    {
        $parts = [];

        if ($parsed['isi_notulensi'] !== '') {
            $parts[] = $this->paragraphsFromText($parsed['isi_notulensi']);
        }

        if (count($parsed['poin_pembahasan']) > 0) {
            $parts[] = '<p><strong>Pokok Pembahasan</strong></p>';
            $parts[] = $this->orderedListFromItems($parsed['poin_pembahasan']);
        }

        if (count($parsed['kesimpulan']) > 0) {
            $parts[] = '<p><strong>Kesimpulan</strong></p>';
            $parts[] = $this->orderedListFromItems($parsed['kesimpulan']);
        }

        if (count($parsed['tindak_lanjut']) > 0) {
            $parts[] = '<p><strong>Tindak Lanjut</strong></p>';
            $parts[] = $this->orderedListFromItems($parsed['tindak_lanjut']);
        }

        return implode('', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    private function responseSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'transkrip_mentah' => ['type' => 'STRING'],
                'transkrip_rapi' => ['type' => 'STRING'],
                'poin_pembahasan' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
                'isi_notulensi' => ['type' => 'STRING'],
                'kesimpulan' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
                'tindak_lanjut' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
            ],
            'required' => [
                'transkrip_mentah',
                'poin_pembahasan',
                'isi_notulensi',
                'kesimpulan',
                'tindak_lanjut',
            ],
        ];
    }

    private function buildUserPrompt(Meeting $meeting): string
    {
        $topics = is_array($meeting->topics) && count($meeting->topics) > 0
            ? implode('; ', $meeting->topics)
            : '-';

        return <<<PROMPT
Proses rekaman audio rapat berikut menjadi transkrip dan ringkasan notulensi resmi sesuai skema JSON yang ditentukan.

Informasi rapat:
- Judul / Agenda Rapat: {$meeting->title}
- Lokasi: {$meeting->location}
- Pemimpin Rapat: {$meeting->meeting_leader}
- Notulis: {$meeting->notulis_display_name}
- Agenda Awal: {$topics}

Petunjuk pengisian field JSON:
1. `transkrip_mentah`: tuliskan transkrip percakapan asli sesuai ucapan pembicara dalam audio.
2. `transkrip_rapi`: tuliskan versi transkrip yang dirapikan tanda baca dan ejaannya namun tetap mempertahankan alur ucapan.
3. `poin_pembahasan`: daftar pokok pembahasan rapat dalam Bahasa Indonesia baku (EYD).
4. `isi_notulensi`: uraian pembahasan rapat secara lengkap, runtut, dan formal dalam beberapa paragraf (pisahkan antarparagraf dengan baris baru).
5. `kesimpulan`: daftar keputusan atau kesimpulan utama rapat dalam Bahasa Indonesia baku (EYD).
6. `tindak_lanjut`: daftar rencana aksi/tindak lanjut beserta penanggung jawab atau batas waktu bila disebutkan dalam audio.
7. Transkripsikan SELURUH audio dari awal sampai akhir. Rapat dapat diskors atau hening beberapa saat lalu dilanjutkan kembali; jangan berhenti pada bagian tersebut. Jangan menambahkan kata penutup seperti "Selesai" yang tidak diucapkan dalam audio.
PROMPT;
    }

    /**
     * @return array{name: string, uri: string}
     */
    private function uploadToFilesApi(string $baseUrl, string $apiKey, string $bytes, string $mimeType): array
    {
        $uploadUrl = str_contains($baseUrl, '/v1beta')
            ? str_replace('/v1beta', '/upload/v1beta/files?uploadType=media', $baseUrl)
            : $baseUrl.'/upload/v1beta/files?uploadType=media';

        $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
            ->withBody($bytes, $mimeType)
            ->post($uploadUrl);

        if (! $response->successful()) {
            $apiMsg = $response->json('error.message') ?? ('HTTP '.$response->status());
            throw new RuntimeException('Gagal mengunggah audio ke Gemini File API: '.$apiMsg);
        }

        $name = (string) data_get($response->json(), 'file.name', '');
        $uri = (string) data_get($response->json(), 'file.uri', '');

        if ($uri === '') {
            throw new RuntimeException('Respon Gemini File API tidak menyertakan URI berkas.');
        }

        return ['name' => $name, 'uri' => $uri];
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

        throw new RuntimeException('Format respon JSON dari Gemini API tidak valid.');
    }

    /**
     * @return array<int, string>
     */
    private function normalizeStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            $text = trim((string) $item);
            if ($text !== '') {
                $result[] = $text;
            }
        }

        return $result;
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

    /**
     * @param  array<int, string>  $items
     */
    private function orderedListFromItems(array $items): string
    {
        $lis = implode('', array_map(
            fn (string $item): string => '<li>'.e($item).'</li>',
            $items
        ));

        return '<ol>'.$lis.'</ol>';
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