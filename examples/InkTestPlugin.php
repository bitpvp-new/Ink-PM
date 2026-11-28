<?php

/*
 *
 *  This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Lesser General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  @author Ink
 *  @link https://www.github.com/ink-db
 *
 *
 */

declare(strict_types=1);

namespace bitpvp\inkpm\examples;

use bitpvp\inkpm\InkDataConnector;
use bitpvp\inkpm\inkpm;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\plugin\PluginBase;
use function count;
use function time;

final class InkTestPlugin extends PluginBase implements Listener
{
	private InkDataConnector $database;

	protected function onEnable() : void {
		$this->saveResource('queries.iql');
		$this->database = inkpm::create($this, $this->getDataFolder() . 'queries.iql');

		$this->database->executeGeneric(
			'maintenance.tables',
			[],
			function () : void {
				$this->getLogger()->info('Ink maintenance.tables query completed.');
			},
			function (string $error) : void {
				$this->getLogger()->error("Ink query failed: {$error}");
			},
		);

		$this->getServer()->getPluginManager()->registerEvents($this, $this);
	}

	public function onPlayerJoin(PlayerJoinEvent $event) : void
	{
		$name = $event->getPlayer()->getName();

		$this->database->executeInsert(
			'players.append',
			['player' => $name, 'joined_at' => time()],
			function (int $recordId) use ($name) : void {
				$this->getLogger()->info("Recorded join for $name as record id #$recordId");
			},
			function (string $error) use ($name) : void {
				$this->getLogger()->warning("Failed to record join for $name: $error");
			},
		);

		$this->database->executeSelect(
			'players.by_name',
			['player' => $name],
			function (array $rows) use ($name) : void {
				$this->getLogger()->info("Loaded " . count($rows) . " Ink record(s) for $name");
			},
			function (string $error) use ($name) : void {
				$this->getLogger()->warning("Failed to load records for $name: $error");
			},
		);
	}

	protected function onDisable() : void
	{
		inkpm::close($this);
	}
}
