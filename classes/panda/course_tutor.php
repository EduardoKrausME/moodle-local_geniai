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
 * Per-course Panda tutor synchronization and presentation.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai\panda;

use core\task\manager;
use local_geniai\task\sync_panda_tutor;

/**
 * Reconcile one locally managed tutor per course.
 */
class course_tutor {
    /**
     * Check the configured global tutor mode.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return get_config("local_geniai", "mode") === "pandavideo";
    }

    /**
     * Read an existing token, preferring the dedicated Panda module.
     *
     * @return string
     */
    public static function token(): string {
        $modules = \core_plugin_manager::instance()->get_installed_plugins("mod");
        foreach (["pandavideo", "supervideo"] as $module) {
            if (isset($modules[$module])) {
                $token = trim((string)get_config($module, "panda_token"));
                if ($token !== "" && !preg_match("/[\r\n]/", $token)) {
                    return $token;
                }
            }
        }
        return "";
    }

    /**
     * Load locally managed course state.
     *
     * @param int $courseid Course ID.
     * @return array
     */
    public static function state(int $courseid): array {
        return json_decode((string)get_config("local_geniai", "panda_course_" . $courseid), true) ?: [];
    }

    /**
     * Persist course state.
     *
     * @param int $courseid Course ID.
     * @param array $state State.
     */
    private static function save(int $courseid, array $state): void {
        set_config("panda_course_" . $courseid, json_encode($state, JSON_THROW_ON_ERROR), "local_geniai");
    }

    /**
     * Acquire a course-scoped lock.
     *
     * @param int $courseid Course ID.
     * @return \core\lock\lock|false
     */
    private static function lock(int $courseid) {
        return \core\lock\lock_config::get_lock_factory("local_geniai_panda")->get_lock("course_" . $courseid, 10);
    }

    /**
     * Queue a deduplicated background reconciliation.
     *
     * @param int $courseid Course ID.
     */
    public static function queue(int $courseid): void {
        if (!self::enabled() || self::token() === "" || $courseid <= SITEID) {
            return;
        }
        $task = new sync_panda_tutor();
        $task->set_custom_data(["courseid" => $courseid]);
        manager::queue_adhoc_task($task, true);
    }

    /**
     * Refresh processing status periodically on course access.
     *
     * @param int $courseid Course ID.
     */
    public static function queue_if_due(int $courseid): void {
        if ((int)(self::state($courseid)["checked"] ?? 0) < time() - 300 &&
                (self::state($courseid) || course_videos::discover($courseid))) {
            self::queue($courseid);
        }
    }

    /**
     * Save explicit selections without excluding activities added since the form opened.
     *
     * @param int $courseid Course ID.
     * @param array $listed Displayed activity IDs.
     * @param array $selected Selected activity IDs.
     */
    public static function select(int $courseid, array $listed, array $selected): void {
        $lock = self::lock($courseid);
        if (!$lock) {
            throw new \moodle_exception("panda_busy", "local_geniai");
        }
        try {
            $state = self::state($courseid);
            $rows = course_videos::discover($courseid);
            $excluded = array_intersect(array_keys($rows), $state["excluded"] ?? []);
            foreach (array_intersect(array_keys($rows), $listed) as $cmid) {
                $excluded = array_diff($excluded, [$cmid]);
                if (!in_array($cmid, $selected, true)) {
                    $excluded[] = $cmid;
                }
            }
            $state["excluded"] = array_values($excluded);
            $state["status"] = "pending";
            $state["checked"] = 0;
            self::save($courseid, $state);
        } finally {
            $lock->release();
        }
        self::queue($courseid);
    }

    /**
     * Resolve the desired remote video set and per-activity status.
     *
     * @param api $api REST client.
     * @param array $rows Course videos.
     * @param array $excluded Excluded activities.
     * @param string $lang Tutor language.
     * @return array
     */
    public static function desired(api $api, array $rows, array $excluded, string $lang): array {
        $wanted = [];
        $details = [];
        $cache = [];
        foreach ($rows as $cmid => $row) {
            $source = $row["source"];
            $status = "unavailable";
            $id = "";
            if ($source !== "") {
                try {
                    $video = $cache[$source] ?? ($cache[$source] = $api->video($source));
                    $id = (string)($video["id"] ?? "");
                    if (course_videos::uuid($id) && ($video["status"] ?? "") === "CONVERTED") {
                        $status = course_videos::has_transcript($video, $lang) ? "eligible" : "notranscript";
                    }
                } catch (\RuntimeException $e) {
                    if ($e->getMessage() !== "Panda API HTTP 404") {
                        throw $e;
                    }
                }
            }
            $details[$cmid] = $status;
            if ($status === "eligible" && !$row["restricted"] && !in_array($cmid, $excluded, true)) {
                $wanted[$id] = $id;
            }
        }
        return [array_values($wanted), $details];
    }

    /**
     * Synchronize the local selection using the actual remote bindings.
     *
     * @param int $courseid Course ID.
     */
    public static function sync(int $courseid): void {
        global $DB, $CFG;
        if (!self::enabled() || !($token = self::token()) ||
                !$DB->record_exists("course", ["id" => $courseid])) {
            return;
        }
        $lock = self::lock($courseid);
        if (!$lock) {
            throw new \RuntimeException("Panda tutor synchronization lock unavailable");
        }
        $state = self::state($courseid);
        try {
            $state["checked"] = time();
            $state["status"] = "pending";
            self::save($courseid, $state);
            $account = hash("sha256", $token);
            if (!empty($state["account"]) && $state["account"] !== $account) {
                throw new \RuntimeException("Panda token changed; verify the original account before synchronization");
            }
            $course = get_course($courseid);
            $lang = $state["lang"] ?? ($course->lang ?: $CFG->lang);
            $lang = strpos($lang, "pt") === 0 ? "pt-BR" : (strpos($lang, "es") === 0 ? "es" : "en");
            $rows = course_videos::discover($courseid);
            $excluded = array_values(array_intersect(array_keys($rows), $state["excluded"] ?? []));
            $api = new api($token);
            [$wanted, $details] = self::desired($api, $rows, $excluded, $lang);
            $state["details"] = $details;
            $state["excluded"] = $excluded;
            $state["fingerprint"] = course_videos::fingerprint($rows, $excluded);
            $state["lang"] = $lang;
            $state["account"] = $account;
            self::save($courseid, $state);
            $id = (string)($state["id"] ?? "");
            if (!$id && $wanted) {
                // Recover a managed assistant after an ambiguous create response instead of purchasing twice.
                $name = "Moodle " . substr(hash("sha256", $CFG->wwwroot), 0, 12) . " #" . $courseid;
                $matches = [];
                foreach ($api->request("GET", "/assist-ai/assistants") as $assistant) {
                    if (($assistant["name"] ?? "") === $name && course_videos::uuid((string)($assistant["id"] ?? ""))) {
                        $matches[] = $assistant["id"];
                    }
                }
                if (count($matches) > 1) {
                    throw new \RuntimeException("Multiple managed Panda tutors");
                }
                if ($matches) {
                    $id = reset($matches);
                } else {
                    $response = $api->request("POST", "/assist-ai/buy_and_create", [
                        "video_ids" => array_slice($wanted, 0, 50),
                        "lang" => $lang,
                        "name" => $name,
                        "open_new_tab" => false,
                        "question_suggestions" => true,
                        "initial_question" => get_string_manager()->get_string("panda_greeting", "local_geniai", null, $lang === "pt-BR" ? "pt_br" : $lang),
                    ]);
                    $id = (string)($response["assistant"]["id"] ?? "");
                }
                if (!course_videos::uuid($id)) {
                    throw new \RuntimeException("Invalid Panda assistant identifier");
                }
                $state["id"] = $id;
                self::save($courseid, $state);
            }
            if (!$id) {
                $state["status"] = "empty";
                self::save($courseid, $state);
                return;
            }
            if (!course_videos::uuid($id)) {
                throw new \RuntimeException("Invalid Panda assistant identifier");
            }
            $remote = $api->request("GET", "/assist-ai/assistant_by_id/" . $id);
            if (!isset($remote["videos"]) || !is_array($remote["videos"])) {
                throw new \RuntimeException("Invalid Panda binding response");
            }
            $bound = array_column($remote["videos"], "id");
            $add = array_values(array_diff($wanted, $bound));
            $remove = array_values(array_diff($bound, $wanted));
            // Disable a tutor with obsolete knowledge before changing remote bindings.
            // Never delete a remote tutor or attached files implicitly.
            if (($remove || !$wanted || !empty($remote["files"])) && ($remote["status"] ?? "") !== "disabled") {
                $api->request("PUT", "/assist-ai/update_assistant_info/" . $id, ["status" => "disabled"]);
                $state["disabled_by_sync"] = true;
                self::save($courseid, $state);
            }
            foreach (array_chunk($add, 50) as $chunk) {
                $api->request("PUT", "/assist-ai/update_assistant_video_bind/" . $id, ["video_ids" => $chunk, "lang" => $lang]);
            }
            foreach ($remove as $videoid) {
                if (!course_videos::uuid((string)$videoid)) {
                    throw new \RuntimeException("Invalid remote video identifier");
                }
                $api->request("POST", "/assist-ai/remove_assistant_video", ["assistant_id" => $id, "video_id" => $videoid]);
            }
            $remote = $api->request("GET", "/assist-ai/assistant_by_id/" . $id);
            $actual = array_column($remote["videos"] ?? [], "id");
            $exact = !array_diff($wanted, $actual) && !array_diff($actual, $wanted) && empty($remote["files"]);
            if ($wanted && $exact && !empty($state["disabled_by_sync"]) &&
                    ($remote["status"] ?? "") === "disabled" && empty($remote["has_processing_items"]) &&
                    in_array("success", array_column($remote["videos"], "process_status"), true)) {
                $api->request("PUT", "/assist-ai/update_assistant_info/" . $id, ["status" => "ready"]);
                $remote = $api->request("GET", "/assist-ai/assistant_by_id/" . $id);
                $state["disabled_by_sync"] = false;
            }
            $actual = array_column($remote["videos"] ?? [], "id");
            $exact = !array_diff($wanted, $actual) && !array_diff($actual, $wanted) && empty($remote["files"]);
            $state["status"] = $wanted && $exact ? ($remote["status"] ?? "pending") : "empty";
            if ($state["status"] === "ready") {
                foreach ($remote["videos"] as $video) {
                    if (($video["process_status"] ?? "") !== "success") {
                        $state["status"] = "pending";
                    }
                }
            }
            if ($state["fingerprint"] !== course_videos::fingerprint(course_videos::discover($courseid), $excluded)) {
                $state["status"] = "pending";
                $state["checked"] = 0;
            }
            self::save($courseid, $state);
        } catch (\Throwable $e) {
            $state["status"] = "error";
            self::save($courseid, $state);
            // Do not print remote response bodies, tokens or course content into task logs.
            throw new \RuntimeException("Panda tutor synchronization failed: " . get_class($e));
        } finally {
            $lock->release();
        }
    }

    /**
     * Return the ready assistant only when the current user can access its entire course knowledge.
     *
     * @param int $courseid Course ID.
     * @return string Assistant identifier or an empty string.
     */
    public static function ready_id(int $courseid): string {
        if (!self::enabled() || $courseid <= SITEID || !isloggedin() || isguestuser()) {
            return "";
        }
        $context = \context_course::instance($courseid);
        $admin = is_siteadmin();
        if (!$admin && !is_enrolled($context, null, "", true)) {
            return "";
        }
        $state = self::state($courseid);
        $rows = course_videos::discover($courseid);
        $token = self::token();
        if (($state["status"] ?? "") !== "ready" || $token === "" ||
                ($state["account"] ?? "") !== hash("sha256", $token) ||
                !course_videos::uuid((string)($state["id"] ?? "")) ||
                (int)($state["checked"] ?? 0) <= time() - 900 ||
                ($state["fingerprint"] ?? "") !== course_videos::fingerprint($rows, $state["excluded"] ?? [])) {
            return "";
        }
        if (!$admin) {
            $modinfo = get_fast_modinfo($courseid);
            foreach ($rows as $row) {
                if (in_array($row["cmid"], $state["excluded"] ?? [], true) ||
                        ($state["details"][$row["cmid"]] ?? "") !== "eligible" || $row["restricted"]) {
                    continue;
                }
                $cm = $modinfo->get_cm($row["cmid"]);
                if (!$cm->uservisible || !has_capability("mod/" . $row["module"] . ":view", $cm->context)) {
                    return "";
                }
            }
        }
        return $state["id"];
    }

    /**
     * Render the tutor and administrator shortcut in the course footer.
     */
    public static function render(): void {
        global $COURSE, $PAGE, $OUTPUT;
        if (empty($COURSE->id) || $COURSE->id <= SITEID || !isloggedin() || isguestuser() ||
                !$PAGE->get_popup_notification_allowed() || strpos($PAGE->pagetype, "course-view-") !== 0) {
            return;
        }
        $courseid = (int)$COURSE->id;
        $admin = is_siteadmin();
        $ready = self::ready_id($courseid) !== "";
        if (!$admin && !$ready) {
            return;
        }
        echo $OUTPUT->render_from_template("local_geniai/panda_tutor", [
            "admin" => $admin,
            "ready" => $ready,
            "configurl" => (new \moodle_url("/local/geniai/panda_tutor.php", ["id" => $courseid]))->out(false),
        ]);
        if ($ready) {
            $PAGE->requires->js_call_amd("local_geniai/panda_tutor", "init", [$courseid]);
        }
    }
}
