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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace local_la\local;

/**
 * Sign test fixtures with a temporary key pair.
 *
 * @package    local_la
 * @copyright  2026 Lenarys, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait license_signer {
    /** @var \ReflectionProperty Verification key in the class under test. */
    private $key;

    /** @var string|null Original verification key. */
    private $originalkey;

    /** @var string|null Temporary key pair for this test. */
    private $keypair;

    /**
     * Sign a test license.
     *
     * @param array $data
     * @return array
     */
    private function sign(array $data): array {
        global $CFG;

        if ($this->originalkey === null) {
            api::free_license();
            $this->key = new \ReflectionProperty(api::class, 'publickey');
            $this->key->setAccessible(true);
            $this->keypair = sodium_crypto_sign_keypair();
            $this->originalkey = $this->key->getValue(null);
            $this->key->setValue(null, base64_encode(sodium_crypto_sign_publickey($this->keypair)));
        }

        $data += ['source' => helper::get_api_mode(), 'site' => rtrim($CFG->wwwroot, '/')];
        $bytes = json_encode($data, JSON_THROW_ON_ERROR);
        $signature = sodium_crypto_sign_detached($bytes, sodium_crypto_sign_secretkey($this->keypair));
        return ['payload' => base64_encode($bytes), 'signature' => base64_encode($signature)];
    }

    /**
     * Restore the original public key.
     */
    private function restore_key(): void {
        if ($this->originalkey !== null) {
            $this->key->setValue(null, $this->originalkey);
            $this->originalkey = null;
        }
    }

    /**
     * Restore the key after each test.
     */
    protected function tearDown(): void {
        $this->restore_key();
        parent::tearDown();
    }
}
