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

namespace local_geniai\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_geniai\local\audio_store;

/**
 * Privacy provider for GeniAI's local data and external integrations.
 *
 * @package local_geniai
 * @copyright 2026 Eduardo Kraus
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    /**
     * Declare personal data processing, including externally transferred data.
     *
     * @param collection $collection The metadata collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        global $DB;

        $collection->add_external_location_link('openai_transcription', [
            'file' => 'privacy:metadata:audio',
            'language' => 'privacy:metadata:language',
        ], 'privacy:metadata:openai');
        $collection->add_external_location_link('ottflix_h5p', [
            'user_fullname' => 'privacy:metadata:identity',
            'user_email' => 'privacy:metadata:identity',
            'user_lang' => 'privacy:metadata:language',
            'client_wwwroot' => 'privacy:metadata:site',
            'client_fullname' => 'privacy:metadata:site',
            'sesskey' => 'privacy:metadata:credential',
            'apikey' => 'privacy:metadata:credential',
            'case' => 'privacy:metadata:settings',
            'frequency_penalty' => 'privacy:metadata:settings',
            'presence_penalty' => 'privacy:metadata:settings',
            'module' => 'privacy:metadata:settings',
            'h5p_id' => 'privacy:metadata:reference',
            'id' => 'privacy:metadata:reference',
            'contextid' => 'privacy:metadata:reference',
            'contentbanktid' => 'privacy:metadata:reference',
            'title' => 'privacy:metadata:content',
            'type' => 'privacy:metadata:content',
            'data' => 'privacy:metadata:content',
            'config' => 'privacy:metadata:content',
            'pages' => 'privacy:metadata:content',
        ], 'privacy:metadata:ottflix');
        $collection->add_plugintype_link('geniaicontroller', [], 'privacy:metadata:controller');
        $collection->add_database_table('local_geniai_usage', [
            'send' => 'privacy:metadata:usage:send',
            'receive' => 'privacy:metadata:usage:receive',
            'model' => 'privacy:metadata:settings',
            'prompt_tokens' => 'privacy:metadata:usage:tokens',
            'completion_tokens' => 'privacy:metadata:usage:tokens',
            'timecreated' => 'privacy:metadata:time',
            'datecreated' => 'privacy:metadata:time',
        ], 'privacy:metadata:usage');
        $collection->add_database_table('local_geniai_h5p', [
            'contextid' => 'privacy:metadata:reference',
            'contentbanktid' => 'privacy:metadata:reference',
            'title' => 'privacy:metadata:content',
            'type' => 'privacy:metadata:content',
            'data' => 'privacy:metadata:content',
            'timecreated' => 'privacy:metadata:time',
        ], 'privacy:metadata:h5p');
        $collection->add_database_table('local_geniai_h5ppages', [
            'h5pid' => 'privacy:metadata:reference',
            'title' => 'privacy:metadata:content',
            'type' => 'privacy:metadata:content',
            'data' => 'privacy:metadata:content',
            'timecreated' => 'privacy:metadata:time',
        ], 'privacy:metadata:h5p');
        $collection->add_subsystem_link('core_contentbank', [], 'privacy:metadata:contentbank');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');

        // An upgrade can leave this historical table pending migration to Course Audit.
        self::with_legacy_table(function() use ($collection, $DB) {
            $fields = [
                'userid' => 'privacy:metadata:userid',
                'courseid' => 'privacy:metadata:reference',
                'cmid' => 'privacy:metadata:reference',
                'analysis_type' => 'privacy:metadata:content',
                'contenthash' => 'privacy:metadata:reference',
                'status' => 'privacy:metadata:content',
                'statuskey' => 'privacy:metadata:content',
                'bloomlevel' => 'privacy:metadata:content',
                'model' => 'privacy:metadata:settings',
                'prompttokens' => 'privacy:metadata:usage:tokens',
                'completiontokens' => 'privacy:metadata:usage:tokens',
                'recommendations' => 'privacy:metadata:content',
                'resulttext' => 'privacy:metadata:content',
                'resultjson' => 'privacy:metadata:content',
                'timecreated' => 'privacy:metadata:time',
                'timemodified' => 'privacy:metadata:time',
            ];
            $collection->add_database_table('local_geniai_analysis',
                array_intersect_key($fields, $DB->get_columns('local_geniai_analysis')), 'privacy:metadata:legacy');
        });

        return $collection;
    }

    /**
     * Identify contexts containing data attributable to a user.
     *
     * @param int $userid The user
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        $context = \context_user::instance($userid, IGNORE_MISSING);
        if ($context && (audio_store::get_files($userid)
                || $DB->record_exists('local_geniai_h5p', ['contextid' => $context->id]))) {
            $contextlist->add_user_context($userid);
        }

        self::with_legacy_table(function() use ($userid, $contextlist, $context, $DB) {
            $contextlist->add_from_sql(
                'SELECT DISTINCT c.id
                   FROM {local_geniai_analysis} a
                   JOIN {context} c ON c.instanceid = a.courseid AND c.contextlevel = :level
                  WHERE a.userid = :userid',
                ['level' => CONTEXT_COURSE, 'userid' => $userid]
            );
            if ($context) {
                [$where, $params] = self::legacy_filter($context);
                if ($DB->record_exists_sql("SELECT 1 FROM {local_geniai_analysis} a WHERE {$where}", $params)) {
                    $contextlist->add_user_context($userid);
                }
            }
        });

        return $contextlist;
    }

    /**
     * Identify users with personal data in a context.
     *
     * @param userlist $userlist The context user list
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        if ($context->contextlevel === CONTEXT_USER
                && (audio_store::get_files((int)$context->instanceid)
                || $DB->record_exists('local_geniai_h5p', ['contextid' => $context->id]))) {
            $userlist->add_user((int)$context->instanceid);
        }

        self::with_legacy_table(function() use ($context, $userlist) {
            $filter = self::legacy_filter($context);
            if ($filter !== null) {
                [$where, $params] = $filter;
                $userlist->add_from_sql('userid',
                    "SELECT DISTINCT a.userid FROM {local_geniai_analysis} a WHERE {$where}", $params);
            }
        });
    }

    /**
     * Export owned audio, private H5P drafts and any attributable legacy analyses.
     *
     * @param approved_contextlist $contextlist The approved contexts for the user
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int)$contextlist->get_user()->id;
        $root = get_string('pluginname', 'local_geniai');
        foreach ($contextlist->get_contexts() as $context) {
            $output = writer::with_context($context);
            if ($context->contextlevel === CONTEXT_USER && (int)$context->instanceid === $userid) {
                foreach (audio_store::get_files($userid) as $filename => $path) {
                    // Core's scheduled temp cleanup can remove a recording during export.
                    $data = @file_get_contents($path);
                    if ($data !== false) {
                        $output->export_custom_file([$root, 'Audio'], $filename . '.mp3', $data);
                    } else if (is_file($path)) {
                        throw new \moodle_exception('cannotreadfile', 'error', '', $filename . '.mp3');
                    }
                }
                foreach ($DB->get_records('local_geniai_h5p', ['contextid' => $context->id]) as $draft) {
                    $subcontext = [$root, 'H5P', (string)$draft->id];
                    $output->export_data($subcontext, $draft);
                    foreach ($DB->get_records('local_geniai_h5ppages', ['h5pid' => $draft->id]) as $page) {
                        $output->export_data(array_merge($subcontext, ['Pages', (string)$page->id]), $page);
                    }
                }
            }

            self::with_legacy_table(function() use ($context, $userid, $output, $root, $DB) {
                $filter = self::legacy_filter($context);
                if ($filter === null) {
                    return;
                }
                [$where, $params] = $filter;
                $params['approveduserid'] = $userid;
                $records = $DB->get_recordset_sql(
                    "SELECT a.* FROM {local_geniai_analysis} a WHERE {$where} AND a.userid = :approveduserid", $params);
                try {
                    foreach ($records as $record) {
                        $output->export_data([$root, 'Legacy analysis', (string)$record->id], $record);
                    }
                } finally {
                    $records->close();
                }
            });
        }
    }

    /**
     * Delete all personal data belonging to this context.
     *
     * @param \context $context The approved context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context->contextlevel === CONTEXT_USER) {
            self::delete_private_data($context);
        }
        self::delete_legacy_data($context, null);
    }

    /**
     * Delete only data belonging to the approved individual.
     *
     * @param approved_contextlist $contextlist Approved contexts
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel === CONTEXT_USER && (int)$context->instanceid === $userid) {
                self::delete_private_data($context);
            }
            self::delete_legacy_data($context, [$userid]);
        }
    }

    /**
     * Delete data for approved users in the specified context.
     *
     * @param approved_userlist $userlist Approved users
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        $userids = array_map('intval', $userlist->get_userids());
        if (!$userids) {
            return;
        }
        if ($context->contextlevel === CONTEXT_USER && in_array((int)$context->instanceid, $userids, true)) {
            self::delete_private_data($context);
        }
        self::delete_legacy_data($context, $userids);
    }

    /**
     * Delete private drafts and recordings; never delete shared course or category H5P.
     *
     * @param \context $context A user context
     */
    private static function delete_private_data(\context $context): void {
        global $DB;

        if ($context->contextlevel !== CONTEXT_USER) {
            return;
        }
        audio_store::delete_files((int)$context->instanceid);
        $transaction = $DB->start_delegated_transaction();
        $ids = $DB->get_fieldset_select('local_geniai_h5p', 'id', 'contextid = :contextid', ['contextid' => $context->id]);
        foreach (array_chunk($ids, 500) as $batch) {
            $DB->delete_records_list('local_geniai_h5ppages', 'h5pid', $batch);
            $DB->delete_records_list('local_geniai_h5p', 'id', $batch);
        }
        $transaction->allow_commit();
    }

    /**
     * Map remaining legacy analyses to their course; orphaned records belong to the user's own context.
     *
     * @param \context $context The context to filter
     * @return array|null SQL conditions and parameters, or null for an unrelated context
     */
    private static function legacy_filter(\context $context): ?array {
        if ($context->contextlevel === CONTEXT_COURSE) {
            return ['a.courseid = :courseid AND a.userid > 0', ['courseid' => $context->instanceid]];
        }
        if ($context->contextlevel === CONTEXT_USER) {
            return [
                'a.userid = :ownerid AND NOT EXISTS (
                    SELECT 1 FROM {context} c WHERE c.contextlevel = :courselevel AND c.instanceid = a.courseid
                )',
                ['ownerid' => $context->instanceid, 'courselevel' => CONTEXT_COURSE],
            ];
        }
        return null;
    }

    /**
     * Delete attributable legacy records using the same lock as the migration task.
     *
     * @param \context $context The approved context
     * @param array|null $userids Approved user IDs, or null for all users
     */
    private static function delete_legacy_data(\context $context, ?array $userids): void {
        global $DB;

        $filter = self::legacy_filter($context);
        if ($filter === null || $userids === []) {
            return;
        }
        self::with_legacy_table(function() use ($filter, $userids, $DB) {
            [$where, $params] = $filter;
            if ($userids !== null) {
                [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'approved');
                $where .= " AND a.userid {$insql}";
                $params += $inparams;
            }
            $ids = $DB->get_fieldset_sql("SELECT a.id FROM {local_geniai_analysis} a WHERE {$where}", $params);
            foreach (array_chunk($ids, 500) as $batch) {
                $DB->delete_records_list('local_geniai_analysis', 'id', $batch);
            }
        });
    }

    /**
     * Access the optional legacy table without racing with its removal by Course Audit migration.
     *
     * @param callable $callback The operation on existing records
     */
    private static function with_legacy_table(callable $callback): void {
        global $DB;

        $table = new \xmldb_table('local_geniai_analysis');
        if (!$DB->get_manager()->table_exists($table)) {
            return;
        }
        $factory = \core\lock\lock_config::get_lock_factory('local_geniai');
        $lock = $factory->get_lock('analysis_migration', 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'moodle');
        }
        try {
            if ($DB->get_manager()->table_exists($table)) {
                $callback();
            }
        } finally {
            $lock->release();
        }
    }
}
