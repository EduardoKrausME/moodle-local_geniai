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
 * Tests for tutor mode settings.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai;

/**
 * Test the four supported video plugin installation combinations.
 *
 * @covers \local_geniai\tutor_mode
 */
final class tutor_mode_test extends \advanced_testcase {
    /**
     * Verify mode availability and settings links.
     *
     * @dataProvider installed_modules_provider
     * @param array $modules Installed activity modules.
     * @param bool $supervideo Whether Super Video is installed.
     * @param bool $pandavideo Whether Panda Video is installed.
     */
    public function test_installed_modules(array $modules, bool $supervideo, bool $pandavideo): void {
        $available = $supervideo || $pandavideo;
        $options = tutor_mode::get_options($modules);
        $expected = $available ? ["none", "geniai", "pandavideo"] : ["none", "geniai"];
        $this->assertSame($expected, array_keys($options));

        $data = tutor_mode::get_template_data($modules);
        $this->assertSame($available, $data["available"]);
        $this->assertSame($supervideo, $data["supervideo"]);
        $this->assertSame($pandavideo, $data["pandavideo"]);
        if ($supervideo) {
            $this->assertStringContainsString("section=modsettingsupervideo", $data["supervideourl"]);
        } else {
            $this->assertSame("", $data["supervideourl"]);
        }
        if ($pandavideo) {
            $this->assertStringContainsString("section=modsettingpandavideo", $data["pandavideourl"]);
        } else {
            $this->assertSame("", $data["pandavideourl"]);
        }
    }

    /**
     * Installation combinations.
     *
     * @return array
     */
    public static function installed_modules_provider(): array {
        return [
            "neither" => [["forum" => 2025041400], false, false],
            "supervideo" => [["supervideo" => 2026010100], true, false],
            "pandavideo" => [["pandavideo" => 2026010100], false, true],
            "both" => [["supervideo" => 2026010100, "pandavideo" => 2026010100], true, true],
        ];
    }
}
