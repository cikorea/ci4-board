<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 예전 시더가 서비스 DB 에 함께 만든 admin 회원의 공개된 비밀번호를 잠근다.
 */
class InvalidateSeededMemberPassword extends Migration
{
    private const LEAKED_PASSWORD = 'admin1234';

    protected $DBGroup = 'default';

    public function getDBGroup(): ?string
    {
        return ENVIRONMENT === 'testing' ? null : $this->DBGroup;
    }

    public function up(): void
    {
        // 시더가 만든 아이디만 본다. 전 회원의 해시를 검증하면 배포가 멈춘다.
        $member = $this->db->table('tb_users')->select('idx, super_secured_password')
            ->where('user_id', 'admin')->get()->getRowArray();

        if ($member === null || ! password_verify(self::LEAKED_PASSWORD, (string) $member['super_secured_password'])) {
            return;
        }

        $this->db->table('tb_users_token')->where('user_idx', $member['idx'])->update(['revoked' => 1]);
        $this->db->table('tb_users')->where('idx', $member['idx'])->update([
            'super_secured_password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT),
        ]);
    }

    public function down(): void
    {
        // 공개된 비밀번호를 되살리지 않는다.
    }
}
