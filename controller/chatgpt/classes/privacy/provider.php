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

namespace geniaicontroller_chatgpt\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

/**
 * Privacy provider for the OpenAI Responses API controller.
 *
 * @package geniaicontroller_chatgpt
 * @copyright 2026 Eduardo Kraus
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    /**
     * Declare the data sent to OpenAI.
     *
     * @param collection $collection The metadata collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('openai', [
            'input' => 'privacy:metadata:openai:input',
            'model' => 'privacy:metadata:openai:model',
        ], 'privacy:metadata:openai');

        return $collection;
    }

    /**
     * This controller has no locally attributable user records.
     *
     * @param int $userid The user
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        return new contextlist();
    }

    /**
     * The controller cannot identify users from its external requests.
     *
     * @param userlist $userlist The context user list
     */
    public static function get_users_in_context(userlist $userlist): void {
    }

    /**
     * No controller-owned user data can be retrieved from OpenAI.
     *
     * @param approved_contextlist $contextlist Approved contexts
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
    }

    /**
     * No controller-owned personal data is stored in this context.
     *
     * @param \context $context Approved context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
    }

    /**
     * No controller-owned personal data can be deleted by user ID.
     *
     * @param approved_contextlist $contextlist Approved contexts
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
    }

    /**
     * No controller-owned personal data can be deleted by user ID.
     *
     * @param approved_userlist $userlist Approved users
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
    }
}
