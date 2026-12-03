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
 * Server-side Panda Tutor WebSocket transport.
 *
 * @package   local_geniai
 * @copyright 2026 Eduardo Kraus {@link https://eduardokraus.com}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_geniai\panda;

/**
 * One question over the documented Engine.IO v4 / Socket.IO event protocol.
 */
class socket_chat {
    /** @var resource|null TLS socket. */
    private $socket = null;
    /** @var float Absolute timeout. */
    private $deadline = 0;

    /**
     * Submit a question without exposing the remote assistant ID to the browser.
     *
     * @param string $id Assistant UUID.
     * @param string $question User question.
     * @return string
     */
    public function ask(string $id, string $question): string {
        if (!course_videos::uuid($id)) {
            throw new \RuntimeException("Invalid assistant ID");
        }
        $host = "assist-ai-chat.pandavideo.com";
        $context = stream_context_create(["ssl" => [
            "verify_peer" => true, "verify_peer_name" => true, "peer_name" => $host,
        ]]);
        $this->deadline = microtime(true) + 55;
        $this->socket = @stream_socket_client("tls://" . $host . ":443", $errno, $error, 5, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) {
            throw new \RuntimeException("Panda connection failed");
        }
        try {
            $key = base64_encode(random_bytes(16));
            $this->write("GET /socket.io/?EIO=4&transport=websocket HTTP/1.1\r\nHost: {$host}\r\n" .
                "Upgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Version: 13\r\n" .
                "Sec-WebSocket-Key: {$key}\r\n\r\n");
            $headers = "";
            while (substr($headers, -4) !== "\r\n\r\n") {
                $headers .= $this->read(1);
                if (strlen($headers) > 16384) {
                    throw new \RuntimeException("Invalid Panda handshake");
                }
            }
            $accept = base64_encode(sha1($key . "258EAFA5-E914-47DA-95CA-C5AB0DC85B11", true));
            if (!preg_match("/^HTTP\/1\.[01] 101\b/", $headers) ||
                    !preg_match("/\r\nSec-WebSocket-Accept:\s*" . preg_quote($accept, "/") . "\r\n/i", $headers)) {
                throw new \RuntimeException("Panda handshake rejected");
            }
            $buffer = "";
            $sent = false;
            $fragment = "";
            $fragmented = false;
            while (microtime(true) < $this->deadline) {
                [$opcode, $final, $data] = $this->receive();
                if ($opcode === 8) {
                    break;
                }
                if ($opcode === 9) {
                    $this->frame(10, $data);
                    continue;
                }
                if ($opcode === 10) {
                    continue;
                }
                if ($opcode === 1) {
                    $fragment = $data;
                    $fragmented = !$final;
                } else if ($opcode === 0 && $fragmented) {
                    $fragment .= $data;
                    $fragmented = !$final;
                } else {
                    throw new \RuntimeException("Unexpected Panda packet");
                }
                if (strlen($fragment) > 262144) {
                    throw new \RuntimeException("Panda response too large");
                }
                if ($fragmented) {
                    continue;
                }
                $packet = $fragment;
                $fragment = "";
                if (strpos($packet, "0") === 0) {
                    $this->frame(1, "40");
                } else if (strpos($packet, "2") === 0) {
                    $this->frame(1, "3" . substr($packet, 1));
                } else if (strpos($packet, "40") === 0 && !$sent) {
                    $this->frame(1, "42" . json_encode(["send_message", [
                        "assistant_id" => $id, "message" => $question,
                    ]], JSON_THROW_ON_ERROR));
                    $sent = true;
                } else if (strpos($packet, "41") === 0 || strpos($packet, "44") === 0) {
                    break;
                } else if ($sent && strpos($packet, "42") === 0) {
                    $event = json_decode(substr($packet, 2), true, 512, JSON_THROW_ON_ERROR);
                    if (($event[0] ?? "") === "error") {
                        break;
                    }
                    if (($event[0] ?? "") !== "receive_message" || !is_array($event[1] ?? null)) {
                        continue;
                    }
                    $data = $event[1];
                    if (empty($data["finish_response"]) && is_string($data["assistant_response"] ?? null)) {
                        $buffer .= $data["assistant_response"];
                        if (strlen($buffer) > 262144) {
                            throw new \RuntimeException("Panda answer too large");
                        }
                    }
                    if (!empty($data["finish_response"]) && array_key_exists("video_url", $data)) {
                        $answer = is_string($data["assistant_response"] ?? null) ? $data["assistant_response"] : $buffer;
                        if ($answer === "") {
                            throw new \RuntimeException("Empty Panda answer");
                        }
                        return $answer;
                    }
                }
            }
            throw new \RuntimeException("Panda answer incomplete");
        } finally {
            fclose($this->socket);
            $this->socket = null;
        }
    }

    /**
     * Read exactly the specified bytes with an absolute timeout.
     *
     * @param int $length Number of bytes.
     * @return string
     */
    private function read(int $length): string {
        $data = "";
        while (strlen($data) < $length) {
            $remaining = $this->deadline - microtime(true);
            if ($remaining <= 0) {
                throw new \RuntimeException("Panda timeout");
            }
            stream_set_timeout($this->socket, (int)$remaining, (int)(($remaining - floor($remaining)) * 1000000));
            $chunk = fread($this->socket, $length - strlen($data));
            if ($chunk === false || $chunk === "") {
                throw new \RuntimeException("Panda read failed");
            }
            $data .= $chunk;
        }
        return $data;
    }

    /**
     * Write all bytes.
     *
     * @param string $data Frame or handshake.
     */
    private function write(string $data): void {
        while ($data !== "") {
            if (microtime(true) >= $this->deadline) {
                throw new \RuntimeException("Panda timeout");
            }
            $written = fwrite($this->socket, $data);
            if (!$written) {
                throw new \RuntimeException("Panda write failed");
            }
            $data = substr($data, $written);
        }
    }

    /**
     * Send a masked client WebSocket frame.
     *
     * @param int $opcode Frame opcode.
     * @param string $data Frame data.
     */
    private function frame(int $opcode, string $data): void {
        $length = strlen($data);
        if ($length > 65535) {
            throw new \RuntimeException("Panda message too large");
        }
        $head = chr(128 | $opcode);
        $head .= $length < 126 ? chr(128 | $length) : chr(254) . pack("n", $length);
        $mask = random_bytes(4);
        $masked = $data ^ substr(str_repeat($mask, (int)ceil($length / 4)), 0, $length);
        $this->write($head . $mask . $masked);
    }

    /**
     * Read an unmasked server frame.
     *
     * @return array Opcode, final flag, payload.
     */
    private function receive(): array {
        $head = $this->read(2);
        $first = ord($head[0]);
        $second = ord($head[1]);
        if (($first & 112) || ($second & 128)) {
            throw new \RuntimeException("Invalid Panda frame");
        }
        $length = $second & 127;
        if ($length === 126) {
            $length = unpack("nlength", $this->read(2))["length"];
        } else if ($length === 127) {
            $parts = unpack("Nhigh/Nlow", $this->read(8));
            if ($parts["high"] !== 0) {
                throw new \RuntimeException("Panda frame too large");
            }
            $length = $parts["low"];
        }
        $opcode = $first & 15;
        $final = (bool)($first & 128);
        if ($length > 262144 || ($opcode >= 8 && (!$final || $length > 125))) {
            throw new \RuntimeException("Invalid Panda frame length");
        }
        return [$opcode, $final, $this->read($length)];
    }
}
