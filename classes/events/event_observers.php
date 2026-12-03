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
 * Event observers file.
 *
 * @package     local_geniai
 * @copyright   2024 Eduardo Kraus https://eduardokraus.com/
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai\events;

use core\event\base;
use local_geniai\panda\course_tutor;

/**
 * Class event_observers
 *
 * @package local_geniai\events
 */
class event_observers {

    /**
     * global courseid
     *
     * @var int
     */
    public static $courseid = 0;

    /**
     * course_viewed function.
     *
     * @param \core\event\base $event
     */
    public static function course_viewed(base $event) {
        $data = $event->get_data();
        self::$courseid = $data["courseid"];
        if (course_tutor::enabled() && self::$courseid > SITEID) {
            course_tutor::queue_if_due((int)self::$courseid);
        }
    }

    /**
     * Queue reconciliation after a video activity is created, updated or deleted.
     *
     * @param base $event Moodle course module event.
     */
    public static function video_changed(base $event): void {
        if (!course_tutor::enabled()) {
            return;
        }
        $data = $event->get_data();
        $module = $data["other"]["modulename"] ?? "";
        if (in_array($module, ["pandavideo", "supervideo"], true) && $event->courseid > SITEID) {
            course_tutor::queue((int)$event->courseid);
        }
    }
}
