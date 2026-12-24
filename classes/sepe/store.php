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
 * Persistence of the web service data.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport\sepe;

/**
 * Centre, actions, identity documents and log of the follow-up web service.
 */
class store {
    /** @var int Refused requests logged per address and hour. */
    const REFUSED_PER_ADDRESS = 60;

    /** @var int Refused requests logged per hour from all addresses. */
    const REFUSED_TOTAL = 1000;

    /**
     * Parse a dd/mm/yyyy date into a timestamp (server timezone midnight).
     *
     * @param string $text
     * @return int 0 when empty or invalid.
     */
    public static function parse_date(string $text): int {
        $date = \DateTimeImmutable::createFromFormat('!d/m/Y', trim($text), \core_date::get_server_timezone_object());
        return $date ? $date->getTimestamp() : 0;
    }

    /**
     * Format a timestamp as dd/mm/yyyy.
     *
     * @param int $time
     * @return string
     */
    public static function format_date(int $time): string {
        return (new \DateTimeImmutable('@' . $time))->setTimezone(\core_date::get_server_timezone_object())->format('d/m/Y');
    }

    /**
     * The centre data received from an administration.
     *
     * @param string|null $authority Null for the first one received from any administration.
     * @return \stdClass|null
     */
    public static function get_center(?string $authority = null): ?\stdClass {
        global $DB;
        $rows = $DB->get_records(
            'local_customreport_wscenter',
            $authority === null ? null : ['authority' => $authority],
            'id',
            '*',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * Save the centre identification from a DATOS_IDENTIFICATIVOS element.
     *
     * @param \DOMElement $el
     * @param string $authority
     */
    public static function save_center(\DOMElement $el, string $authority): void {
        global $DB;
        $text = fn(string $path) => trim((new \DOMXPath($el->ownerDocument))->evaluate("string($path)", $el));
        $record = (object) [
            'authority' => $authority,
            'origin' => $text('ID_CENTRO/ORIGEN_CENTRO'), 'code' => $text('ID_CENTRO/CODIGO_CENTRO'),
            'name' => $text('NOMBRE_CENTRO'), 'urlplatform' => $text('URL_PLATAFORMA'),
            'urltracking' => $text('URL_SEGUIMIENTO'), 'phone' => $text('TELEFONO'), 'email' => $text('EMAIL'),
            'timemodified' => time(),
        ];
        $existing = self::get_center($authority);
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_customreport_wscenter', $record);
        } else {
            $DB->insert_record('local_customreport_wscenter', $record);
        }
    }

    /**
     * Find a stored action of an administration by its identifier.
     *
     * @param string $authority
     * @param string $origin
     * @param string $code
     * @return \stdClass|null
     */
    public static function get_action(string $authority, string $origin, string $code): ?\stdClass {
        global $DB;
        return $DB->get_record('local_customreport_wsaction', ['authority' => $authority, 'origin' => trim($origin),
            'code' => trim($code)]) ?: null;
    }

    /**
     * Save a new action from an ACCION_FORMATIVA element.
     *
     * It is not linked to a Moodle action: personal data is only sent once a manager confirms the link in wsadmin.php.
     *
     * @param \DOMElement $el
     * @param string $authority
     * @param int|null $now
     * @return \stdClass
     */
    public static function save_action(\DOMElement $el, string $authority, ?int $now = null): \stdClass {
        global $DB;
        $xp = new \DOMXPath($el->ownerDocument);
        $text = fn(string $path) => trim($xp->evaluate("string($path)", $el));
        $code = $text('ID_ACCION/CODIGO_ACCION');
        $record = (object) [
            'authority' => $authority,
            'origin' => $text('ID_ACCION/ORIGEN_ACCION'), 'code' => $code,
            'situation' => (int) $text('SITUACION'),
            'startdate' => self::parse_date($text('FECHA_INICIO')), 'enddate' => self::parse_date($text('FECHA_FIN')),
            'payload' => self::standalone_xml($el),
            'actionid' => 0,
            'timecreated' => $now ?? time(), 'timemodified' => $now ?? time(),
        ];
        $record->id = $DB->insert_record('local_customreport_wsaction', $record);
        return $record;
    }

    /**
     * Serialise an element with its namespace declarations (they may live on an ancestor of the request).
     *
     * @param \DOMElement $el
     * @return string
     */
    private static function standalone_xml(\DOMElement $el): string {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->appendChild($doc->importNode($el, true));
        return $doc->saveXML($doc->documentElement);
    }

    /**
     * Assign a received action to a Moodle action and to an administration.
     *
     * @param int $id
     * @param int $actionid 0 removes the link.
     * @param string $authority Empty for none: then no administration reaches it.
     * @return bool False when the administration already has another action with the same identifier.
     */
    public static function link_action(int $id, int $actionid, string $authority): bool {
        global $DB;
        $ws = $DB->get_record('local_customreport_wsaction', ['id' => $id], '*', MUST_EXIST);
        if ($authority !== '') {
            $same = self::get_action($authority, $ws->origin, $ws->code);
            if ($same && (int) $same->id !== $id) {
                return false;
            }
        }
        $DB->update_record('local_customreport_wsaction', (object) ['id' => $id, 'actionid' => $actionid,
            'authority' => $authority === '' ? null : $authority, 'timemodified' => time()]);
        \local_customreport\event\ws_action_updated::create(['objectid' => $id,
            'other' => ['actionid' => $actionid, 'authority' => $authority]])->trigger();
        return true;
    }

    /**
     * Delete a stored action.
     *
     * @param int $id
     */
    public static function delete_action(int $id): void {
        global $DB;
        $DB->delete_records('local_customreport_wsaction', ['id' => $id]);
    }

    /**
     * Actions of an administration already started (for obtenerListaAcciones), ordered by code.
     *
     * @param string $authority
     * @param int $now
     * @return \stdClass[]
     */
    public static function started_actions(string $authority, int $now): array {
        global $DB;
        return array_filter(
            $DB->get_records('local_customreport_wsaction', ['authority' => $authority], 'code'),
            fn($a) => lifecycle::has_started((int) $a->situation, (int) $a->startdate, $now)
        );
    }

    /**
     * Log an authenticated request and its response.
     *
     * @param string $operation
     * @param string $username
     * @param string $remoteaddr
     * @param int $returncode
     * @param string|null $request Request without passwords (see redact()).
     * @param string|null $response
     * @param int|null $now
     */
    public static function log(
        string $operation,
        string $username,
        string $remoteaddr,
        int $returncode,
        ?string $request,
        ?string $response,
        ?int $now = null
    ): void {
        global $DB;
        $DB->insert_record('local_customreport_wslog', (object) ['timecreated' => $now ?? time(),
            'operation' => \core_text::substr($operation, 0, 40), 'username' => \core_text::substr($username, 0, 100),
            'remoteaddr' => \core_text::substr($remoteaddr, 0, 45), 'returncode' => $returncode,
            'request' => $request, 'response' => $response]);
    }

    /**
     * Log a refused request: when, from where, operation and result. The content is never kept, because it may hold a
     * password and because anybody can send it. The number of rows per hour is limited for the same reason.
     *
     * @param string $operation
     * @param string $username
     * @param string $remoteaddr
     * @param int $returncode
     * @param int|null $now
     */
    public static function log_refused(
        string $operation,
        string $username,
        string $remoteaddr,
        int $returncode,
        ?int $now = null
    ): void {
        global $DB;
        $now = $now ?? time();
        $select = 'request IS NULL AND response IS NULL AND timecreated > :since';
        $params = ['since' => $now - HOURSECS];
        if ($DB->count_records_select('local_customreport_wslog', $select, $params) >= self::REFUSED_TOTAL) {
            return;
        }
        $params['remoteaddr'] = \core_text::substr($remoteaddr, 0, 45);
        $count = $DB->count_records_select('local_customreport_wslog', "$select AND remoteaddr = :remoteaddr", $params);
        if ($count < self::REFUSED_PER_ADDRESS) {
            self::log($operation, $username, $remoteaddr, $returncode, null, null, $now);
        }
    }

    /**
     * Text of a request without any password, for the log.
     *
     * It works on the parsed document, so the way the client writes the password (CDATA, comments, prefix, encoding)
     * does not matter.
     *
     * @param \DOMDocument $request
     * @return string
     */
    public static function redact(\DOMDocument $request): string {
        $doc = clone $request;
        foreach ((new \DOMXPath($doc))->query("//*[local-name() = 'Password']") as $password) {
            $password->textContent = '***';
        }
        $doc->encoding = 'UTF-8';
        return $doc->saveXML();
    }

    /**
     * Remove the passwords from a request logged as raw text by versions before 2026122402.
     *
     * @param string $request
     * @return string|null Null when it cannot be parsed, because then it cannot be known whether it holds a password.
     */
    public static function redact_text(string $request): ?string {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $request !== '' && $doc->loadXML($request, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $loaded && $doc->doctype === null ? self::redact($doc) : null;
    }

    /**
     * Delete log entries older than the retention period.
     *
     * @param int|null $now
     * @return int Number of deleted rows.
     */
    public static function purge_log(?int $now = null): int {
        global $DB;
        $days = (int) (get_config('local_customreport', 'logretentiondays') ?: 365);
        $limit = ($now ?? time()) - $days * DAYSECS;
        $count = $DB->count_records_select('local_customreport_wslog', 'timecreated < ?', [$limit]);
        $DB->delete_records_select('local_customreport_wslog', 'timecreated < ?', [$limit]);
        return $count;
    }
}
