<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 예전 시더의 공개된 비밀번호를 아직 쓰는 관리자 계정을 잠근다 (admin DB)
 * php spark migrate -g admin
 *
 * 잠긴 계정은 php spark admin:create <아이디> --reset 으로 되살린다.
 */
class InvalidateSeededAdminPassword extends Migration
{
    private const LEAKED_PASSWORD = 'admin1234';

    public function getDBGroup(): ?string
    {
        // 테스트 환경에서는 tests 그룹(ci4_board_test)에서 실행
        return ENVIRONMENT === 'testing' ? null : 'admin';
    }

    public function up(): void
    {
        $db     = ENVIRONMENT === 'testing' ? $this->db : \Config\Database::connect('admin');
        $admins = $db->table('tb_admin_users')->select('idx, super_secured_password')->get()->getResultArray();

        foreach ($admins as $admin) {
            if (! password_verify(self::LEAKED_PASSWORD, (string) $admin['super_secured_password'])) {
                continue;
            }

            // 토큰부터 폐기한다. 반대로 하면 중간에 실패했을 때 재실행이 이 계정을 건너뛴다.
            $db->table('tb_admin_session')->where('admin_idx', $admin['idx'])->update(['revoked' => 1]);
            $db->table('tb_admin_users')->where('idx', $admin['idx'])->update([
                'super_secured_password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT),
                'timestamp_update'       => time(),
            ]);
        }
    }

    public function down(): void
    {
        // 공개된 비밀번호를 되살리지 않는다.
    }
}
