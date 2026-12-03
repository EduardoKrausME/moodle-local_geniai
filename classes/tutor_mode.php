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
 * Tutor mode settings.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai;

use moodle_url;

/**
 * Available tutor modes and Panda Video settings links.
 */
class tutor_mode {
    /**
     * Get the available tutor modes.
     *
     * @param array $installedmodules Installed activity modules and versions.
     * @return array
     */
    public static function get_options(array $installedmodules): array {
        $options = [
            "none" => get_string("mode_name_none", "local_geniai"),
            "geniai" => get_string("mode_name_geniai", "local_geniai"),
        ];
        if (isset($installedmodules["supervideo"]) || isset($installedmodules["pandavideo"])) {
            $options["pandavideo"] = get_string("mode_name_pandavideo", "local_geniai");
        }
        return $options;
    }

    /**
     * Prepare the settings description for installed video modules.
     *
     * @param array $installedmodules Installed activity modules and versions.
     * @return array
     */
    public static function get_template_data(array $installedmodules): array {
        $supervideo = isset($installedmodules["supervideo"]);
        $pandavideo = isset($installedmodules["pandavideo"]);
        return [
            "available" => $supervideo || $pandavideo,
            "supervideo" => $supervideo,
            "pandavideo" => $pandavideo,
            "supervideourl" => $supervideo ?
                (new moodle_url("/admin/settings.php", ["section" => "modsettingsupervideo"]))->out(false) : "",
            "pandavideourl" => $pandavideo ?
                (new moodle_url("/admin/settings.php", ["section" => "modsettingpandavideo"]))->out(false) : "",
        ];
    }
}
