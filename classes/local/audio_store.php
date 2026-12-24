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

namespace local_geniai\local;

/**
 * Owner-scoped temporary audio files. Moodle's temporary-file cleanup applies.
 *
 * @package local_geniai
 * @copyright 2026 Eduardo Kraus
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class audio_store {
    /** @var string Path relative to Moodle's temporary directory. */
    private const DIRECTORY = 'local_geniai/audio';

    /**
     * Store a recording in the owner's temporary directory.
     *
     * @param int $userid Recording owner
     * @param string $data Binary audio data
     * @return array Filename token and absolute path
     */
    public static function create(int $userid, string $data): array {
        if ($userid <= 0) {
            throw new \coding_exception('An audio recording must have a user owner.');
        }

        $directory = make_temp_directory(self::DIRECTORY . '/' . $userid);
        $filename = bin2hex(random_bytes(16));
        $path = $directory . '/' . $filename . '.mp3';
        if (file_put_contents($path, $data, LOCK_EX) !== strlen($data)) {
            if (is_file($path)) {
                unlink($path);
            }
            throw new \moodle_exception('cannotsavefile', 'error', '', $filename . '.mp3');
        }

        return ['filename' => $filename, 'filepath' => $path];
    }

    /**
     * Resolve an owned recording without creating directories.
     *
     * @param int $userid Recording owner
     * @param string $filename Filename token
     * @return string|null
     */
    public static function get_path(int $userid, string $filename): ?string {
        global $CFG;

        if ($userid <= 0 || !preg_match('/\A[0-9a-f]{32}\z/', $filename)) {
            return null;
        }

        $directory = $CFG->tempdir . '/' . self::DIRECTORY . '/' . $userid;
        $path = $directory . '/' . $filename . '.mp3';
        return !is_link($directory) && !is_link($path) && is_file($path) ? $path : null;
    }

    /**
     * List only recordings belonging to the specified user.
     *
     * @param int $userid Recording owner
     * @return array Map of filename tokens to absolute paths
     */
    public static function get_files(int $userid): array {
        global $CFG;

        if ($userid <= 0) {
            return [];
        }

        $directory = $CFG->tempdir . '/' . self::DIRECTORY . '/' . $userid;
        $files = [];
        foreach (glob($directory . '/*.mp3') ?: [] as $path) {
            $filename = basename($path, '.mp3');
            if ($ownedpath = self::get_path($userid, $filename)) {
                $files[$filename] = $ownedpath;
            }
        }

        return $files;
    }

    /**
     * List the users with owned recordings for the existing administrative report.
     *
     * @return array
     */
    public static function get_owners(): array {
        global $CFG;

        $owners = [];
        foreach (glob($CFG->tempdir . '/' . self::DIRECTORY . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $name = basename($directory);
            if (ctype_digit($name) && !is_link($directory) && (string)(int)$name === $name) {
                $userid = (int)$name;
                if (self::get_files($userid)) {
                    $owners[] = $userid;
                }
            }
        }

        return $owners;
    }

    /**
     * Delete only this user's recordings, without touching other temp files.
     *
     * @param int $userid Recording owner
     */
    public static function delete_files(int $userid): void {
        foreach (self::get_files($userid) as $path) {
            if (is_file($path) && !unlink($path) && is_file($path)) {
                throw new \moodle_exception('cannotdeletefile');
            }
        }
    }
}
