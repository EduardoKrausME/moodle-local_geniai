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
 * Panda Video tutor REST client.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai\panda;

/**
 * Panda Video API requests. Credentials never leave the server.
 */
class api {
    /** @var string API token. */
    private $token;

    /**
     * Constructor.
     *
     * @param string $token Panda API token.
     */
    public function __construct(string $token) {
        $this->token = $token;
    }

    /**
     * Send a JSON request to a fixed Panda API host.
     *
     * @param string $method HTTP method.
     * @param string $path API path.
     * @param array|null $body JSON body.
     * @param bool $video Whether this is a video endpoint.
     * @return array
     */
    public function request(string $method, string $path, ?array $body = null, bool $video = false): array {
        global $CFG;
        require_once($CFG->libdir . "/filelib.php");
        $host = $video ? "https://api-v2.pandavideo.com.br" : "https://api-v2.pandavideo.com";
        $curl = new \curl();
        $curl->setHeader(["Authorization: " . $this->token, "Accept: application/json", "Content-Type: application/json"]);
        $options = ["CURLOPT_TIMEOUT" => 20, "CURLOPT_CONNECTTIMEOUT" => 5, "CURLOPT_FOLLOWLOCATION" => false];
        switch ($method) {
            case "GET":
                $raw = $curl->get($host . $path, [], $options);
                break;
            case "PUT":
                $options["CURLOPT_CUSTOMREQUEST"] = "PUT";
                $raw = $curl->post($host . $path, json_encode($body, JSON_THROW_ON_ERROR), $options);
                break;
            case "POST":
                $raw = $curl->post($host . $path, json_encode($body, JSON_THROW_ON_ERROR), $options);
                break;
            default:
                throw new \coding_exception("Unsupported Panda API method");
        }
        $info = $curl->get_info();
        $status = (int)($info["http_code"] ?? 0);
        if ($curl->get_errno() || $status < 200 || $status >= 300) {
            throw new \RuntimeException("Panda API HTTP " . $status);
        }
        if (trim((string)$raw) === "") {
            return [];
        }
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \RuntimeException("Invalid Panda API response");
        }
        return $data;
    }

    /**
     * Resolve public player identifiers to the API's internal video identifier.
     *
     * @param string $id Video UUID.
     * @return array
     */
    public function video(string $id): array {
        try {
            return $this->request("GET", "/videos/" . $id . "?external_id", null, true);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== "Panda API HTTP 404") {
                throw $e;
            }
            return $this->request("GET", "/videos/" . $id, null, true);
        }
    }
}
