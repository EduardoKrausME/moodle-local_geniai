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
 * geniaicontroller_chatgpt.php
 *
 * @package   geniaicontroller_chatgpt
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$string['pluginname'] = 'ChatGPT / OpenAI';
$string['privacy:metadata:openai'] = 'Messages and contextual instructions are sent to the OpenAI Responses API. They may contain user-supplied personal information. The controller sends the request with store disabled; remote processing and retention are governed by the service and account configuration.';
$string['privacy:metadata:openai:input'] = 'User-provided messages, previous conversation messages, and contextual instructions such as the course content and user\'s language.';
$string['privacy:metadata:openai:model'] = 'The AI model selected for the request.';
$string['settings_desc'] = 'Connection and generation settings for the OpenAI controller.';
