<?php

declare(strict_types=1);

namespace bitpvp\inkpm;

use pocketmine\plugin\PluginBase;


final class inkpm {

    /** @var array<string, InkDataConnector> */
    private static array $instances = [];

    /**
     * Create (or retrieve) the Ink connector for a plugin.
     *
     * @param PluginBase $plugin
     * @param string     ...$iqlFiles
     * @return InkDataConnector
     */
    public static function create(PluginBase $plugin, string ...$iqlFiles): InkDataConnector {
        return self::$instances[$plugin->getName()] ??= new InkDataConnector($plugin, ...$iqlFiles); // PHP 8.2 support ...
    }

    /**
     * @param PluginBase $plugin
     */
    public static function close(PluginBase $plugin): void {
        $name = $plugin->getName();
        if (isset(self::$instances[$name])) {
            self::$instances[$name]->close();
            unset(self::$instances[$name]);
        }
    }
}
