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
 * Panda source and transcript tests.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai\panda;

/**
 * Verify source identifiers, transcript eligibility and stable fingerprints.
 *
 * @covers \local_geniai\panda\course_videos
 */
final class panda_course_videos_test extends \advanced_testcase {
    /**
     * Verify public identifier extraction and reject unrelated hosts.
     */
    public function test_video_id(): void {
        $id = "12345678-1234-1234-1234-123456789abc";
        $this->assertSame($id, course_videos::video_id($id));
        $this->assertSame($id, course_videos::video_id("https://player.pandavideo.com.br/embed/?v=" . $id));
        $this->assertSame("", course_videos::video_id("https://pandavideo.com.br.evil.example/?v=" . $id));
        $this->assertSame("", course_videos::video_id("https://youtube.com/watch?v=" . $id));
    }

    /**
     * Verify absence of a transcript does not qualify a video.
     */
    public function test_has_transcript(): void {
        $this->assertFalse(course_videos::has_transcript([], "pt-BR"));
        $this->assertFalse(course_videos::has_transcript(["subtitles" => [["srclang" => "en"]]], "pt-BR"));
        $this->assertTrue(course_videos::has_transcript(["subtitles" => [["srclang" => "pt-BR"]]], "pt-BR"));
        $this->assertFalse(course_videos::has_transcript(
            ["subtitles" => [["srclang" => "pt-BR", "status" => "processing"]]], "pt-BR"
        ));
    }

    /**
     * Verify exclusions and activity changes invalidate a cached tutor.
     */
    public function test_fingerprint(): void {
        $rows = [1 => ["source" => "first"], 2 => ["source" => "second"]];
        $this->assertSame(course_videos::fingerprint($rows, [1, 2]), course_videos::fingerprint($rows, [2, 1]));
        $this->assertNotSame(course_videos::fingerprint($rows, [1]), course_videos::fingerprint($rows, []));
        $this->assertNotSame(course_videos::fingerprint($rows, []), course_videos::fingerprint([1 => $rows[1]], []));
    }
}
