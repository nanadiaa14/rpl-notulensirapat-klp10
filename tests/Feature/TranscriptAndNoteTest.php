<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TranscriptAndNoteTest extends TestCase
{
    use RefreshDatabase;

    private function createMeetingWithAudio(User $user, string $ext = 'wav'): Meeting
    {
        $path = 'meetings/test/audio/sample.'.$ext;
        Storage::disk('local')->put($path, "RIFF\x24\x00\x00\x00WAVEfmt ");

        return Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Koordinasi AI',
            'location' => 'Ruang BRIDA',
            'meeting_leader' => 'Kepala BRIDA',
            'meeting_date' => '2026-12-01 09:00:00',
            'time_start' => '09:00',
            'time_end' => '10:30',
            'audio_path' => $path,
            'audio_duration' => 5400,
            'topics' => ['Sinkronisasi program', 'Anggaran Q1'],
        ]);
    }

    public function test_transcript_store_rejects_finalized_meeting_and_returns_409_on_duplicate(): void
    {
        $user = User::factory()->create();

        $meeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Transkrip',
            'location' => 'Ruang 1',
            'meeting_leader' => 'Pimpinan',
            'topics' => ['Agenda'],
        ]);

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript', ['raw_text' => 'Teks awal'])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript', ['raw_text' => 'Duplikat'])
            ->assertStatus(409);

        MeetingNote::create([
            'meeting_id' => $meeting->id,
            'summary' => '<p>Final</p>',
            'status' => 'finalized',
            'signed_at' => now(),
        ]);

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript', ['raw_text' => 'Setelah final'])
            ->assertUnprocessable();
    }

    public function test_ai_generate_requires_api_key(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);

        config()->set('services.gemini.api_key', null);
        config()->set('services.openai.api_key', null);

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript/generate')
            ->assertUnprocessable();
    }

    public function test_ai_generate_with_gemini_creates_transcript_and_sanitized_draft_note(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);

        config()->set('services.transcription.driver', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'raw_text' => 'halo semua rapat dimulai',
                                        'normalized_text' => 'Halo semua, rapat dimulai.',
                                        'segments' => [
                                            ['start' => 0.0, 'end' => 3.5, 'text' => 'Halo semua, rapat dimulai.'],
                                        ],
                                        'summary_html' => '<p><strong>Pembukaan</strong></p><script>alert(1)</script><ul><li>Program disepakati.</li></ul>',
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript/generate')
            ->assertOk()
            ->assertJsonPath('data.transcript.processing_status', 'completed')
            ->assertJsonPath('data.transcript.normalized_text', 'Halo semua, rapat dimulai.');

        $note = $meeting->meetingNote()->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString('Program disepakati.', $note->summary);
        $this->assertStringNotContainsString('<script>', $note->summary);
    }

    public function test_ai_generate_with_openai_can_overwrite_existing_draft_note(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);

        MeetingNote::create([
            'meeting_id' => $meeting->id,
            'summary' => '<p>Draf lama</p>',
            'status' => 'draft',
        ]);

        config()->set('services.transcription.driver', 'openai');
        config()->set('services.openai.api_key', 'fake-openai-key');

        Http::fake([
            'https://api.openai.com/v1/audio/transcriptions' => Http::response([
                'text' => 'teks whisper openai',
                'segments' => [
                    ['start' => 0, 'end' => 4, 'text' => 'teks whisper openai'],
                ],
            ], 200),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'normalized_text' => 'Teks Whisper OpenAI.',
                                'summary_html' => '<p>Ringkasan OpenAI terbaru.</p>',
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript/generate', ['overwrite_summary' => true])
            ->assertOk()
            ->assertJsonPath('data.transcript.raw_text', 'teks whisper openai')
            ->assertJsonPath('data.meeting_note.summary', '<p>Ringkasan OpenAI terbaru.</p>');
    }

    public function test_ai_generate_marks_transcript_failed_when_provider_errors(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);

        config()->set('services.transcription.driver', 'openai');
        config()->set('services.openai.api_key', 'fake-openai-key');

        Http::fake([
            'https://api.openai.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 500),
        ]);

        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript/generate')
            ->assertStatus(502)
            ->assertJsonPath('data.transcript.processing_status', 'failed');
    }

    public function test_note_sanitization_finalize_docx_export_and_transkrip_dom_structure(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);

        // Cek halaman transkrip sebelum finalisasi: ada logout form, dan tombol selesai ada di dalam x-show="mode === 'selesai'"
        $transkripView = $this->actingAs($user)->get('/transkrip-notulensi/'.$meeting->id);
        $transkripView->assertOk()
            ->assertSee('action="'.route('logout').'"', false);

        $htmlBody = $transkripView->getContent();
        $selesaiPos = strpos($htmlBody, 'x-show="mode === \'selesai\'"');
        $unduhDocxPos = strpos($htmlBody, 'unduhDocx()');
        $this->assertNotFalse($selesaiPos);
        $this->assertNotFalse($unduhDocxPos);
        $this->assertGreaterThan($selesaiPos, $unduhDocxPos);

        // Simpan catatan dengan HTML berbahaya
        $noteRes = $this->actingAs($user)->postJson('/meetings/'.$meeting->id.'/note', [
            'summary' => '<p style="text-align: justify; color: red;" onclick="evil()">Hasil <b>rapat</b> penting.</p><script>bad()</script>',
        ])->assertCreated();

        $noteId = $noteRes->json('data.id');
        $this->assertSame('<p style="text-align: justify">Hasil <b>rapat</b> penting.</p>', $noteRes->json('data.summary'));

        // Upload tanda tangan
        $sigFile = UploadedFile::fake()->image('ttd.png', 200, 80);
        $this->actingAs($user)
            ->post('/meetings/'.$meeting->id.'/note/'.$noteId.'/signature', ['signature' => $sigFile])
            ->assertOk();

        $this->actingAs($user)
            ->get('/meetings/'.$meeting->id.'/note/'.$noteId.'/signature')
            ->assertOk();

        // Finalisasi
        $finalizeRes = $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/note/'.$noteId.'/finalize')
            ->assertOk()
            ->assertJsonPath('data.status', 'finalized');

        $this->assertNotEmpty($finalizeRes->json('signed_date_label'));

        // Unduh Word (.docx)
        $docxRes = $this->actingAs($user)
            ->get('/meetings/'.$meeting->id.'/note/'.$noteId.'/docx')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $bytes = $docxRes->getContent();
        $this->assertStringStartsWith("PK\x03\x04", $bytes);

        $note = MeetingNote::findOrFail($noteId);
        $this->assertNotNull($note->docx_path);
        Storage::disk('local')->assertExists($note->docx_path);

        // Halaman detail menampilkan tautan unduh Word
        $this->actingAs($user)
            ->get(route('notulensi.detail', $meeting))
            ->assertOk()
            ->assertSee(route('notulensi.docx', [$meeting, $note]), false);
    }
}
