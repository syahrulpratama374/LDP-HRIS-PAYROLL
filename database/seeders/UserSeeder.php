<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Akun Super Admin + akun per-role (legacy) di luar bagan organisasi LDP 2026.
 * Idempoten & terisolasi dari LdpStrukturSeeder:
 * - hanya menyentuh email miliknya sendiri (tidak ada yang berakhiran sama dengan akun struktur),
 * - password hanya diisi saat akun pertama kali dibuat (tidak me-reset password yang sudah diganti).
 */
class UserSeeder extends Seeder
{
    public const PASSWORD_DEFAULT = 'password123';

    /** email => [nama, username, role_id] */
    public const AKUN = [
        'admin@ldp.co.id' => ['Syahrul Pratama', 'syahrul.admin', 1],
        'direktur@ldp.co.id' => ['Direktur LDP', 'direktur', 2],
        'hrd@ldp.co.id' => ['HRD LDP', 'hrd', 3],
        'finance@ldp.co.id' => ['Finance LDP', 'finance', 4],
        'spv@ldp.co.id' => ['Supervisor Cabang', 'spv', 5],
    ];

    public function run(): void
    {
        foreach (self::AKUN as $email => [$nama, $username, $roleId]) {
            $this->sinkronUser($email, $nama, $username, $roleId, self::PASSWORD_DEFAULT);
        }
    }

    private function sinkronUser(string $email, string $nama, string $username, int $roleId, string $password): User
    {
        $user = User::firstOrNew(['email' => $email]);
        $user->fill(['name' => $nama, 'username' => $username, 'role_id' => $roleId]);
        if (! $user->exists) {
            $user->password = Hash::make($password);
            $user->email_verified_at = now();
        }
        $user->save();

        return $user;
    }
}
