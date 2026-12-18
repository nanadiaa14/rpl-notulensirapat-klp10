<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\MeetingNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_create_a_meeting_with_a_free_text_notulis(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/meetings', [
            'title' => 'Rapat evaluasi',
            'location' => 'Ruang rapat',
            'meeting_leader' => 'Pimpinan rapat',
            'notulis_name' => 'Notulis tamu',
            'topics' => ['Evaluasi program'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.notulis_name', 'Notulis tamu');

        $this->assertDatabaseHas('meetings', [
            'title' => 'Rapat evaluasi',
            'notulis_name' => 'Notulis tamu',
            'notulis_id' => $user->id,
        ]);

        $this->patchJson('/meetings/'.$response->json('data.id'), [
            'notulis_name' => 'Notulis diperbarui',
        ])->assertOk()
            ->assertJsonPath('data.notulis_name', 'Notulis diperbarui');

        $this->assertDatabaseHas('meetings', [
            'id' => $response->json('data.id'),
            'notulis_name' => 'Notulis diperbarui',
        ]);
    }

    public function test_meeting_validation_messages_are_in_indonesian(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/meetings', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.title.0', 'Judul rapat wajib diisi.')
            ->assertJsonPath('errors.location.0', 'Lokasi rapat wajib diisi.')
            ->assertJsonPath('errors.meeting_leader.0', 'Pemimpin rapat wajib diisi.')
            ->assertJsonPath('errors.notulis_name.0', 'Nama notulis wajib diisi.')
            ->assertJsonPath('errors.topics.0', 'Daftar poin inti pembahasan wajib diisi.');
    }

    public function test_policy_blocks_unrelated_user_and_allows_assigned_notulis(): void
    {
        $creator = User::factory()->create();
        $notulis = User::factory()->create();
        $stranger = User::factory()->create();

        $meeting = Meeting::create([
            'created_by' => $creator->id,
            'notulis_id' => $notulis->id,
            'notulis_name' => $notulis->name,
            'title' => 'Rapat Internal',
            'location' => 'Aula',
            'meeting_leader' => 'Kepala Bidang',
            'topics' => ['Topik 1'],
        ]);

        $this->actingAs($stranger)->getJson('/meetings/'.$meeting->id)->assertForbidden();
        $this->actingAs($notulis)->getJson('/meetings/'.$meeting->id)->assertOk();
        $this->actingAs($creator)->getJson('/meetings/'.$meeting->id)->assertOk();
    }

    public function test_finalized_meeting_cannot_be_updated_or_deleted(): void
    {
        $user = User::factory()->create();

        $meeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Final',
            'location' => 'Ruang A',
            'meeting_leader' => 'Ketua',
            'topics' => ['Topik A'],
        ]);

        MeetingNote::create([
            'meeting_id' => $meeting->id,
            'summary' => '<p>Hasil rapat</p>',
            'status' => 'finalized',
            'signed_at' => now(),
        ]);

        $this->actingAs($user)
            ->patchJson('/meetings/'.$meeting->id, ['title' => 'Ubah Judul'])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->deleteJson('/meetings/'.$meeting->id)
            ->assertUnprocessable();
    }

    public function test_audio_upload_supports_record_upload_overnight_stream_and_delete(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $meeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat Audio',
            'location' => 'Ruang B',
            'meeting_leader' => 'Pimpinan',
            'topics' => ['Audio test'],
        ]);

        $wavHeader = "RIFF\x24\x00\x00\x00WAVEfmt \x10\x00\x00\x00\x01\x00\x01\x00\x44\xac\x00\x00\x88\x58\x01\x00\x02\x00\x10\x00data\x00\x00\x00\x00";

        // Jalur record berdurasi singkat (< 1 menit)
        $recordFile = UploadedFile::fake()->createWithContent('rekaman.wav', $wavHeader);
        $this->actingAs($user)->post('/meetings/'.$meeting->id.'/audio', [
            'audio' => $recordFile,
            'source' => 'record',
            'recorded_start_at' => '2026-12-01T10:00:05Z',
            'recorded_end_at' => '2026-12-01T10:00:25Z',
            'audio_duration' => 20,
        ])->assertOk()
            ->assertJsonPath('data.audio_duration', 20);

        $meeting->refresh();
        Storage::disk('local')->assertExists($meeting->audio_path);
        $this->actingAs($user)->get('/meetings/'.$meeting->id.'/audio')->assertOk();

        // Jalur upload melewati tengah malam (23:00 -> 01:00)
        $uploadFile = UploadedFile::fake()->createWithContent('rapat-malam.wav', $wavHeader);
        $this->actingAs($user)->post('/meetings/'.$meeting->id.'/audio', [
            'audio' => $uploadFile,
            'source' => 'upload',
            'meeting_date' => '2026-12-01',
            'time_start' => '23:00',
            'time_end' => '01:00',
        ])->assertOk()
            ->assertJsonPath('data.audio_duration', 7200);

        // Hapus audio
        $this->actingAs($user)->deleteJson('/meetings/'.$meeting->id.'/audio')->assertOk();
        $meeting->refresh();
        $this->assertNull($meeting->audio_path);
    }

    public function test_dashboard_and_archive_support_drafts_logout_form_and_like_escaping(): void
    {
        $user = User::factory()->create();

        $draftMeeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat 100% Draft',
            'location' => 'Ruang Rapat',
            'meeting_leader' => 'Pak Budi',
            'topics' => ['Draft topik'],
        ]);

        $finalMeeting = Meeting::create([
            'created_by' => $user->id,
            'notulis_id' => $user->id,
            'notulis_name' => $user->name,
            'title' => 'Rapat 50% Selesai',
            'location' => 'Ruang Utama',
            'meeting_leader' => 'Ibu Sari',
            'meeting_date' => '2026-11-30 09:00:00',
            'time_start' => '09:00',
            'time_end' => '10:00',
            'audio_duration' => null,
            'topics' => ['Final topik'],
        ]);

        MeetingNote::create([
            'meeting_id' => $finalMeeting->id,
            'summary' => '<p>Notulen final</p>',
            'status' => 'finalized',
            'signed_at' => now(),
        ]);

        $this->actingAs($user)->get('/buat-notulen')
            ->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('Draft Notulensi Terbaru')
            ->assertSee('Rapat 100% Draft');

        // Default archive (finalized): literal % tidak mencocokkan semua judul
        $this->actingAs($user)->get('/riwayat-notulensi?q=50%25')
            ->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('Rapat 50% Selesai')
            ->assertDontSee('Rapat 100% Draft')
            ->assertDontSee('| 1m');

        // Tab draft menampilkan draft dengan tombol Lanjutkan & Hapus
        $this->actingAs($user)->get('/riwayat-notulensi?status=draft')
            ->assertOk()
            ->assertSee('Rapat 100% Draft')
            ->assertSee('Lanjutkan')
            ->assertSee('Hapus')
            ->assertDontSee('Rapat 50% Selesai');

        // Hapus draft
        $this->actingAs($user)->deleteJson('/meetings/'.$draftMeeting->id)->assertOk();
        $this->assertDatabaseMissing('meetings', ['id' => $draftMeeting->id]);
    }
}
