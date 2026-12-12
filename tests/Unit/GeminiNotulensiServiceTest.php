<?php

namespace Tests\Unit;

use App\Models\Meeting;
use App\Models\User;
use App\Services\GeminiNotulensiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class GeminiNotulensiServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createMeetingWithAudio(): Meeting
    {
        $user = User::factory()->create();
        $path = 'meetings/1/audio/rapat-makassar.wav';
        Storage::disk('local')->put($path, "RIFF\x24\x00\x00\x00WAVEfmt ");

        return Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Koordinasi Makassar',
            'location' => 'Ruang Rapat BRIDA',
            'meeting_leader' => 'Kepala Badan',
            'audio_path' => $path,
            'topics' => [],
        ]);
    }

    public function test_it_sends_makassar_system_instruction_and_json_schema_and_persists_formal_summary(): void
    {
        Storage::fake('local');
        config()->set('services.gemini.api_key', 'test-gemini-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        $meeting = $this->createMeetingWithAudio();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'transkrip_mentah' => 'Tabe pak, jadi mi itu anggarannya, kita jalankan mo minggu depan bedeng.',
                                        'transkrip_rapi' => 'Permisi Pak, anggarannya sudah disetujui dan akan kita jalankan minggu depan.',
                                        'poin_pembahasan' => [
                                            'Persetujuan anggaran program inovasi daerah',
                                        ],
                                        'isi_notulensi' => "Rapat membahas kesiapan pelaksanaan program inovasi daerah.\nAnggaran kegiatan telah disepakati untuk direalisasikan pada minggu depan.",
                                        'kesimpulan' => [
                                            'Anggaran program inovasi daerah resmi disetujui.',
                                        ],
                                        'tindak_lanjut' => [
                                            'Tim pelaksana memulai kegiatan pada minggu depan.',
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = app(GeminiNotulensiService::class);
        $result = $service->processMeetingAudio($meeting);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();
            $systemText = (string) data_get($body, 'systemInstruction.parts.0.text', '');
            $mimeType = data_get($body, 'generationConfig.responseMimeType');
            $required = data_get($body, 'generationConfig.responseSchema.required', []);

            return str_contains($request->url(), 'gemini-2.5-flash:generateContent')
                && str_contains($systemText, 'ji, mi, ki, pi, mo, bedeng, tabe')
                && $mimeType === 'application/json'
                && $required === [
                    'transkrip_mentah',
                    'poin_pembahasan',
                    'isi_notulensi',
                    'kesimpulan',
                    'tindak_lanjut',
                ];
        });

        $this->assertSame('completed', $result['transcript']->processing_status);
        $this->assertStringContainsString('jadi mi itu anggarannya', $result['transcript']->raw_text);
        $this->assertNotNull($result['meeting_note']);
        $this->assertStringContainsString('Pokok Pembahasan', $result['meeting_note']->summary);
        $this->assertStringContainsString('Kesimpulan', $result['meeting_note']->summary);
        $this->assertStringContainsString('Tindak Lanjut', $result['meeting_note']->summary);
        $this->assertSame(['Persetujuan anggaran program inovasi daerah'], $meeting->fresh()->topics);
    }

    public function test_it_marks_transcript_failed_when_gemini_returns_error(): void
    {
        Storage::fake('local');
        config()->set('services.gemini.api_key', 'test-gemini-key');

        $meeting = $this->createMeetingWithAudio();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'API error'],
            ], 500),
        ]);

        $service = app(GeminiNotulensiService::class);

        $this->expectException(RuntimeException::class);

        try {
            $service->processMeetingAudio($meeting);
        } finally {
            $this->assertDatabaseHas('transcripts', [
                'meeting_id' => $meeting->id,
                'processing_status' => 'failed',
            ]);
        }
    }
}
