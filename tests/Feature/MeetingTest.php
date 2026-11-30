<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->patchJson('/meetings/' . $response->json('data.id'), [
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
}
