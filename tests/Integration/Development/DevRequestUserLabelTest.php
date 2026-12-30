<?php

namespace Tests\Integration\Development;

use PHPUnit\Framework\Attributes\DataProvider;

use codesaur\Template\MemoryTemplate;

use Dashboard\Development\DevRequestController;

use Tests\Support\IntegrationTestCase;

/**
 * Нэр, овгоо бөглөөгүй хэрэглэгч хүсэлтийн жагсаалт, дэлгэрэнгүй, e-mail дээр
 * хоосон биш, "username (email)" хэлбэрээр харагдах ёстой. PHP (userLabel) ба
 * SQL (userLabelSql) хувилбар ижил үр дүн өгнө.
 */
class DevRequestUserLabelTest extends IntegrationTestCase
{
    public static function users(): array
    {
        return [
            'full name'  => ['Бат', 'Дорж', 'bat@example.com', 'Бат Дорж'],
            'first only' => ['Бат', null, 'bat@example.com', 'Бат'],
            'last only'  => ['', 'Дорж', 'bat@example.com', 'Дорж'],
            'null names' => [null, null, 'bat@example.com', 'bat01 (bat@example.com)'],
            'blank names' => ['', ' ', 'bat@example.com', 'bat01 (bat@example.com)'],
            'no email'   => [null, null, null, 'bat01'],
        ];
    }

    #[DataProvider('users')]
    public function testLabelIsTheSameInPhpAndSql(?string $first, ?string $last, ?string $email, string $expected): void
    {
        $user = ['id' => 1, 'username' => 'bat01', 'first_name' => $first, 'last_name' => $last, 'email' => $email];
        $this->assertSame($expected, $this->call('userLabel', $user));

        $stmt = static::$pdo->prepare(
            'SELECT ' . $this->call('userLabelSql', 'u') . ' AS label FROM ' .
            '(SELECT 1 AS id, :username AS username, :first_name AS first_name, :last_name AS last_name, :email AS email) u'
        );
        unset($user['id']);
        $stmt->execute($user);
        $this->assertSame($expected, $stmt->fetchColumn());
    }

    public function testMissingUserIsNull(): void
    {
        $stmt = static::$pdo->query(
            'SELECT ' . $this->call('userLabelSql', 'u') . ' AS label FROM (SELECT 1 AS uid) t ' .
            "LEFT JOIN (SELECT 2 AS id, 'x' AS username, 'x' AS first_name, 'x' AS last_name, 'x' AS email) u ON t.uid = u.id"
        );
        $this->assertNull($stmt->fetchColumn());
    }

    public function testCreateFormOptionFallsBackToUsername(): void
    {
        $source = (string) \file_get_contents(
            \dirname(__DIR__, 3) . '/application/dashboard/development/devrequest-create.html'
        );
        $this->assertSame(2, \preg_match_all('/<option value="\{\{ user\.id \}\}">.*<\/option>/', $source, $matches));
        foreach ($matches[0] as $option) {
            $template = new MemoryTemplate($option, ['user' => [
                'id' => 1, 'username' => 'bat01', 'first_name' => null, 'last_name' => null, 'email' => 'bat@example.com'
            ]]);
            $this->assertSame('<option value="1">bat01 (bat@example.com)</option>', $template->output());
        }
    }

    private function call(string $method, mixed $argument): mixed
    {
        $reflection = new \ReflectionClass(DevRequestController::class);
        return $reflection->getMethod($method)->invoke($reflection->newInstanceWithoutConstructor(), $argument);
    }
}
