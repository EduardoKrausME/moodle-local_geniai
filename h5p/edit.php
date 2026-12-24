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
 * Creat file.
 *
 * @package   local_geniai
 * @copyright 2024 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\notification;
use local_geniai\h5p\page_create;
use local_geniai\h5p\page_header;
use local_geniai\vo\local_geniai_h5p;

require("../../../config.php");
require("{$CFG->libdir}/editor/tiny/lib.php");

require_login();

$id = optional_param("id", 0, PARAM_INT);
if ($id) {
    /** @var local_geniai_h5p $h5p */
    $h5p = $DB->get_record("local_geniai_h5p", ["id" => $id]);
    $contextid = $h5p->contextid;
    $type = $h5p->type;
} else {
    $contextid = optional_param("contextid", context_system::instance()->id, PARAM_INT);
    $type = optional_param("type", "", PARAM_TEXT);
    $h5p = new local_geniai_h5p();

    $h5p->type = $type;
    $h5p->contextid = $contextid;
}
$context = context::instance_by_id($contextid);

$apikey = get_config("local_geniai", "apikey");
if (!isset($apikey[9])) {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url(new moodle_url("/local/geniai/h5p/index.php", ["contextid" => $context->id, "type" => $type]));
    echo $OUTPUT->header();
    $message = get_string("h5p-no-apikey", "local_geniai", "{$CFG->wwwroot}/admin/settings.php?section=local_geniai");
    notification::add($message, "error");
    echo $OUTPUT->footer();
    die;
}

$params = $id ? ["id" => $id] : ["contextid" => $contextid, "type" => $type];
$cburl = new moodle_url("/local/geniai/h5p/edit.php", $params);
$header = new page_header();
$header->header($cburl, $context, $type);
$PAGE->set_title($h5p->title);
$PAGE->requires->jquery_plugin("ui");
$PAGE->requires->jquery_plugin("ui-css");

$editor = new tiny_texteditor();
$editor->head_setup();

echo $OUTPUT->header();
echo $OUTPUT->box_start("geniai-page-maxwidth-1200");
echo $OUTPUT->heading($h5p->title, 2);

$page = new page_create();
$page->set_h5p($h5p);

if (optional_param("delete", false, PARAM_INT)) {
    require_sesskey();

    $page->delete();
    redirect(new moodle_url("/local/geniai/h5p/index.php", ["contextid" => $page->get_h5p()->contextid]),
        get_string("h5p-delete-success", "local_geniai"));
    die;
}

$submitted = data_submitted();
if ($submitted && isset($submitted->POST) && is_string($submitted->POST) && $submitted->POST) {
    require_sesskey();

    $page->save($submitted);

    $contentbankid = optional_param("contentbankitem", false, PARAM_INT);
    if ($contentbankid) {
        $page->send_contentbank($contentbankid);
    } else if (optional_param("contentbank", false, PARAM_TEXT)) {
        $page->send_contentbank();
    }

    redirect(new moodle_url("/local/geniai/h5p/edit.php", ["id" => $page->get_h5p()->id]));
    die();
} else {
    $page->edit();
}

echo $OUTPUT->box_end();
echo $OUTPUT->footer();
