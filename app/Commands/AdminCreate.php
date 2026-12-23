<?php

namespace App\Commands;

use App\Models\Admin\AdminSessionModel;
use App\Models\Admin\AdminUserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * 관리자 패널 계정 생성·비밀번호 재발급
 *
 * 저장소에 고정 비밀번호를 두지 않도록 시더 대신 이 명령으로만 만든다.
 */
class AdminCreate extends BaseCommand
{
    protected $group       = 'Admin';
    protected $name        = 'admin:create';
    protected $description = '최고관리자를 만들고 무작위 비밀번호를 한 번만 출력합니다.';
    protected $usage       = 'admin:create <아이디> [--reset]';
    protected $arguments   = ['아이디' => '영문·숫자·밑줄 4~64자'];
    protected $options     = ['--reset' => '기존 관리자의 비밀번호를 새로 발급하고 발급된 토큰을 폐기'];

    public function run(array $params): int
    {
        $loginId = trim((string) ($params[0] ?? ''));

        if (preg_match('/^\w{4,64}$/D', $loginId) !== 1) {
            CLI::error('아이디를 영문·숫자·밑줄 4~64자로 지정하세요. 예: php spark admin:create myadmin');

            return EXIT_USER_INPUT;
        }

        $users = new AdminUserModel();
        $admin = $users->where('user_id', $loginId)->first();
        $reset = array_key_exists('reset', $params);

        if ($admin !== null && ! $reset) {
            CLI::error("이미 있는 관리자입니다: {$loginId}. 비밀번호를 새로 발급하려면 --reset 을 붙이세요.");

            return EXIT_USER_INPUT;
        }

        if ($admin === null && $reset) {
            CLI::error("없는 관리자입니다: {$loginId}. 새로 만들려면 --reset 을 빼세요.");

            return EXIT_USER_INPUT;
        }

        $password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $this->save($users, $admin, $loginId, password_hash($password, PASSWORD_BCRYPT));

        CLI::write("완료: {$loginId}", 'green');
        CLI::write("비밀번호(지금만 표시): {$password}");
        CLI::write('비밀번호 관리자에 바로 저장하세요. 잃어버리면 --reset 으로 다시 발급합니다.', 'yellow');

        return EXIT_SUCCESS;
    }

    /**
     * @param array<string, mixed>|null $admin
     */
    private function save(AdminUserModel $users, ?array $admin, string $loginId, string $hash): void
    {
        if ($admin === null) {
            $users->insert([
                'user_id'                => $loginId,
                'super_secured_password' => $hash,
                'name'                   => '관리자',
                'nickname'               => '관리자',
                'role'                   => 'superadmin',
                'status'                 => 1,
                'timestamp_insert'       => time(),
                'client_ip_insert'       => '127.0.0.1',
            ]);

            return;
        }

        $users->update((int) $admin['idx'], ['super_secured_password' => $hash, 'timestamp_update' => time()]);
        (new AdminSessionModel())->where('admin_idx', $admin['idx'])->set('revoked', 1)->update();
    }
}
