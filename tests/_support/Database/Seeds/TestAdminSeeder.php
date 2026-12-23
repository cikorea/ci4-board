<?php

namespace Tests\Support\Database\Seeds;

use App\Database\Seeds\InitialSeeder;
use App\Models\Admin\AdminUserModel;
use CodeIgniter\Database\Seeder;

/**
 * 관리자 API 테스트용 시더 — 초기 데이터에 테스트 전용 관리자를 더한다.
 */
class TestAdminSeeder extends Seeder
{
    public const PASSWORD = 'test-only-password';

    public function run(): void
    {
        $this->call(InitialSeeder::class);

        $users = new AdminUserModel();
        $admin = $users->where('user_id', 'admin')->first();
        $row   = [
            'user_id'                => 'admin',
            'super_secured_password' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'name'                   => '관리자',
            'nickname'               => '관리자',
            'role'                   => 'superadmin',
            'status'                 => 1,
            'timestamp_insert'       => time(),
        ];

        $admin === null ? $users->insert($row) : $users->update((int) $admin['idx'], $row);
    }
}
