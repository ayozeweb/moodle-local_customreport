<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for the throttling of failed web service authentications.
 *
 * @package    local_customreport
 * @category   test
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport;

use local_customreport\sepe\security;
use local_customreport\sepe\service;
use local_customreport\sepe\throttle;

/**
 * Tests for the throttle.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(throttle::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(security::class)]
final class throttle_test extends \advanced_testcase {
    /** @var string Address of the administration. */
    const ADMINISTRATION = '192.0.2.10';

    /** @var string Address of somebody else. */
    const ATTACKER = '203.0.113.5';

    /** @var int Any moment. */
    const NOW = 1800000000;

    /**
     * Prepare credentials and explicit limits.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        security::save_credential('SEPE', 'sepe', 's3cret-pass');
        set_config('ws_lockoutthreshold', 3, 'local_customreport');
        set_config('ws_lockoutipthreshold', 6, 'local_customreport');
        set_config('ws_lockoutwindow', 600, 'local_customreport');
        set_config('ws_lockoutduration', 900, 'local_customreport');
    }

    /**
     * Send obtenerListaAcciones.
     *
     * @param string $password
     * @param string $ip
     * @param int $now
     * @param string $username
     * @return array
     */
    private function send(string $password, string $ip, int $now = self::NOW, string $username = 'sepe'): array {
        $xml = file_get_contents(__DIR__ . '/fixtures/ws/obtenerListaAcciones.xml');
        $xml = str_replace(['>sepe<', '>s3cret-pass<'], [">$username<", ">$password<"], $xml);
        return service::handle($xml, $ip, $now);
    }

    /**
     * Fail several times.
     *
     * @param int $times
     * @param string $ip
     * @param int $now
     * @param string $username
     */
    private function fail_times(int $times, string $ip, int $now = self::NOW, string $username = 'sepe'): void {
        for ($i = 0; $i < $times; $i++) {
            $this->assertSame(500, $this->send('wrong' . $i, $ip, $now, $username)['http']);
        }
    }

    /**
     * The right password works up to the limit and is refused once it is reached, with the usual answer.
     */
    public function test_block_at_the_limit(): void {
        $this->fail_times(2, self::ATTACKER);
        $this->assertCount(0, throttle::active_blocks(self::NOW));
        $wrong = $this->send('wrong', self::ATTACKER);
        $this->assertCount(1, throttle::active_blocks(self::NOW));
        // Same status, body and code as any failed authentication: the answer does not reveal the block.
        $this->assertSame($wrong, $this->send('s3cret-pass', self::ATTACKER));
        $this->assertStringContainsString('wsse:FailedAuthentication', $wrong['body']);
    }

    /**
     * A third party failing on purpose never blocks the administration, which connects from another address.
     */
    public function test_third_party_cannot_block_the_administration(): void {
        for ($i = 1; $i <= 12; $i++) {
            $this->fail_times(4, '203.0.113.' . $i);
        }
        $this->assertSame(200, $this->send('s3cret-pass', self::ADMINISTRATION)['http']);
    }

    /**
     * The block ends by itself, new attempts do not extend it and the count starts again.
     */
    public function test_block_expires(): void {
        $this->fail_times(3, self::ATTACKER);
        $this->fail_times(5, self::ATTACKER, self::NOW + 800);
        $this->assertSame(500, $this->send('s3cret-pass', self::ATTACKER, self::NOW + 899)['http']);
        // One failure right after the block does not block again.
        $this->fail_times(1, self::ATTACKER, self::NOW + 900);
        $this->assertSame(200, $this->send('s3cret-pass', self::ATTACKER, self::NOW + 900)['http']);
    }

    /**
     * Failures are counted within the period only.
     */
    public function test_window(): void {
        $this->fail_times(2, self::ATTACKER);
        $this->fail_times(2, self::ATTACKER, self::NOW + 600);
        $this->assertSame(200, $this->send('s3cret-pass', self::ATTACKER, self::NOW + 600)['http']);
        $this->fail_times(2, self::ATTACKER, self::NOW + 700);
        $this->fail_times(1, self::ATTACKER, self::NOW + 1299);
        $this->assertSame(500, $this->send('s3cret-pass', self::ATTACKER, self::NOW + 1299)['http']);
    }

    /**
     * A correct authentication clears the counter of the user name but not the one of the address.
     */
    public function test_success_resets_only_the_pair(): void {
        global $DB;
        $this->fail_times(2, self::ATTACKER);
        $this->assertSame(200, $this->send('s3cret-pass', self::ATTACKER)['http']);
        $this->assertFalse($DB->record_exists(throttle::TABLE, ['scope' => throttle::SCOPE_PAIR]));
        $this->assertEquals(2, $DB->get_field(throttle::TABLE, 'failures', ['scope' => throttle::SCOPE_IP]));
        $this->fail_times(2, self::ATTACKER);
        $this->assertSame(200, $this->send('s3cret-pass', self::ATTACKER)['http']);
    }

    /**
     * An address trying many user names, existing or not, is blocked for all of them.
     */
    public function test_address_limit(): void {
        for ($i = 0; $i < 6; $i++) {
            $this->fail_times(1, self::ATTACKER, self::NOW, 'user' . $i);
        }
        $blocks = throttle::active_blocks(self::NOW);
        $this->assertCount(1, $blocks);
        $this->assertSame(throttle::SCOPE_IP, reset($blocks)->scope);
        $this->assertSame(500, $this->send('s3cret-pass', self::ATTACKER)['http']);
        $this->assertSame(200, $this->send('s3cret-pass', self::ADMINISTRATION)['http']);
    }

    /**
     * Attempts made during a block are not counted: retrying one user name does not reach the limit of the address.
     */
    public function test_blocked_attempts_are_not_counted(): void {
        global $DB;
        $this->fail_times(20, self::ATTACKER);
        $this->assertEquals(3, $DB->get_field(throttle::TABLE, 'failures', ['scope' => throttle::SCOPE_IP]));
    }

    /**
     * Requests that do not try a password are refused but not counted.
     */
    public function test_requests_without_password_are_not_counted(): void {
        global $DB;
        foreach (['obtenerListaAcciones_noheader', 'obtenerListaAcciones_digest'] as $name) {
            $xml = file_get_contents(__DIR__ . '/fixtures/ws/' . $name . '.xml');
            $this->assertSame(500, service::handle($xml, self::ATTACKER, self::NOW)['http']);
        }
        $this->assertSame(500, $this->send('', self::ATTACKER)['http']);
        $this->assertSame(0, $DB->count_records(throttle::TABLE));
    }

    /**
     * Trusted addresses are never blocked; the others still are.
     */
    public function test_trusted_addresses(): void {
        global $DB;
        set_config('ws_trustedips', "198.51.100.7\n192.0.2.0/24", 'local_customreport');
        $this->fail_times(10, self::ADMINISTRATION);
        $this->assertSame(0, $DB->count_records(throttle::TABLE));
        $this->assertSame(200, $this->send('s3cret-pass', self::ADMINISTRATION)['http']);
        $this->fail_times(3, self::ATTACKER);
        $this->assertSame(500, $this->send('s3cret-pass', self::ATTACKER)['http']);
    }

    /**
     * Zero disables each limit, also for blocks in force.
     */
    public function test_disabled(): void {
        global $DB;
        $this->fail_times(3, self::ATTACKER);
        set_config('ws_lockoutthreshold', 0, 'local_customreport');
        $this->assertSame(200, $this->send('s3cret-pass', self::ATTACKER)['http']);
        set_config('ws_lockoutipthreshold', 0, 'local_customreport');
        $DB->delete_records(throttle::TABLE);
        $this->fail_times(10, self::ATTACKER);
        $this->assertSame(0, $DB->count_records(throttle::TABLE));
    }

    /**
     * Without saved settings the default limits apply.
     */
    public function test_defaults(): void {
        foreach (array_keys(throttle::DEFAULTS) as $name) {
            unset_config($name, 'local_customreport');
        }
        $this->fail_times(4, self::ATTACKER);
        $this->assertCount(0, throttle::active_blocks(self::NOW));
        $this->fail_times(1, self::ATTACKER);
        $blocks = throttle::active_blocks(self::NOW);
        $this->assertEquals(self::NOW + 15 * MINSECS, reset($blocks)->lockeduntil);
    }

    /**
     * An administrator can lift a block, and replacing the credentials lifts those of the user name.
     */
    public function test_unblock(): void {
        $this->fail_times(3, self::ATTACKER);
        $blocks = throttle::active_blocks(self::NOW);
        throttle::unblock((int) reset($blocks)->id);
        $this->assertSame(200, $this->send('s3cret-pass', self::ATTACKER)['http']);

        $this->fail_times(3, self::ADMINISTRATION);
        security::save_credential('SEPE', 'sepe', 'another-password-1');
        $this->assertSame(200, $this->send('another-password-1', self::ADMINISTRATION)['http']);
    }

    /**
     * IPv6 clients are counted by /64 network and mapped IPv4 addresses as IPv4.
     */
    public function test_normalise_address(): void {
        $this->assertSame('203.0.113.5', throttle::normalise_address('203.0.113.5'));
        $this->assertSame('203.0.113.5', throttle::normalise_address('::ffff:203.0.113.5'));
        $this->assertSame('2001:db8:1:2::/64', throttle::normalise_address('2001:db8:1:2:3:4:5:6'));
        $this->assertSame('0.0.0.0', throttle::normalise_address(''));

        foreach (['1', '2', '3'] as $host) {
            $this->fail_times(1, '2001:db8:1:2::' . $host);
        }
        $this->assertSame(500, $this->send('s3cret-pass', '2001:db8:1:2::4')['http']);
        $this->assertSame(200, $this->send('s3cret-pass', '2001:db8:1:3::4')['http']);
    }

    /**
     * The daily task deletes the counters without effect and keeps the others.
     */
    public function test_purge(): void {
        global $DB;
        $this->fail_times(3, self::ATTACKER);
        $this->assertSame(0, throttle::purge(self::NOW + 599));
        // The counter of the address has expired; the block of the pair is still in force.
        $this->assertSame(1, throttle::purge(self::NOW + 600));
        $this->assertSame(1, throttle::purge(self::NOW + 900));
        $this->assertSame(0, $DB->count_records(throttle::TABLE));

        $this->fail_times(1, self::ATTACKER, time() - DAYSECS);
        $this->expectOutputRegex('/2 expired web service authentication counters deleted/');
        (new \local_customreport\task\purge_deferred())->execute();
    }

    /**
     * The stored addresses and user names are declared in the privacy registry.
     */
    public function test_privacy_metadata(): void {
        $collection = new \core_privacy\local\metadata\collection('local_customreport');
        $names = array_map(fn($item) => $item->get_name(), privacy\provider::get_metadata($collection)->get_collection());
        $this->assertContains(throttle::TABLE, $names);
    }
}
