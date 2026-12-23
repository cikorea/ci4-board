<?php

use App\Database\Migrations\InvalidateSeededAdminPassword;
use App\Database\Migrations\InvalidateSeededMemberPassword;
use App\Database\Seeds\InitialSeeder;
use App\Models\Admin\AdminSessionModel;
use App\Models\Admin\AdminUserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;

/**
 * 고정 비밀번호 없이 관리자를 만드는 명령과, 예전 시드 비밀번호 무효화
 *
 * @internal
 */
final class AdminCreateTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use StreamFilterTrait;

    private const LEAKED_PASSWORD = 'admin1234';

    protected $migrate = false;
    protected $refresh = false;

    private string $loginId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginId = 'cmd_' . bin2hex(random_bytes(5));
    }

    protected function tearDown(): void
    {
        (new AdminUserModel())->like('user_id', 'cmd_', 'after')->delete();
        parent::tearDown();
    }

    public function testCreatesSuperadminWithPrintedPassword(): void
    {
        command("admin:create {$this->loginId}");

        $admin = $this->admin($this->loginId);
        $this->assertSame('superadmin', $admin['role']);
        $this->assertTrue(password_verify($this->printedPassword(), $admin['super_secured_password']));
    }

    public function testExistingAdminNeedsResetOption(): void
    {
        $this->insertAdmin($this->loginId, 'current-password');

        command("admin:create {$this->loginId}");

        $this->assertTrue(password_verify('current-password', $this->admin($this->loginId)['super_secured_password']));
    }

    public function testResetReissuesPasswordAndRevokesTokens(): void
    {
        $this->insertAdmin($this->loginId, 'current-password');
        $token = $this->issueToken($this->loginId);

        command("admin:create {$this->loginId} --reset");

        $this->assertTrue(password_verify($this->printedPassword(), $this->admin($this->loginId)['super_secured_password']));
        $this->assertNull((new AdminSessionModel())->findValid($token), '재발급 전 토큰이 살아 있다');
    }

    public function testMigrationLocksOnlyLeakedPassword(): void
    {
        $safe = $this->loginId . '_safe';
        $this->insertAdmin($this->loginId, self::LEAKED_PASSWORD);
        $this->insertAdmin($safe, 'changed-password');
        $token = $this->issueToken($this->loginId);

        require_once APPPATH . 'Database/Migrations/2026-12-23-000001_InvalidateSeededAdminPassword.php';
        (new InvalidateSeededAdminPassword(\Config\Database::forge('tests')))->up();

        $this->assertFalse(password_verify(self::LEAKED_PASSWORD, $this->admin($this->loginId)['super_secured_password']));
        $this->assertTrue(password_verify('changed-password', $this->admin($safe)['super_secured_password']));
        $this->assertNull((new AdminSessionModel())->findValid($token), '유출된 계정의 토큰이 살아 있다');
    }

    public function testMigrationLocksSeededMember(): void
    {
        $this->db->table('tb_users')->where('user_id', 'admin')->delete();
        $this->db->table('tb_users')->insert([
            'user_id' => 'admin', 'super_secured_password' => password_hash(self::LEAKED_PASSWORD, PASSWORD_BCRYPT),
            'level'   => 1, 'group_idx' => 2, 'name' => '관리자', 'nickname' => '관리자', 'email' => 'admin@example.com',
            'timezone' => '+09', 'status' => 1, 'timestamp_insert' => time(), 'client_ip_insert' => '127.0.0.1',
        ]);

        require_once APPPATH . 'Database/Migrations/2026-12-23-000002_InvalidateSeededMemberPassword.php';
        (new InvalidateSeededMemberPassword(\Config\Database::forge('tests')))->up();

        $hash = $this->db->table('tb_users')->where('user_id', 'admin')->get()->getRow()->super_secured_password;
        $this->db->table('tb_users')->where('user_id', 'admin')->delete();
        $this->assertFalse(password_verify(self::LEAKED_PASSWORD, $hash));
    }

    public function testInitialSeederCreatesNoAdmin(): void
    {
        $before = (new AdminUserModel())->countAllResults();

        ob_start();
        \Config\Database::seeder('tests')->setSilent(true)->call(InitialSeeder::class);
        ob_end_clean();

        $this->assertSame($before, (new AdminUserModel())->countAllResults());
        $this->assertSame(0, $this->db->table('tb_users')->where('user_id', 'admin')->countAllResults());
    }

    private function insertAdmin(string $loginId, string $password): void
    {
        (new AdminUserModel())->insert([
            'user_id' => $loginId, 'super_secured_password' => password_hash($password, PASSWORD_BCRYPT),
            'role'    => 'superadmin', 'status' => 1,
        ]);
    }

    private function issueToken(string $loginId): string
    {
        $token = bin2hex(random_bytes(16));
        (new AdminSessionModel())->store((int) $this->admin($loginId)['idx'], 'access', $token, time() + 3600, '127.0.0.1');

        return $token;
    }

    /** @return array<string, mixed> */
    private function admin(string $loginId): array
    {
        return (array) (new AdminUserModel())->where('user_id', $loginId)->first();
    }

    private function printedPassword(): string
    {
        $output = (string) preg_replace('/\e\[[0-9;]*m/', '', $this->getStreamFilterBuffer());
        $this->assertSame(1, preg_match('/표시\): (\S+)/', $output, $match), $output);

        return $match[1];
    }
}
