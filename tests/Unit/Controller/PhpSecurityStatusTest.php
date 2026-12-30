<?php

namespace Tests\Unit\Controller;

use Tests\Support\RaptorTestCase;

use Dashboard\Home\PhpSecurityStatus;

/**
 * PhpSecurityStatus - PHP хувилбарын засвартай эсэхийг салбар бүрээр зөв ялгаж,
 * түр хамгаалалтын ini тохиргоог бичлэгээс үл хамааран зөв харьцуулна.
 */
class PhpSecurityStatusTest extends RaptorTestCase
{
    public function testVulnerableVersions(): void
    {
        /* Өмнөх зөвлөмжийн (2026-11-19) засвартай хувилбарууд шинэ зөвлөмжид эмзэг */
        foreach (['8.2.12', '8.2.36', '8.3.37', '8.4.28', '8.5.13', '8.6.0', '8.1.33', '7.4.33'] as $v) {
            $this->assertFalse(PhpSecurityStatus::check($v)['patched'], $v);
        }
        $this->assertSame('8.2.37', PhpSecurityStatus::check('8.2.12')['required']);
        $this->assertSame('8.4.29', PhpSecurityStatus::check('8.4.1')['required']);
        $this->assertSame('8.2.37', PhpSecurityStatus::check('8.1.33')['required']);
        $this->assertSame('8.6.1', PhpSecurityStatus::check('8.6.0')['required']);
    }

    public function testPatchedVersions(): void
    {
        foreach (['8.2.37', '8.2.40', '8.3.38', '8.4.29', '8.5.14', '8.6.1', '8.7.0', '8.3.38-cl1'] as $v) {
            $status = PhpSecurityStatus::check($v);
            $this->assertTrue($status['patched'], $v);
        }
        $this->assertNull(PhpSecurityStatus::check('8.7.0')['required']);
    }

    public function testDistributionBackports(): void
    {
        /* Ubuntu-ийн засвартай багц upstream хувилбараа хадгална (8.3.6 < 8.3.38) */
        foreach (['8.1.2-1ubuntu2.32', '8.3.6-0ubuntu0.24.04.15', '8.3.6-0ubuntu0.24.04.16', '8.3.6-0ubuntu0.24.04.15+esm1', '8.5.4-0ubuntu1.9', '8.5.4-0ubuntu1.10', '8.5.9-0ubuntu2.5'] as $v) {
            $status = PhpSecurityStatus::check($v);
            $this->assertTrue($status['patched'], $v);
            $this->assertTrue($status['backport'], $v);
            $this->assertSame($v, $status['package']);
        }
        /* Өмнөх зөвлөмжийн backport-ууд шинэ зөвлөмжид эмзэг; 22.04-ийн .30, .31-д CVE-2026-150728-ийн засвар дутуу */
        foreach (['8.1.2-1ubuntu2.30', '8.1.2-1ubuntu2.31', '8.3.6-0ubuntu0.24.04.14', '8.3.6-0ubuntu0.24.04', '8.5.4-0ubuntu1.8', '8.5.9-0ubuntu2.4'] as $v) {
            $this->assertFalse(PhpSecurityStatus::check($v)['patched'], $v);
        }
        /* Шаардлагатай хувилбар нь upstream биш, дистрибьюторын засвартай багц */
        $this->assertSame('8.3.6-0ubuntu0.24.04.15', PhpSecurityStatus::check('8.3.6-0ubuntu0.24.04.5')['required']);

        /* PHP_VERSION-д залгаасгүй build - багцын хувилбарыг тусад нь өгнө */
        $this->assertTrue(PhpSecurityStatus::check('8.3.6', '8.3.6-0ubuntu0.24.04.15')['patched']);
        $this->assertFalse(PhpSecurityStatus::check('8.3.6', '')['patched']);
        /* Ажиллаж буй хувилбартай таарахгүй багц (өөр PHP) тооцогдохгүй */
        $this->assertFalse(PhpSecurityStatus::check('8.3.5', '8.3.6-0ubuntu0.24.04.15')['patched']);
        /* Суурь яг таарах ёстой */
        $this->assertNull(PhpSecurityStatus::backportFixed('8.5.4-0ubuntu10.1'));
        /* Debian upstream засвартай хувилбар руу шилждэг - PATCHED-ээр танигдана */
        $status = PhpSecurityStatus::check('8.2.37-1~deb12u1');
        $this->assertTrue($status['patched']);
        $this->assertFalse($status['backport']);
    }

    public function testRuntimeReportsSapiAndMitigationSettings(): void
    {
        $status = PhpSecurityStatus::check();
        $this->assertSame(\PHP_SAPI, $status['sapi']);
        /* Энэ PHP-д байгаа тохиргоо л шалгагдана (fatal_error_backtraces - зөвхөн 8.5+) */
        $present = \array_values(\array_filter(
            \array_keys(PhpSecurityStatus::MITIGATION),
            static fn(string $key): bool => \ini_get($key) !== false
        ));
        $this->assertSame($present, \array_keys($status['ini']));
        $this->assertSame(
            \PHP_VERSION_ID >= 80500,
            \array_key_exists('fatal_error_backtraces', $status['ini'])
        );
        $this->assertSame(
            !\in_array(false, \array_column($status['ini'], 'ok'), true),
            $status['mitigated']
        );
    }

    public function testJitBufferEmpty(): void
    {
        foreach (['0', '', '0M', ' 0 '] as $v) {
            $this->assertTrue(PhpSecurityStatus::jitBufferEmpty($v), \var_export($v, true));
        }
        foreach (['64M', '128M', '1', '67108864'] as $v) {
            $this->assertFalse(PhpSecurityStatus::jitBufferEmpty($v), $v);
        }
    }

    public function testIniMatchesBooleanSpellings(): void
    {
        foreach (['', '0', 'Off', 'off', 'false', 'No'] as $v) {
            $this->assertTrue(PhpSecurityStatus::iniMatches($v, 'Off'), \var_export($v, true));
        }
        foreach (['1', 'On', 'on', 'true'] as $v) {
            $this->assertFalse(PhpSecurityStatus::iniMatches($v, 'Off'), $v);
        }
        foreach (['1', 'On', 'on'] as $v) {
            $this->assertTrue(PhpSecurityStatus::iniMatches($v, 'On'), $v);
        }
        $this->assertFalse(PhpSecurityStatus::iniMatches('', 'On'));
        /* On/Off биш утгыг яг тэнцүү мөрөөр */
        $this->assertTrue(PhpSecurityStatus::iniMatches('-1', '-1'));
        $this->assertFalse(PhpSecurityStatus::iniMatches('128M', '-1'));
        $this->assertFalse(PhpSecurityStatus::iniMatches('', '-1'));
        $this->assertTrue(PhpSecurityStatus::iniMatches('disable', 'disable'));
        $this->assertFalse(PhpSecurityStatus::iniMatches('tracing', 'disable'));
    }
}
