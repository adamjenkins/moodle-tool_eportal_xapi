<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_eportal_xapi\validator;

/**
 * Requires a UUID-keyed actor carrying no other personal data.
 *
 * V6 p.85 (2.3.1.2): actor.account.homePage = the portal IRI, actor.account.name = the UUID.
 * V6 p.104 (4.1.4): no e-mail address or other personal data in the LRS.
 * So: actor.objectType is Agent, account.name is a UUID, and there is no mbox, mbox_sha1sum,
 * openid or name (the inverse functional identifiers of xAPI 1.0.3 Data §2.4.2.3, and the name).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class actor_uuid implements validator_interface {
    /** @var string[] Actor properties that identify a person beyond the UUID. */
    public const FORBIDDEN = ['mbox', 'mbox_sha1sum', 'openid', 'name'];

    /** @var string RFC 4122 textual form, any version. */
    public const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Validate the actor.
     *
     * @param \stdClass $statement
     * @return string|null
     */
    public function validate(\stdClass $statement): ?string {
        $actor = $statement->actor ?? null;
        if (!is_object($actor)) {
            return 'actor_missing';
        }
        // The objectType is optional for an Agent in xAPI, but MEXCBT always sends it (V6 資料8,
        // p.147-155), so a statement without it did not come from MEXCBT unchanged.
        if (($actor->objectType ?? null) !== 'Agent') {
            return 'actor_not_agent';
        }
        foreach (self::FORBIDDEN as $property) {
            if (property_exists($actor, $property)) {
                return 'actor_personal_data:' . $property;
            }
        }
        $account = $actor->account ?? null;
        if (!is_object($account)) {
            return 'actor_no_account';
        }
        $name = $account->name ?? null;
        if (!is_string($name) || !preg_match(self::UUID_PATTERN, $name)) {
            return 'actor_name_not_uuid';
        }
        $homepage = $account->homePage ?? null;
        if (!is_string($homepage) || trim($homepage) === '') {
            return 'actor_no_homepage';
        }
        return null;
    }
}
