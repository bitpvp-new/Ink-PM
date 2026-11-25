<?php

declare(strict_types=1);

namespace bitpvp\inkpm\utils;

use pmmp\thread\ThreadSafe;

/**
 * Holds the connection settings needed to reach the Ink database server.
 *
 * This object is created on the main thread from the plugin's `ink.json`
 * and passed to {@see \bitpvp\inkpm\thread\NativeInkThread}. Because it
 * crosses the thread boundary it extends {@see ThreadSafe}.
 *
 * ### Expected `ink.json` layout
 *
 * ```json
 * {
 *     "host": "127.0.0.1",
 *     "port": 7777,
 *     "private-key": "keys/alice.key"
 * }
 * ```
 *
 * | Field         | Type   | Description                                           |
 * |---------------|--------|-------------------------------------------------------|
 * | host          | string | Hostname or IP of the Ink server.                     |
 * | port          | int    | TCP port the Ink server listens on.                   |
 * | private-key   | string | Path to the Ed25519 private key file (32-byte seed).  |
 */
final class InkConfig extends ThreadSafe {

    /** @var string  */
    public string $host;

    /** @var int */
    public int $port;

    /** @var string  */
    public string $privateKeyPath;
}
