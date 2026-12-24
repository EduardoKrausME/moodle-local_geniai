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

namespace local_geniai;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_geniai\local\audio_store;
use local_geniai\privacy\provider;

/**
 * Privacy API regression tests.
 *
 * @package local_geniai
 * @copyright 2026 Eduardo Kraus
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_geniai\privacy\provider
 * @covers \local_geniai\local\audio_store
 * @covers \geniaicontroller_chatgpt\privacy\provider
 */
final class privacy_provider_test extends \advanced_testcase {
    /**
     * Both independently registered Moodle components must be compliant.
     */
    public function test_component_compliance_and_metadata(): void {
        $manager = new \core_privacy\manager();
        $providers = [
            'local_geniai' => provider::class,
            'geniaicontroller_chatgpt' => \geniaicontroller_chatgpt\privacy\provider::class,
        ];
        foreach ($providers as $component => $classname) {
            $this->assertTrue($manager->component_is_compliant($component));
            $metadata = $classname::get_metadata(new collection($component));
            $names = [];
            foreach ($metadata->get_collection() as $item) {
                $names[] = $item->get_name();
                $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), $component));
                foreach ($item->get_privacy_fields() as $key) {
                    $this->assertTrue(get_string_manager()->string_exists($key, $component), $key);
                }
            }
            if ($component === 'local_geniai') {
                $this->assertContains('openai_transcription', $names);
                $this->assertContains('ottflix_h5p', $names);
                $this->assertContains('local_geniai_usage', $names);
                $this->assertContains('local_geniai_h5p', $names);
                $this->assertContains('local_geniai_h5ppages', $names);
            } else {
                $this->assertContains('openai', $names);
            }
        }
    }

    /**
     * Audio ownership, context discovery, exports and erasure are isolated between users.
     */
    public function test_audio_privacy_isolation(): void {
        global $CFG;

        $this->resetAfterTest();
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        $firstcontext = \context_user::instance($first->id);
        $secondcontext = \context_user::instance($second->id);
        $firstaudio = audio_store::create((int)$first->id, "First\x00recording");
        $secondaudio = audio_store::create((int)$second->id, 'Second recording');
        $unrelated = tempnam($CFG->tempdir, 'unrelated');
        try {
            $this->assertFileExists($firstaudio['filepath']);
            $this->assertNull(audio_store::get_path((int)$second->id, $firstaudio['filename']));
            $this->assertNull(audio_store::get_path((int)$first->id, '../invalid'));
            $this->assertContains((int)$first->id, audio_store::get_owners());
            $contexts = array_map('intval', provider::get_contexts_for_userid($first->id)->get_contextids());
            $this->assertContains($firstcontext->id, $contexts);
            $this->assertNotContains($secondcontext->id, $contexts);
            $users = new userlist($firstcontext, 'local_geniai');
            provider::get_users_in_context($users);
            $this->assertEquals([$first->id], $users->get_userids());

            writer::reset();
            $approval = new approved_contextlist($first, 'local_geniai', [$firstcontext->id, $secondcontext->id]);
            provider::export_user_data($approval);
            $subcontext = [get_string('pluginname', 'local_geniai'), 'Audio'];
            $this->assertSame("First\x00recording",
                writer::with_context($firstcontext)->get_custom_file($subcontext, $firstaudio['filename'] . '.mp3'));
            $this->assertFalse(writer::with_context($secondcontext)->has_any_data());

            // A wrongly included context or a different approved user cannot erase someone else's recordings.
            provider::delete_data_for_users(new approved_userlist($secondcontext, 'local_geniai', [$first->id]));
            $this->assertFileExists($secondaudio['filepath']);
            provider::delete_data_for_user($approval);
            $this->assertFileDoesNotExist($firstaudio['filepath']);
            $this->assertFileExists($secondaudio['filepath']);
            $this->assertFileExists($unrelated);
            provider::delete_data_for_all_users_in_context($secondcontext);
            $this->assertFileDoesNotExist($secondaudio['filepath']);
        } finally {
            audio_store::delete_files((int)$first->id);
            audio_store::delete_files((int)$second->id);
            if (is_file($unrelated)) {
                unlink($unrelated);
            }
            writer::reset();
        }
    }

    /**
     * An individual privacy request must not delete shared H5P drafts or unattributable usage data.
     */
    public function test_shared_content_is_preserved(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $personal = \context_user::instance($user->id);
        $shared = \context_course::instance($course->id);
        $draftids = [];
        $pageids = [];
        foreach ([$personal, $shared] as $context) {
            $draftids[] = $draftid = $DB->insert_record('local_geniai_h5p', (object)[
                'contextid' => $context->id,
                'contentbanktid' => 0,
                'title' => 'Draft',
                'type' => 'InteractiveBook',
                'data' => '{}',
                'timecreated' => time(),
            ]);
            $pageids[] = $DB->insert_record('local_geniai_h5ppages', (object)[
                'h5pid' => $draftid,
                'title' => 'Page',
                'type' => 'Column',
                'data' => '{}',
                'timecreated' => time(),
            ]);
        }
        $usageid = $DB->insert_record('local_geniai_usage', (object)[
            'send' => '{}',
            'receive' => '{}',
            'model' => 'gpt-4o',
            'prompt_tokens' => 10,
            'completion_tokens' => 20,
            'timecreated' => time(),
            'datecreated' => date('Y-m-d'),
        ]);

        $contexts = array_map('intval', provider::get_contexts_for_userid($user->id)->get_contextids());
        $this->assertContains($personal->id, $contexts);
        $this->assertNotContains($shared->id, $contexts);
        writer::reset();
        $approval = new approved_contextlist($user, 'local_geniai', [$personal->id, $shared->id]);
        provider::export_user_data($approval);
        $path = [get_string('pluginname', 'local_geniai'), 'H5P', (string)$draftids[0]];
        $this->assertSame('Draft', writer::with_context($personal)->get_data($path)->title);
        $this->assertFalse(writer::with_context($shared)->has_any_data());

        provider::delete_data_for_users(new approved_userlist($personal, 'local_geniai', [$user->id]));
        provider::delete_data_for_user($approval);
        provider::delete_data_for_all_users_in_context($shared);
        $this->assertFalse($DB->record_exists('local_geniai_h5p', ['id' => $draftids[0]]));
        $this->assertFalse($DB->record_exists('local_geniai_h5ppages', ['id' => $pageids[0]]));
        $this->assertTrue($DB->record_exists('local_geniai_h5p', ['id' => $draftids[1]]));
        $this->assertTrue($DB->record_exists('local_geniai_h5ppages', ['id' => $pageids[1]]));
        $this->assertTrue($DB->record_exists('local_geniai_usage', ['id' => $usageid]));
        writer::reset();
    }

    /**
     * Pending legacy analyses are identified and erased only for the approved user.
     */
    public function test_pending_legacy_analysis(): void {
        global $DB;

        $this->resetAfterTest();
        $table = new \xmldb_table('local_geniai_analysis');
        if ($DB->get_manager()->table_exists($table)) {
            $this->markTestSkipped('A legacy analysis table already exists.');
        }
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('resulttext', XMLDB_TYPE_TEXT);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $DB->get_manager()->create_table($table);
        try {
            $first = $this->getDataGenerator()->create_user();
            $second = $this->getDataGenerator()->create_user();
            $course = $this->getDataGenerator()->create_course();
            $context = \context_course::instance($course->id);
            $personal = \context_user::instance($first->id);
            $firstid = $DB->insert_record('local_geniai_analysis',
                ['userid' => $first->id, 'courseid' => $course->id, 'resulttext' => 'first']);
            $secondid = $DB->insert_record('local_geniai_analysis',
                ['userid' => $second->id, 'courseid' => $course->id, 'resulttext' => 'second']);
            $orphan = $DB->insert_record('local_geniai_analysis',
                ['userid' => $first->id, 'courseid' => 0, 'resulttext' => 'orphan']);

            $contexts = array_map('intval', provider::get_contexts_for_userid($first->id)->get_contextids());
            $this->assertContains($context->id, $contexts);
            $this->assertContains($personal->id, $contexts);
            $users = new userlist($context, 'local_geniai');
            provider::get_users_in_context($users);
            $this->assertEqualsCanonicalizing([$first->id, $second->id], $users->get_userids());

            writer::reset();
            provider::export_user_data(new approved_contextlist($first, 'local_geniai', $contexts));
            $path = [get_string('pluginname', 'local_geniai'), 'Legacy analysis'];
            $this->assertSame('first',
                writer::with_context($context)->get_data(array_merge($path, [(string)$firstid]))->resulttext);
            $this->assertSame('orphan',
                writer::with_context($personal)->get_data(array_merge($path, [(string)$orphan]))->resulttext);

            provider::delete_data_for_users(new approved_userlist($context, 'local_geniai', [$first->id]));
            $this->assertFalse($DB->record_exists('local_geniai_analysis', ['id' => $firstid]));
            $this->assertTrue($DB->record_exists('local_geniai_analysis', ['id' => $secondid]));
            $this->assertTrue($DB->record_exists('local_geniai_analysis', ['id' => $orphan]));
            provider::delete_data_for_all_users_in_context($personal);
            $this->assertFalse($DB->record_exists('local_geniai_analysis', ['id' => $orphan]));
            $this->assertTrue($DB->record_exists('local_geniai_analysis', ['id' => $secondid]));
        } finally {
            $DB->get_manager()->drop_table($table);
            writer::reset();
        }
    }
}
