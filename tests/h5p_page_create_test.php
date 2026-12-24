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

use local_geniai\h5p\page_create;
use local_geniai\vo\local_geniai_h5p;

/**
 * Tests for saving submitted H5P form data.
 *
 * @package local_geniai
 * @copyright 2026 Eduardo Kraus
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_geniai\h5p\page_create
 */
final class h5p_page_create_test extends \advanced_testcase {
    /**
     * Nested H5P fields are preserved when creating and updating a draft.
     */
    public function test_save_nested_h5p_data(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $h5p = new local_geniai_h5p();
        $h5p->contextid = \context_course::instance($course->id)->id;
        $h5p->type = 'InteractiveBook';
        $creator = new page_create();
        $creator->set_h5p($h5p);
        $submitted = (object)[
            'contextid' => (string)$h5p->contextid,
            'type' => $h5p->type,
            'title' => 'Draft',
            'config' => ['baseColor' => '#1768c4', 'nested' => ['items' => ['<p>Content</p>']]],
            'pages' => [
                0 => ['title' => 'Page', 'type' => 'Column', 'content' => ['html' => '<p>Content</p>']],
            ],
        ];

        $creator->save($submitted);
        $record = $DB->get_record('local_geniai_h5p', ['id' => $h5p->id], '*', MUST_EXIST);
        $this->assertSame($submitted->config, json_decode($record->data, true)['config']);
        $this->assertSame('#1768c4', get_config('local_geniai', 'base_color'));
        $page = $DB->get_record('local_geniai_h5ppages', ['h5pid' => $h5p->id], '*', MUST_EXIST);
        $this->assertSame($submitted->pages[0], json_decode($page->data, true));

        $submitted->title = 'Updated draft';
        $submitted->pages[0]['title'] = 'Updated page';
        $creator->save($submitted);
        $this->assertSame('Updated draft', $DB->get_field('local_geniai_h5p', 'title', ['id' => $h5p->id]));
        $this->assertSame('Updated page', $DB->get_field('local_geniai_h5ppages', 'title', ['id' => $page->id]));
        $this->assertEquals(1, $DB->count_records('local_geniai_h5ppages', ['h5pid' => $h5p->id]));
    }

    /**
     * Malformed nested fields must not update the draft or remove existing pages.
     */
    public function test_invalid_submission_preserves_existing_pages(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $h5p = new local_geniai_h5p();
        $h5p->contextid = \context_course::instance($course->id)->id;
        $h5p->type = 'InteractiveBook';
        $creator = new page_create();
        $creator->set_h5p($h5p);
        $valid = (object)[
            'contextid' => (string)$h5p->contextid,
            'type' => $h5p->type,
            'title' => 'Original draft',
            'config' => ['baseColor' => '#1768c4'],
            'pages' => [0 => ['title' => 'Original page', 'type' => 'Column']],
        ];
        $creator->save($valid);
        $page = $DB->get_record('local_geniai_h5ppages', ['h5pid' => $h5p->id], '*', MUST_EXIST);

        $invalidfields = [
            ['config' => 'invalid'],
            ['config' => ['baseColor' => ['invalid']]],
            ['pages' => 'invalid'],
            ['pages' => [0 => 'invalid']],
            ['pages' => [0 => ['title' => ['invalid'], 'type' => 'Column']]],
            ['pages' => [0 => ['title' => 'Invalid']]],
            ['pages' => ['invalid key' => ['title' => 'Invalid', 'type' => 'Column']]],
        ];
        foreach ($invalidfields as $fields) {
            $submitted = (object)array_merge((array)$valid, ['title' => 'Invalid draft'], $fields);
            try {
                $creator->save($submitted);
                $this->fail('The malformed submission was accepted.');
            } catch (\invalid_parameter_exception $e) {
                $this->assertSame('Original draft', $DB->get_field('local_geniai_h5p', 'title', ['id' => $h5p->id]));
                $this->assertSame('Original page', $DB->get_field('local_geniai_h5ppages', 'title', ['id' => $page->id]));
                $this->assertSame('#1768c4', get_config('local_geniai', 'base_color'));
                $this->assertEquals(1, $DB->count_records('local_geniai_h5ppages', ['h5pid' => $h5p->id]));
            }
        }
    }

    /**
     * A new draft must use the context already authorised by the page.
     */
    public function test_save_rejects_context_mismatch(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $h5p = new local_geniai_h5p();
        $h5p->contextid = \context_course::instance($course->id)->id;
        $h5p->type = 'InteractiveBook';
        $creator = new page_create();
        $creator->set_h5p($h5p);
        try {
            $creator->save((object)[
                'contextid' => (string)\context_system::instance()->id,
                'type' => 'InteractiveBook',
                'title' => 'Invalid draft',
            ]);
            $this->fail('A different context was accepted.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertFalse($DB->record_exists('local_geniai_h5p', ['title' => 'Invalid draft']));
        }
    }
}
