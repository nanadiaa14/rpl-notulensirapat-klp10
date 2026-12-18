<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_uses_expected_field_names_and_active_account_copy(): void
    {
        $response = $this->get('/register');

        $response->assertOk()
            ->assertSee('name="nip"', false)
            ->assertSee('name="nomor_hp"', false)
            ->assertDontSee('name="identity_number"', false)
            ->assertDontSee('name="whatsapp"', false)
            ->assertDontSee('kode OTP email')
            ->assertDontSee('berstatus <strong class="font-semibold text-amber-950">Pending</strong>', false);
    }

    public function test_user_can_register_with_nip_and_nomor_hp_and_login_immediately(): void
    {
        $response = $this->post('/register', [
            'name' => '  Budi Santoso  ',
            'username' => 'budi_s',
            'nip' => '199102032020011002',
            'unit' => 'Bidang Inovasi',
            'email' => 'budi@example.com',
            'nomor_hp' => '081234567899',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia123',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'username' => 'budi_s',
            'nip' => '199102032020011002',
            'nomor_hp' => '081234567899',
            'status' => 'active',
        ]);

        $this->post('/login', [
            'login' => 'budi@example.com',
            'password' => 'Rahasia123',
        ])->assertRedirect(route('notulensi.create'));

        $this->assertAuthenticated();
    }

    public function test_register_validation_errors_are_returned_on_invalid_input(): void
    {
        $this->from('/register')
            ->post('/register', [
                'name' => '',
                'username' => 'invalid username!',
                'nip' => '',
                'unit' => '',
                'email' => 'bukan-email',
                'nomor_hp' => '',
                'password' => 'short',
                'password_confirmation' => 'mismatch',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name', 'username', 'nip', 'unit', 'email', 'nomor_hp', 'password']);
    }

    public function test_user_can_login_with_email_numeric_nip_formatted_nip_username_and_numeric_username(): void
    {
        $userA = User::factory()->create([
            'email' => 'pegawai@example.com',
            'nip' => '198805062015011001',
            'username' => 'pegawai_a',
            'password' => 'Password123',
            'status' => 'active',
        ]);

        foreach (['pegawai@example.com', '198805062015011001', 'pegawai_a'] as $identifier) {
            $this->post('/login', [
                'login' => $identifier,
                'password' => 'Password123',
            ])->assertRedirect(route('notulensi.create'));

            $this->assertAuthenticatedAs($userA);
            $this->post('/logout')->assertRedirect(route('login'));
            $this->assertGuest();
        }

        $userB = User::factory()->create([
            'nip' => '1990-0101-2020',
            'username' => '99887766',
            'password' => 'Password123',
            'status' => 'active',
        ]);

        foreach (['1990-0101-2020', '99887766'] as $identifier) {
            $this->post('/login', [
                'login' => $identifier,
                'password' => 'Password123',
            ])->assertRedirect(route('notulensi.create'));

            $this->assertAuthenticatedAs($userB);
            $this->post('/logout')->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'username' => 'nonaktif',
            'password' => 'Password123',
            'status' => 'inactive',
        ]);

        $this->from('/')->post('/login', [
            'login' => 'nonaktif',
            'password' => 'Password123',
        ])->assertRedirect('/')
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }
}
