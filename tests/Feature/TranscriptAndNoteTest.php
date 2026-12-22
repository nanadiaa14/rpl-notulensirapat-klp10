<?php

namespace Tests\Feature;

use App\Jobs\ProcessMeetingAudio;
use App\Models\Transcript;
use App\Services\TranscriptionService;
use Illuminate\Support\Facades\Queue;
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
                                        'transkrip_mentah' => 'Tabe halo semua, kita mulai mi rapatnya.',
                                        'transkrip_rapi' => 'Halo semua, rapat dimulai.',
                                        'poin_pembahasan' => ['Pembukaan dan sinkronisasi program'],
                                        'isi_notulensi' => 'Seluruh peserta rapat menyepakati pelaksanaan program sesuai jadwal.',
                                        'kesimpulan' => ['Program disepakati bersama.'],
                                        'tindak_lanjut' => ['Menyusun jadwal pelaksanaan minggu depan.'],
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
            ->assertAccepted()
            ->assertJsonPath('data.transcript.processing_status', 'completed')
            ->assertJsonPath('data.transcript.raw_text', 'Tabe halo semua, kita mulai mi rapatnya.')
            ->assertJsonPath('data.transcript.normalized_text', 'Halo semua, rapat dimulai.');

        $note = $meeting->meetingNote()->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString('Program disepakati bersama.', $note->summary);
        $this->assertStringContainsString('Kesimpulan', $note->summary);
        $this->assertStringContainsString('Tindak Lanjut', $note->summary);
    }

    public function test_upload_audio_with_auto_transcribe_runs_gemini_and_saves_transcript_and_note(): void
    {
        Storage::fake('local');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        $user = User::factory()->create();
        $meeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Upload Auto AI',
            'location' => 'Aula BRIDA',
            'meeting_leader' => 'Kepala Badan',
            'topics' => ['Evaluasi triwulan'],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'transkrip_mentah' => 'Bagus mi hasilnya bedeng.',
                                        'transkrip_rapi' => 'Hasil evaluasi sudah baik.',
                                        'poin_pembahasan' => ['Evaluasi triwulan'],
                                        'isi_notulensi' => 'Capaian kinerja triwulan berjalan sesuai target.',
                                        'kesimpulan' => ['Target triwulan tercapai.'],
                                        'tindak_lanjut' => ['Laporan diserahkan ke pimpinan.'],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $wavHeader = "RIFF\x24\x00\x00\x00WAVEfmt \x10\x00\x00\x00\x01\x00\x01\x00\x44\xac\x00\x00\x88\x58\x01\x00\x02\x00\x10\x00data\x00\x00\x00\x00";
        $audioFile = UploadedFile::fake()->createWithContent('rapat.wav', $wavHeader);

        $this->actingAs($user)->post('/meetings/'.$meeting->id.'/audio', [
            'audio' => $audioFile,
            'source' => 'upload',
            'meeting_date' => '2026-12-12',
            'time_start' => '09:00',
            'time_end' => '10:00',
            'auto_transcribe' => '1',
        ])->assertOk()
            ->assertJsonPath('ai_queued', true);

            $transcript = $meeting->transcript()->first();
            $this->assertSame('completed', $transcript->processing_status);
            $this->assertSame('Bagus mi hasilnya bedeng.', $transcript->raw_text);

        $note = $meeting->meetingNote()->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString('Target triwulan tercapai.', $note->summary);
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
            ->assertAccepted()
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
            ->assertAccepted()
            ->assertJsonPath('data.transcript.processing_status', 'failed');

        $this->assertStringContainsString('Quota exceeded', $meeting->transcript()->first()->processing_error);
    }

    public function test_note_sanitization_finalize_docx_export_and_transkrip_dom_structure(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);

        // Cek halaman transkrip: ada logout form, @page A4 2cm 2.5cm, tata letak cetak resmi, dan hierarki tombol
        $transkripView = $this->actingAs($user)->get('/transkrip-notulensi/'.$meeting->id);
        $transkripView->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('size: A4;')
            ->assertSee('margin: 2cm 2.5cm;')
            ->assertSee('NOTULENSI RAPAT')
            ->assertSee('Agenda Rapat')
            ->assertSee('Hari / Tanggal')
            ->assertSee('Pimpinan Rapat')
            ->assertSee('border-[#701A1E]', false)
            ->assertSee('bg-rose-700', false)
            ->assertSee('bg-[#1E40AF]', false)
            ->assertSee('Draft belum disimpan');

        $html = $transkripView->getContent();
        $beforeFinalisasi = strstr($html, 'TAMPILAN 2: FINALISASI', true);
        $this->assertNotFalse($beforeFinalisasi);
        $this->assertStringContainsString('Edit Notulensi', $beforeFinalisasi);
        $this->assertStringContainsString('Simpan Notulensi', $beforeFinalisasi);
        $this->assertStringContainsString('Finalisasi', $beforeFinalisasi);
        $this->assertStringNotContainsString('Unduh PDF', $beforeFinalisasi);
        $this->assertStringNotContainsString('Unduh Word', $beforeFinalisasi);

        $tampilanSelesai = strstr($html, 'TAMPILAN 3: PREVIEW LAYAR NOTULENSI FINAL');
        $this->assertNotFalse($tampilanSelesai);
        $this->assertStringContainsString('Unduh PDF', $tampilanSelesai);
        $this->assertStringContainsString('Unduh Word', $tampilanSelesai);
        $this->assertStringContainsString('hasSignedFinalNote()', $tampilanSelesai);

        // Simpan catatan dengan HTML berbahaya
        $noteRes = $this->actingAs($user)->postJson('/meetings/'.$meeting->id.'/note', [
            'summary' => '<p style="text-align: justify; color: red;" onclick="evil()">Hasil <b>rapat</b> penting.</p><script>bad()</script>',
        ])->assertCreated();

        $noteId = $noteRes->json('data.id');
        $this->assertSame('<p style="text-align: justify">Hasil <b>rapat</b> penting.</p>', $noteRes->json('data.summary'));

        // Unduh Word sebelum tanda tangan & finalisasi ditolak
        $this->actingAs($user)
            ->get('/meetings/'.$meeting->id.'/note/'.$noteId.'/docx')
            ->assertStatus(422);

        // Upload tanda tangan
        $sigFile = UploadedFile::fake()->image('ttd.png', 200, 80);
        $this->actingAs($user)
            ->post('/meetings/'.$meeting->id.'/note/'.$noteId.'/signature', ['signature' => $sigFile])
            ->assertOk();

        // Unduh Word setelah upload tanda tangan tapi sebelum finalisasi tetap ditolak
        $this->actingAs($user)
            ->get('/meetings/'.$meeting->id.'/note/'.$noteId.'/docx')
            ->assertStatus(422);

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

        $bytes = $docxRes->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $bytes);

        $note = MeetingNote::findOrFail($noteId);
        $this->assertNotNull($note->docx_path);
        Storage::disk('local')->assertExists($note->docx_path);

        // Download ulang memakai file tersimpan, bukan generate ulang (SRS 3.2.10)
        Storage::disk('local')->put($note->docx_path, 'PENANDA-FILE-LAMA');
        $ulang = $this->actingAs($user)
            ->get('/meetings/'.$meeting->id.'/note/'.$noteId.'/docx')
            ->assertOk();
        $this->assertSame('PENANDA-FILE-LAMA', $ulang->streamedContent());

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdfRes = $this->actingAs($user)
                ->get('/meetings/'.$meeting->id.'/note/'.$noteId.'/pdf')
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdfRes->streamedContent());
            Storage::disk('local')->assertExists($note->fresh()->pdf_path);
        }

        // Halaman detail menampilkan tautan unduh Word, format cetak resmi, dan hierarki tombol kontras
        $this->actingAs($user)
            ->get(route('notulensi.detail', $meeting))
            ->assertOk()
            ->assertSee(route('notulensi.docx', [$meeting, $note]), false)
            ->assertSee('size: A4;')
            ->assertSee('margin: 2cm 2.5cm;')
            ->assertSee('NOTULENSI RAPAT')
            ->assertSee('Agenda Rapat')
            ->assertSee('bg-rose-700', false)
            ->assertSee('bg-[#1E40AF]', false);
    }

    public function test_detail_view_hides_export_buttons_when_signature_is_missing(): void
    {
        $user = User::factory()->create();
        $meeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Tanpa Tanda Tangan',
            'location' => 'Ruang BRIDA',
            'meeting_leader' => 'Kepala BRIDA',
            'topics' => ['Evaluasi'],
        ]);

        $note = MeetingNote::create([
            'meeting_id' => $meeting->id,
            'summary' => '<p>Isi notulensi</p>',
            'status' => 'finalized',
            'signed_at' => now(),
            'signature_path' => null,
        ]);

        $this->actingAs($user)
            ->get(route('notulensi.detail', $meeting))
            ->assertOk()
            ->assertDontSee('Unduh PDF')
            ->assertDontSee('Unduh Word')
            ->assertDontSee(route('notulensi.docx', [$meeting, $note]), false);

        $this->actingAs($user)
            ->get(route('notulensi.docx', [$meeting, $note]))
            ->assertStatus(422);
    }

    public function test_progress_stepper_renders_on_create_transkrip_and_detail_pages_with_print_hiding(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notulensi.create'))
            ->assertOk()
            ->assertSee('Progres penyusunan notulensi')
            ->assertSee('no-print print:hidden', false)
            ->assertSee('Agenda')
            ->assertSee('Judul, lokasi, &amp; poin pembahasan', false)
            ->assertSee('Audio')
            ->assertSee('Rekam atau unggah rekaman')
            ->assertSee('Draft')
            ->assertSee('Tinjau dan edit hasil AI')
            ->assertSee('Final')
            ->assertSee('Tanda tangan &amp; unduh dokumen', false)
            ->assertSee('id="tahap-agenda"', false)
            ->assertSee('id="tahap-audio"', false);

        $meeting = $this->createMeetingWithAudio($user);

        $this->actingAs($user)
            ->get(route('notulensi.transkrip', $meeting))
            ->assertOk()
            ->assertSee('Progres penyusunan notulensi')
            ->assertSee('no-print print:hidden', false)
            ->assertSee('Agenda')
            ->assertSee('Judul, lokasi, &amp; poin pembahasan', false)
            ->assertSee('Audio')
            ->assertSee('Rekam atau unggah rekaman')
            ->assertSee('Draft')
            ->assertSee('Tinjau dan edit hasil AI')
            ->assertSee('Final')
            ->assertSee('Tanda tangan &amp; unduh dokumen', false)
            ->assertSee('id="tahap-draft-editor"', false);

        $sigPath = 'meetings/'.$meeting->id.'/signatures/ttd.png';
        Storage::disk('local')->put($sigPath, 'png-bytes');

        $note = MeetingNote::create([
            'meeting_id' => $meeting->id,
            'summary' => '<p>Hasil rapat final</p>',
            'status' => 'finalized',
            'signed_at' => now(),
            'signature_path' => $sigPath,
        ]);

        $this->actingAs($user)
            ->get(route('notulensi.detail', $meeting))
            ->assertOk()
            ->assertSee('Progres penyusunan notulensi')
            ->assertSee('no-print print:hidden', false)
            ->assertSee('Agenda')
            ->assertSee('Judul, lokasi, &amp; poin pembahasan', false)
            ->assertSee('Audio')
            ->assertSee('Rekam atau unggah rekaman')
            ->assertSee('Draft')
            ->assertSee('Tinjau dan edit hasil AI')
            ->assertSee('Final')
            ->assertSee('Tanda tangan &amp; unduh dokumen', false)
            ->assertSee('href="#bagian-agenda"', false)
            ->assertSee('href="#bagian-draft"', false)
            ->assertSee('href="#bagian-final"', false);

        $note->update(['signature_path' => null]);

        $this->actingAs($user)
            ->get(route('notulensi.detail', $meeting))
            ->assertOk()
            ->assertSee('aria-current="step"', false)
            ->assertDontSee('Unduh PDF')
            ->assertDontSee('Unduh Word');
    }

    public function test_ai_generate_is_queued_and_rejects_duplicate_while_running(): void
    {
        Queue::fake();
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);
   
        config()->set('services.transcription.driver', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
   
        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript/generate')
            ->assertAccepted()
            ->assertJsonPath('data.transcript.processing_status', 'pending');
   
        Queue::assertPushed(ProcessMeetingAudio::class, fn ($job) => $job->meeting->is($meeting));
   
        $this->actingAs($user)
            ->postJson('/meetings/'.$meeting->id.'/transcript/generate')
            ->assertStatus(409);
   
        Queue::assertPushed(ProcessMeetingAudio::class, 1);
    }
   
    public function test_job_retries_before_marking_failed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);
        Transcript::create(['meeting_id' => $meeting->id, 'raw_text' => '', 'processing_status' => 'pending']);
   
        config()->set('services.transcription.driver', 'openai');
        config()->set('services.openai.api_key', 'fake-openai-key');
        Http::fake(['https://api.openai.com/*' => Http::response(['error' => ['message' => 'Timeout']], 500)]);
   
        $job = (new ProcessMeetingAudio($meeting))->withFakeQueueInteractions();
        $job->handle(app(TranscriptionService::class));
   
        $job->assertReleased(60);
        $transcript = $meeting->transcript()->first();
        $this->assertSame('pending', $transcript->processing_status);
        $this->assertStringContainsString('mencoba ulang', $transcript->processing_error);
    }

    public function test_job_switches_to_fallback_model_when_primary_is_busy(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);
        Transcript::create(['meeting_id' => $meeting->id, 'raw_text' => '', 'processing_status' => 'pending']);

        config()->set('services.transcription.driver', 'gemini');
        config()->set('services.gemini.api_key', 'fake-gemini-key');
        config()->set('services.gemini.model', 'model-utama');
        config()->set('services.gemini.fallback_models', ['model-cadangan']);

        Http::fake([
            '*/models/model-utama:*' => Http::response(['error' => ['message' => 'This model is currently experiencing high demand.']], 503),
            '*/models/model-cadangan:*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'transkrip_mentah' => 'teks dari model cadangan',
                            'transkrip_rapi' => 'Teks dari model cadangan.',
                            'poin_pembahasan' => ['Agenda'],
                            'isi_notulensi' => 'Isi dari model cadangan.',
                            'kesimpulan' => ['Selesai.'],
                            'tindak_lanjut' => ['Tidak ada.'],
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $job = (new ProcessMeetingAudio($meeting))->withFakeQueueInteractions();
        $job->handle(app(TranscriptionService::class));

        $job->assertNotReleased();
        $transcript = $meeting->transcript()->first();
        $this->assertSame('completed', $transcript->processing_status);
        $this->assertSame('teks dari model cadangan', $transcript->raw_text);
        $this->assertNull($transcript->processing_error);
        $this->assertSame('model-utama', config('services.gemini.model'));
    }

    public function test_job_fails_immediately_on_permanent_error(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $meeting = $this->createMeetingWithAudio($user);
        Transcript::create(['meeting_id' => $meeting->id, 'raw_text' => '', 'processing_status' => 'pending']);

        config()->set('services.transcription.driver', 'gemini');
        config()->set('services.gemini.api_key', 'kunci-salah');
        config()->set('services.gemini.model', 'model-utama');
        config()->set('services.gemini.fallback_models', ['model-cadangan']);

        Http::fake([
            '*' => Http::response(['error' => ['message' => 'API key not valid. Please pass a valid API key.']], 400),
        ]);

        $job = (new ProcessMeetingAudio($meeting))->withFakeQueueInteractions();
        $job->handle(app(TranscriptionService::class));

        $job->assertNotReleased();
        $this->assertSame('failed', $meeting->transcript()->first()->processing_status);
        Http::assertSentCount(1);
    }

    public function test_scheduled_command_requeues_only_transient_failures(): void
    {
        Queue::fake();
        Storage::fake('local');
        $user = User::factory()->create();

        $sementara = $this->createMeetingWithAudio($user);
        $permanen = $this->createMeetingWithAudio($user);

        $t1 = Transcript::create(['meeting_id' => $sementara->id, 'raw_text' => '', 'processing_status' => 'failed', 'processing_error' => 'Gemini API mengembalikan error: high demand']);
        $t2 = Transcript::create(['meeting_id' => $permanen->id, 'raw_text' => '', 'processing_status' => 'failed', 'processing_error' => 'GEMINI_API_KEY belum dikonfigurasi pada berkas .env.']);
        Transcript::whereIn('id', [$t1->id, $t2->id])->update(['updated_at' => now()->subHour()]);

        $this->artisan('notulensi:retry-failed')->assertSuccessful();

        Queue::assertPushed(ProcessMeetingAudio::class, 1);
        Queue::assertPushed(ProcessMeetingAudio::class, fn ($job) => $job->meeting->is($sementara));
        $this->assertSame('pending', $t1->fresh()->processing_status);
        $this->assertSame('failed', $t2->fresh()->processing_status);

        // batas harian: setelah 3 kali tidak diantrekan lagi
        foreach (range(1, 3) as $_) {
            Transcript::whereKey($t1->id)->update(['processing_status' => 'failed', 'updated_at' => now()->subHour()]);
            $this->artisan('notulensi:retry-failed')->run();
        }
        Queue::assertPushed(ProcessMeetingAudio::class, 3);
    }
}
