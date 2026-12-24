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
 * Report for geniai.
 *
 * @package   local_geniai
 * @copyright 2024 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once("../../config.php");

require_login();
require_sesskey();

$filename = required_param("filename", PARAM_ALPHANUMEXT);
$ownerid = optional_param("userid", (int)$USER->id, PARAM_INT);
$allowedfiles = $USER->local_geniai_audiofiles ?? [];
$canmanage = has_capability("local/geniai:manage", context_system::instance());

if (!$canmanage && ($ownerid !== (int)$USER->id || empty($allowedfiles[$filename]))) {
    throw new required_capability_exception(context_system::instance(), "local/geniai:manage", "nopermissions", "");
}

$filepath = \local_geniai\local\audio_store::get_path($ownerid, $filename);
// Preserve access to pre-upgrade recordings only when the current session proves ownership.
if ($filepath === null && $ownerid === (int)$USER->id && !empty($allowedfiles[$filename])
        && preg_match('/\A[0-9a-f]{13}\z/', $filename)) {
    $legacy = "{$CFG->dataroot}/temp/{$filename}.mp3";
    if (is_file($legacy) && !is_link($legacy) && is_readable($legacy)) {
        $filepath = $legacy;
    }
}
if ($filepath === null || !is_readable($filepath)) {
    throw new moodle_exception("filenotfound");
}

while (ob_get_level()) {
    ob_end_clean();
}

header("Content-Disposition: inline; filename=\"{$filename}.mp3\"");
header("Content-Type: audio/mpeg");
header("Content-Length: " . filesize($filepath));
readfile($filepath);
exit;
