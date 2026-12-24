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
 * Throttling of failed web service authentications.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport\sepe;

/**
 * Counts failed authentications and blocks their origin for a while.
 *
 * There are two counters: address + user name, and address alone (one origin trying many user names). A user name is
 * never blocked on its own, whatever the number of failures: user names are not secret, so anybody could lock the
 * competent administration out just by failing on purpose from elsewhere. See docs/ws.md.
 */
class throttle {
    /** @var string Counter of an address and a user name. */
    const SCOPE_PAIR = 'pair';

    /** @var string Counter of an address, whatever the user name. */
    const SCOPE_IP = 'ip';

    /** @var int[] Default settings, used until the administrator saves them. */
    const DEFAULTS = [
        'ws_lockoutthreshold' => 5,
        'ws_lockoutipthreshold' => 20,
        'ws_lockoutwindow' => 15 * MINSECS,
        'ws_lockoutduration' => 15 * MINSECS,
    ];

    /** @var string */
    const TABLE = 'local_customreport_wsthrottle';

    /**
     * Whether the origin is blocked for a user name.
     *
     * @param string $remoteaddr
     * @param string $username
     * @param int $now
     * @return bool
     */
    public static function is_blocked(string $remoteaddr, string $username, int $now): bool {
        global $DB;
        $hashes = array_column(self::counters($remoteaddr, $username), 'keyhash');
        if (!$hashes) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($hashes, SQL_PARAMS_NAMED);
        return $DB->record_exists_select(self::TABLE, "keyhash $insql AND lockeduntil > :now", $params + ['now' => $now]);
    }

    /**
     * Record a failed authentication and block the origin when it reaches a limit.
     *
     * @param string $remoteaddr
     * @param string $username
     * @param int $now
     */
    public static function record_failure(string $remoteaddr, string $username, int $now): void {
        foreach (self::counters($remoteaddr, $username) as $counter) {
            self::increment($counter, $now);
        }
    }

    /**
     * Forget the failures of an origin with a user name after a correct authentication.
     *
     * The counter of the address is kept, so that a valid credential cannot be used to reset it while guessing others.
     *
     * @param string $remoteaddr
     * @param string $username
     */
    public static function record_success(string $remoteaddr, string $username): void {
        global $DB;
        $keyhash = self::hash(self::SCOPE_PAIR, self::normalise_address($remoteaddr), $username);
        if ($DB->record_exists(self::TABLE, ['keyhash' => $keyhash])) {
            $DB->delete_records(self::TABLE, ['keyhash' => $keyhash]);
        }
    }

    /**
     * Forget the failures of a user name from every address (its credentials have been replaced).
     *
     * @param string $username
     */
    public static function reset_username(string $username): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['scope' => self::SCOPE_PAIR, 'username' => $username]);
    }

    /**
     * Remove a counter, which lifts its block.
     *
     * @param int $id
     */
    public static function unblock(int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    /**
     * Blocks in force, the most recent first.
     *
     * @param int|null $now
     * @return \stdClass[]
     */
    public static function active_blocks(?int $now = null): array {
        global $DB;
        return $DB->get_records_select(self::TABLE, 'lockeduntil > ?', [$now ?? time()], 'lockeduntil DESC, id DESC', '*', 0, 100);
    }

    /**
     * Delete the counters that no longer have any effect.
     *
     * @param int|null $now
     * @return int Number of deleted rows.
     */
    public static function purge(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $select = 'lockeduntil <= :now AND windowstart <= :windowstart';
        $params = ['now' => $now, 'windowstart' => $now - self::setting('ws_lockoutwindow')];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        return $count;
    }

    /**
     * Address used for counting: the /64 network for IPv6, because a single client usually owns all of it.
     *
     * @param string $remoteaddr
     * @return string
     */
    public static function normalise_address(string $remoteaddr): string {
        $packed = @inet_pton(trim($remoteaddr));
        if ($packed === false) {
            // Unknown addresses share one counter instead of escaping the limit.
            return '0.0.0.0';
        }
        if (strlen($packed) === 4) {
            return inet_ntop($packed);
        }
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return inet_ntop(substr($packed, 12));
        }
        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /**
     * Counters that apply to a request (none for a trusted address or when the limits are disabled).
     *
     * @param string $remoteaddr
     * @param string $username
     * @return array[] Each ['scope', 'ip', 'username', 'keyhash', 'limit'].
     */
    private static function counters(string $remoteaddr, string $username): array {
        $trusted = trim((string) get_config('local_customreport', 'ws_trustedips'));
        if ($trusted !== '' && $remoteaddr !== '' && \core\ip_utils::is_ip_in_subnet_list($remoteaddr, $trusted)) {
            return [];
        }
        $ip = self::normalise_address($remoteaddr);
        $counters = [];
        foreach ([self::SCOPE_PAIR => 'ws_lockoutthreshold', self::SCOPE_IP => 'ws_lockoutipthreshold'] as $scope => $setting) {
            $limit = self::setting($setting);
            if ($limit > 0) {
                $name = $scope === self::SCOPE_PAIR ? $username : '';
                $counters[] = ['scope' => $scope, 'ip' => $ip, 'username' => \core_text::substr($name, 0, 100),
                    'keyhash' => self::hash($scope, $ip, $name), 'limit' => $limit];
            }
        }
        return $counters;
    }

    /**
     * Unique key of a counter.
     *
     * @param string $scope
     * @param string $ip
     * @param string $username
     * @return string
     */
    private static function hash(string $scope, string $ip, string $username): string {
        return hash('sha256', $scope . '|' . $ip . '|' . $username);
    }

    /**
     * Add a failure to a counter. The updates are atomic, so simultaneous requests are all counted.
     *
     * @param array $counter
     * @param int $now
     */
    private static function increment(array $counter, int $now): void {
        global $DB;
        $key = ['keyhash' => $counter['keyhash']];
        if (!$DB->record_exists(self::TABLE, $key)) {
            try {
                $DB->insert_record(self::TABLE, (object) ($key + ['scope' => $counter['scope'], 'ip' => $counter['ip'],
                    'username' => $counter['username'], 'failures' => 0, 'windowstart' => $now, 'lockeduntil' => 0]));
            } catch (\dml_write_exception $e) {
                // A simultaneous request has just created it; any other problem must not be hidden.
                if (!$DB->record_exists(self::TABLE, $key)) {
                    throw $e;
                }
            }
        }
        // Start again when the block has ended or, without a block, when the window has.
        $DB->execute(
            'UPDATE {' . self::TABLE . '} SET failures = 0, windowstart = :start, lockeduntil = 0
              WHERE keyhash = :keyhash AND ((lockeduntil > 0 AND lockeduntil <= :now)
                    OR (lockeduntil = 0 AND windowstart <= :expired))',
            $key + ['start' => $now, 'now' => $now, 'expired' => $now - self::setting('ws_lockoutwindow')]
        );
        $DB->execute('UPDATE {' . self::TABLE . '} SET failures = failures + 1 WHERE keyhash = :keyhash', $key);
        // A block in force is never extended: a client that keeps retrying recovers as soon as it ends.
        $DB->execute(
            'UPDATE {' . self::TABLE . '} SET lockeduntil = :until
              WHERE keyhash = :keyhash AND lockeduntil = 0 AND failures >= :maxfailures',
            $key + ['until' => $now + self::setting('ws_lockoutduration'), 'maxfailures' => $counter['limit']]
        );
    }

    /**
     * Value of a setting. Limits accept 0 (disabled); periods must be positive.
     *
     * @param string $name
     * @return int
     */
    private static function setting(string $name): int {
        $value = get_config('local_customreport', $name);
        if ($value === false || $value === '') {
            return self::DEFAULTS[$name];
        }
        $isperiod = in_array($name, ['ws_lockoutwindow', 'ws_lockoutduration'], true);
        return $isperiod && (int) $value <= 0 ? self::DEFAULTS[$name] : (int) $value;
    }
}
