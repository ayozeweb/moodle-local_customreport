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
 * WS-Security UsernameToken Profile 1.0 (wsse:PasswordText) authentication.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport\sepe;

/**
 * Authenticates web service requests against the credentials of each competent administration.
 */
class security {
    /** @var string WS-Security extension namespace. */
    const NS_WSSE = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

    /** @var string Password type URI for plain text passwords. */
    const PASSWORD_TEXT = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText';

    /**
     * Read the UsernameToken of a SOAP envelope.
     *
     * @param \DOMDocument $doc
     * @return array|null ['username', 'password', 'type'] or null when there is no token.
     */
    public static function read_token(\DOMDocument $doc): ?array {
        // Only the header counts: the body is data.
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('soap', wsdl::NS_SOAP);
        $xp->registerNamespace('wsse', self::NS_WSSE);
        $token = $xp->query('/soap:Envelope/soap:Header//wsse:UsernameToken')->item(0);
        if (!$token) {
            return null;
        }
        $user = $token->getElementsByTagNameNS(self::NS_WSSE, 'Username')->item(0);
        $pass = $token->getElementsByTagNameNS(self::NS_WSSE, 'Password')->item(0);
        if (!$user || !$pass) {
            return null;
        }
        $type = $pass->getAttribute('Type');
        return ['username' => trim($user->textContent), 'password' => $pass->textContent,
            'type' => $type === '' ? self::PASSWORD_TEXT : $type];
    }

    /**
     * Authenticate a token. Only PasswordText is accepted (Annex V.A).
     *
     * Too many wrong passwords block the origin for a while (see throttle). Requests without a user name, a password or
     * the right password type are refused but not counted, because they do not try any password.
     *
     * @param array|null $token
     * @param int|null $now
     * @param string $remoteaddr Client address.
     * @return \stdClass|null The credential record, or null when authentication fails.
     */
    public static function authenticate(?array $token, ?int $now = null, string $remoteaddr = ''): ?\stdClass {
        global $DB;
        $now = $now ?? time();
        if (!$token || $token['type'] !== self::PASSWORD_TEXT || $token['username'] === '' || $token['password'] === '') {
            return null;
        }
        $cred = $DB->get_record('local_customreport_wscred', ['username' => $token['username'], 'enabled' => 1]);
        // The database may ignore case or accents: count by the stored name so that variants share the counter.
        $username = $cred ? $cred->username : $token['username'];
        if (throttle::is_blocked($remoteaddr, $username, $now)) {
            return null;
        }
        if (!$cred) {
            // Spend the same time as a real check so that unknown users cannot be told apart by timing. The cost of the
            // hashes depends on the PHP version, so a real one is used; without any there are no users to discover.
            $hashes = $DB->get_records('local_customreport_wscred', null, 'id', 'id, passwordhash', 0, 1);
            if ($hashes) {
                password_verify($token['password'], reset($hashes)->passwordhash);
            }
            throttle::record_failure($remoteaddr, $username, $now);
            return null;
        }
        // The password is always checked, so that a wrong address cannot be told apart by timing either.
        $verified = password_verify($token['password'], $cred->passwordhash);
        if (!$verified || !self::is_address_allowed($cred, $remoteaddr)) {
            throttle::record_failure($remoteaddr, $username, $now);
            return null;
        }
        throttle::record_success($remoteaddr, $username);
        $update = ['id' => $cred->id, 'lastused' => $now];
        if (password_needs_rehash($cred->passwordhash, PASSWORD_DEFAULT)) {
            $update['passwordhash'] = password_hash($token['password'], PASSWORD_DEFAULT);
        }
        $DB->update_record('local_customreport_wscred', (object) $update);
        return $cred;
    }

    /**
     * Whether a credential may be used from an address.
     *
     * @param \stdClass $cred
     * @param string $remoteaddr
     * @return bool
     */
    private static function is_address_allowed(\stdClass $cred, string $remoteaddr): bool {
        $allowed = trim((string) ($cred->allowedips ?? ''));
        return $allowed === '' || ($remoteaddr !== '' && \core\ip_utils::is_ip_in_subnet_list($remoteaddr, $allowed));
    }

    /**
     * Clean a list of addresses or networks, one per line.
     *
     * @param string $text
     * @return string|null Null when a line is not a valid address, network or range.
     */
    public static function clean_addresses(string $text): ?string {
        $lines = array_filter(array_map('trim', preg_split('/[\s,]+/', $text)), fn($line) => $line !== '');
        foreach ($lines as $line) {
            $valid = \core\ip_utils::is_ip_address($line) || \core\ip_utils::is_ipv4_range($line)
                || \core\ip_utils::is_ipv6_range($line);
            if (!$valid) {
                return null;
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Create or replace the credentials of an administration. Any block of the user name is lifted.
     *
     * @param string $authority
     * @param string $username
     * @param string $password
     * @param string $allowedips Addresses or networks it may be used from, one per line (empty = any).
     * @return int Credential id.
     */
    public static function save_credential(
        string $authority,
        string $username,
        string $password,
        string $allowedips = ''
    ): int {
        global $DB;
        throttle::reset_username($username);
        $record = (object) ['authority' => trim($authority), 'username' => $username, 'allowedips' => $allowedips,
            'passwordhash' => password_hash($password, PASSWORD_DEFAULT), 'enabled' => 1];
        $existing = $DB->get_record('local_customreport_wscred', ['username' => $username]);
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_customreport_wscred', $record);
            return (int) $existing->id;
        }
        $record->timecreated = time();
        $record->lastused = 0;
        return (int) $DB->insert_record('local_customreport_wscred', $record);
    }
}
