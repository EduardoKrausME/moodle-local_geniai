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
 * Course Panda Video discovery.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai\panda;

/**
 * Collect Panda video activities without depending on optional module code.
 */
class course_videos {
    /**
     * Validate a Panda video UUID.
     *
     * @param string $id Video identifier.
     * @return bool
     */
    public static function uuid(string $id): bool {
        return (bool)preg_match("/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD", $id);
    }

    /**
     * Extract a video ID from an identifier or a trusted Panda player/dashboard URL.
     *
     * @param string $value Stored source.
     * @return string
     */
    public static function video_id(string $value): string {
        $value = trim($value);
        if (self::uuid($value)) {
            return strtolower($value);
        }
        $url = parse_url($value);
        $host = strtolower($url["host"] ?? "");
        if (($url["scheme"] ?? "") !== "https" ||
                !preg_match("/(^|\.)pandavideo\.com(\.br)?$/D", $host)) {
            return "";
        }
        parse_str($url["query"] ?? "", $params);
        $id = $params["v"] ?? basename(rtrim($url["path"] ?? "", "/"));
        return is_string($id) && self::uuid($id) ? strtolower($id) : "";
    }

    /**
     * Discover activities and flag restrictions before sharing content course-wide.
     *
     * @param int $courseid Course ID.
     * @return array
     */
    public static function discover(int $courseid): array {
        global $DB;
        $modinfo = get_fast_modinfo($courseid, -1);
        $rows = [];
        foreach (["pandavideo" => "pandaurl", "supervideo" => "videourl"] as $module => $field) {
            $instances = $modinfo->get_instances_of($module);
            if (!$instances) {
                continue;
            }
            $records = $DB->get_records("{$module}", ["course" => $courseid]);
            foreach ($instances as $instance => $cm) {
                $record = $records[$instance] ?? null;
                if (!$record || !empty($cm->deletioninprogress)) {
                    continue;
                }
                if ($module === "supervideo" && ($record->origem ?? "") !== "pandavideo") {
                    continue;
                }
                $section = $modinfo->get_section_info($cm->sectionnum);
                $restricted = !$cm->visible || !$cm->visibleoncoursepage || !empty($cm->availability) ||
                    !$section || !$section->visible || !empty($section->availability) || !empty($cm->groupingid);
                $rows[$cm->id] = [
                    "cmid" => (int)$cm->id,
                    "name" => (string)$record->name,
                    "source" => self::video_id((string)$record->{$field}),
                    "module" => $module,
                    "restricted" => $restricted,
                ];
            }
        }
        ksort($rows);
        return $rows;
    }

    /**
     * Determine if an eligible subtitle exists in the tutor language.
     *
     * @param array $video Video metadata.
     * @param string $lang Tutor language.
     * @return bool
     */
    public static function has_transcript(array $video, string $lang): bool {
        foreach ($video["subtitles"] ?? [] as $subtitle) {
            if (strcasecmp((string)($subtitle["srclang"] ?? ""), $lang) === 0 &&
                    !in_array(strtolower((string)($subtitle["status"] ?? "ready")), ["queued", "processing", "failed"], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return a stable fingerprint for the current activity set and admin exclusions.
     *
     * @param array $rows Activity rows.
     * @param array $excluded Excluded course module IDs.
     * @return string
     */
    public static function fingerprint(array $rows, array $excluded): string {
        sort($excluded, SORT_NUMERIC);
        return hash("sha256", json_encode([$rows, $excluded], JSON_THROW_ON_ERROR));
    }
}
