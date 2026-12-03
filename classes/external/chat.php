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

namespace local_geniai\external;

use context_course;
use Exception;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;
use local_geniai\gpt\chatgpt;
use local_geniai\markdown\parse_markdown;
use stdClass;

defined('MOODLE_INTERNAL') || die;
global $CFG;
require_once("{$CFG->dirroot}/lib/externallib.php");

/**
 * Chat file.
 *
 * @package     local_geniai
 * @copyright   2024 Eduardo Kraus https://eduardokraus.com/
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat extends external_api {
    /**
     * Parameters received by the webservice.
     *
     * @return external_function_parameters
     */
    public static function api_parameters() {
        return new external_function_parameters([
            "message" => new external_value(PARAM_RAW, "The message value"),
            "courseid" => new external_value(PARAM_INT, "The Course ID"),
            "audio" => new external_value(PARAM_RAW, "The message value", VALUE_DEFAULT, null, NULL_ALLOWED),
            "lang" => new external_value(PARAM_RAW, "The language value", VALUE_DEFAULT, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Return structure for the webservice.
     *
     * @return external_single_structure
     */
    public static function api_returns() {
        return new external_single_structure([
            "result" => new external_value(PARAM_BOOL, "Operation status", VALUE_REQUIRED),
            "format" => new external_value(PARAM_TEXT, "Response format", VALUE_REQUIRED),
            "content" => new external_value(PARAM_RAW, "The content result", VALUE_REQUIRED),
            "content_html" => new external_value(PARAM_RAW, "The content HTML result", VALUE_OPTIONAL),
            "transcription" => new external_value(PARAM_RAW, "The content transcription", VALUE_OPTIONAL),
            "content_transcription" => new external_value(PARAM_RAW, "The content transcription", VALUE_OPTIONAL),
        ]);
    }

    /**
     * Chat API.
     *
     * @param string $message
     * @param int $courseid
     * @param null $audio
     * @param null $lang
     * @return array
     * @throws \coding_exception
     * @throws \core_external\restricted_context_exception
     * @throws \dml_exception
     * @throws \invalid_parameter_exception
     * @throws \moodle_exception
     * @throws \require_login_exception
     * @throws \Exception
     */
    public static function api($message, $courseid, $audio = null, $lang = null) {
        global $DB, $CFG, $USER, $SITE;

        $params = self::validate_parameters(self::api_parameters(), [
            "message" => $message,
            "courseid" => $courseid,
            "audio" => $audio,
            "lang" => $lang,
        ]);

        $course = $DB->get_record("course", ["id" => $params["courseid"]], "*", MUST_EXIST);
        require_login($course);

        $context = context_course::instance($course->id);
        self::validate_context($context);

        if (\local_geniai\panda\course_tutor::enabled()) {
            $assistant = \local_geniai\panda\course_tutor::ready_id((int)$course->id);
            $question = trim((string)$params["message"]);
            if ($assistant === "" || \core_text::strlen($question) < 5 ||
                    \core_text::strlen($question) > 500 || !empty($params["audio"])) {
                return ["result" => false, "format" => "text", "content" => get_string("panda_chat_error", "local_geniai")];
            }
            $lock = \core\lock\lock_config::get_lock_factory("local_geniai_panda_chat")->get_lock(
                "user_" . $USER->id, 0
            );
            if (!$lock) {
                return ["result" => false, "format" => "text", "content" => get_string("panda_busy", "local_geniai")];
            }
            try {
                $answer = (new \local_geniai\panda\socket_chat())->ask($assistant, $question);
                return ["result" => true, "format" => "text", "content" => $answer];
            } catch (\Throwable $e) {
                return ["result" => false, "format" => "text", "content" => get_string("panda_chat_error", "local_geniai")];
            } finally {
                $lock->release();
            }
        }

        if (empty($USER->geniai[$course->id]) || !is_array($USER->geniai[$course->id])) {
            $USER->geniai[$course->id] = [];
        }

        $returntranscription = false;
        if (!empty($params["audio"])) {
            $transcription = api::transcriptions_base64($params["audio"], $params["lang"] ?: current_language());

            if (!empty($transcription["error"])) {
                return [
                    "result" => false,
                    "format" => "text",
                    "content" => s($transcription["error"]),
                ];
            }

            $returntranscription = $transcription["text"];
            $audiohtml = "<audio controls autoplay src='" .
                $CFG->wwwroot . "/local/geniai/load-audio-temp.php?filename=" .
                urlencode($transcription["filename"]) . "&sesskey=" . sesskey() . "'></audio>" .
                "<div class=\"transcription\">" . s($transcription["text"]) . "</div>";

            $messageforhistory = [
                "role" => "user",
                "content" => $transcription["text"],
                "content_transcription" => $transcription["text"],
                "content_html" => $audiohtml,
            ];
        } else {
            $messageforhistory = [
                "role" => "user",
                "content" => trim(strip_tags($params["message"])),
            ];
        }
        $USER->geniai[$course->id][] = $messageforhistory;

        $textmodules = self::course_sections($course);
        $geniainame = get_config("local_geniai", "geniainame");
        $promptdata = (object) [
            "geniainame" => $geniainame,
            "sitename" => $SITE->fullname,
            "coursename" => $course->fullname,
            "courseurl" => "{$CFG->wwwroot}/course/view.php?id={$course->id}",
            "modules" => $textmodules,
            "userlang" => $USER->lang,
        ];

        $promptmessage = [
            "role" => "system",
            "content" => get_string("prompt_chat_system", "local_geniai", $promptdata),
        ];

        $messages = array_slice($USER->geniai[$course->id], -9);
        array_unshift($messages, $promptmessage);

        $gpt = chatgpt::completions(array_values($messages));
        if (isset($gpt["error"])) {
            $parsemarkdown = new parse_markdown();
            $content = $parsemarkdown->markdown_text($gpt["error"]["message"]);

            return [
                "result" => false,
                "format" => "text",
                "content" => $content,
                "content_html" => $content,
                "transcription" => $returntranscription,
                "content_transcription" => $returntranscription,
            ];
        }

        if (isset($gpt["choices"][0]["message"]["content"])) {
            $content = $gpt["choices"][0]["message"]["content"];

            $parsemarkdown = new parse_markdown();
            $contenthtml = $parsemarkdown->markdown_text($content);

            $USER->geniai[$course->id][] = [
                "role" => "assistant",
                "content" => $content,
                "content_html" => $contenthtml,
            ];

            return [
                "result" => true,
                "format" => "html",
                "content" => $contenthtml,
                "content_html" => $contenthtml,
                "transcription" => $returntranscription,
                "content_transcription" => $returntranscription,
            ];
        }

        return [
            "result" => false,
            "format" => "text",
            "content" => "Error...",
        ];
    }

    /**
     * course_sections
     *
     * @param stdClass $course
     * @return string
     * @throws Exception
     */
    private static function course_sections($course) { // phpcs:disable moodle.Commenting.InlineComment.TypeHintingForeach
        global $USER;

        $textmodules = "";
        $modinfo = get_fast_modinfo($course->id, $USER->id);
        /** @var stdClass $sectioninfo */
        foreach ($modinfo->get_section_info_all() as $sectionnum => $sectioninfo) {
            if (empty($modinfo->sections[$sectionnum])) {
                continue;
            }

            $sectionname = get_section_name($course->id, $sectioninfo);
            $textmodules .= "* {$sectionname} \n";

            foreach ($modinfo->sections[$sectionnum] as $cmid) {
                $cm = $modinfo->cms[$cmid];
                if (!$cm->uservisible) {
                    continue;
                }

                $summary = null;
                if (isset($cm->summary)) {
                    $summary = format_string($cm->summary);
                    $summary = preg_replace('/<img[^>]*>/', "", $summary);
                    $summary = preg_replace('/\s+/', ' ', $summary);
                    $summary = trim(strip_tags($summary));
                }

                $url = $cm->url ? $cm->url->out(false) : "";
                $textmodules .= "** [{$cm->name}]({$url})\n";
                if (isset($summary[5])) {
                    $textmodules .= "*** summary: {$summary}\n";
                }
            }
        }

        return $textmodules;
    }
}
