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
 * Administrator course Panda tutor configuration.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . "/../../config.php");

use local_geniai\panda\course_tutor;
use local_geniai\panda\course_videos;

$id = required_param("id", PARAM_INT);
$course = get_course($id);
require_login($course);
if (!is_siteadmin() || $id <= SITEID || !course_tutor::enabled()) {
    throw new moodle_exception("nopermissions", "error", "", get_string("panda_configure", "local_geniai"));
}
$context = context_course::instance($id);
$url = new moodle_url("/local/geniai/panda_tutor.php", ["id" => $id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string("panda_configure", "local_geniai"));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout("admin");

if (data_submitted()) {
    require_sesskey();
    course_tutor::select($id, optional_param_array("listed", [], PARAM_INT), optional_param_array("selected", [], PARAM_INT));
    redirect($url, get_string("panda_saved", "local_geniai"));
}
course_tutor::queue_if_due($id);
$state = course_tutor::state($id);
$rows = [];
$missing = false;
foreach (course_videos::discover($id) as $row) {
    $status = $state["details"][$row["cmid"]] ?? "pending";
    $row["name"] = format_string($row["name"], true, ["context" => $context]);
    $row["checked"] = !in_array($row["cmid"], $state["excluded"] ?? [], true);
    $row["notranscript"] = $status === "notranscript";
    $row["unavailable"] = $status === "unavailable";
    $row["pending"] = $status === "pending";
    $missing = $missing || $row["notranscript"];
    $rows[] = $row;
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template("local_geniai/panda_tutor_settings", [
    "action" => $url->out(false),
    "sesskey" => sesskey(),
    "id" => $id,
    "rows" => $rows,
    "missing" => $missing,
    "notoken" => course_tutor::token() === "",
    "syncerror" => ($state["status"] ?? "") === "error",
    "backurl" => (new moodle_url("/course/view.php", ["id" => $id]))->out(false),
]);
echo $OUTPUT->footer();
