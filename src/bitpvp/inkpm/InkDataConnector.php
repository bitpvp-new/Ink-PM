<?php

declare(strict_types=1);

namespace bitpvp\inkpm;

use bitpvp\inkpm\thread\drivers\IpcResponseDriver;
use bitpvp\inkpm\thread\drivers\IpcRequestDriver;
use bitpvp\inkpm\thread\NativeInkThread;
use bitpvp\inkpm\thread\stack\InkQueryRequest;
use bitpvp\inkpm\thread\stack\InkQueryResponse;
use bitpvp\inkpm\utils\ExecuteModes;
use bitpvp\inkpm\utils\InkConfig;
use bitpvp\inkpm\utils\InkPendingQuery;
use Closure;
use Generator;
use pmmp\thread\ThreadSafeArray;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use SOFe\AwaitGenerator\Await;

final class InkDataConnector {

    /** @var array<int, InkPendingQuery> In-flight queries keyed by query ID. */
    private array $pending = [];

    /** Auto-incrementing query ID counter. */
    private int $nextQueryId = 1;

    private IpcRequestDriver $mainToThread;
    private IpcResponseDriver  $threadToMain;
    private NativeInkThread $thread;

    /**
     * @param PluginBase $plugin   The PocketMine plugin that owns this connector.
     * @param string[]   $iqlFiles Paths to .iql files to load on the worker thread.
     */
    public function __construct(
        private readonly PluginBase $plugin,
        array $iqlFiles,
    ){
        $this->mainToThread = new IpcRequestDriver();
        $this->threadToMain = new IpcResponseDriver();

        $config = $this->loadConfig();

        $sleeperEntry = $plugin->getServer()->getTickSleeper()->addNotifier($this->handleResponses(...));

        $logger = $plugin->getServer()->getLogger();

        $this->thread = new NativeInkThread(
            logger: $logger,
            entry: $sleeperEntry,
            mainToThread: $this->mainToThread,
            threadToMain: $this->threadToMain,
            config: $config,
            iqlFiles: $iqlFiles,
        );
        $this->thread->start();
    }

    /**
     * Execute a named query without expecting a specific result type.
     *
     * The **onSuccess** callable receives no arguments.
     * The **onFailure** callable receives `(string $errorMessage)`.
     *
     * @param string       $name      Registered IQL query name.
     * @param array<string, mixed> $arguments Named arguments to bind.
     * @param Closure|null $onSuccess Called on success: `function(): void`.
     * @param Closure|null $onFailure Called on failure: `function(string $error): void`.
     */
    public function executeGeneric(string $name, array $arguments = [], ?Closure $onSuccess = null, ?Closure $onFailure = null): void {
        $this->dispatch($name, ExecuteModes::GENERIC, $arguments, $onSuccess, $onFailure);
    }

    /**
     * @param string $name
     * @param array $arguments
     * @return \Generator
     */
    public function asyncGeneric(string $name, array $arguments): Generator {
        $success = yield Await::RESOLVE;
        $reject = yield Await::REJECT;
        $this->dispatch($name, ExecuteModes::GENERIC, $arguments, $success, $reject);
        return yield from Await::ONCE;
    }

    /**
     * Execute a named READ query.
     *
     * The **onSuccess** callable receives `(list<array<string, mixed>> $rows)`.
     * The **onFailure** callable receives `(string $errorMessage)`.
     *
     * @param string       $name      Registered IQL query name.
     * @param array<string, mixed> $arguments Named arguments to bind.
     * @param Closure|null $onSuccess Called on success: `function(array $rows): void`.
     * @param Closure|null $onFailure Called on failure: `function(string $error): void`.
     */
    public function executeSelect(string $name, array $arguments = [], ?Closure $onSuccess = null, ?Closure $onFailure = null): void {
        $this->dispatch($name, ExecuteModes::SELECT, $arguments, $onSuccess, $onFailure);
    }

    /**
     * @param string $name
     * @param array $arguments
     * @return \Generator
     */
    public function asyncSelect(string $name, array $arguments): Generator {
        $success = yield Await::RESOLVE;
        $reject = yield Await::REJECT;
        $this->dispatch($name, ExecuteModes::SELECT, $arguments, $success, $reject);
        return yield from Await::ONCE;
    }

    /**
     * Execute a named APPEND query.
     *
     * The **onSuccess** callable receives `(int $recordId, int $affectedRows)`.
     * The **onFailure** callable receives `(string $errorMessage)`.
     *
     * @param string       $name      Registered IQL query name.
     * @param array<string, mixed> $arguments Named arguments to bind.
     * @param Closure|null $onSuccess Called on success: `function(int $recordId, int $affectedRows): void`.
     * @param Closure|null $onFailure Called on failure: `function(string $error): void`.
     */
    public function executeInsert(string $name, array $arguments = [], ?Closure $onSuccess = null, ?Closure $onFailure = null): void {
        $this->dispatch($name, ExecuteModes::INSERT, $arguments, $onSuccess, $onFailure);
    }

    /**
     * @param string $name
     * @param array $arguments
     * @return \Generator
     */
    public function asyncInsert(string $name, array $arguments = []): Generator {
        $success = yield Await::RESOLVE;
        $reject = yield Await::REJECT;
        $this->dispatch($name, ExecuteModes::INSERT, $arguments, $success, $reject);
        return yield from Await::ONCE;
    }

    /**
     * Execute a named CORRECT query.
     *
     * The **onSuccess** callable receives `(list<array<string, mixed>> $rows)`.
     * The **onFailure** callable receives `(string $errorMessage)`.
     *
     * @param string       $name      Registered IQL query name.
     * @param array<string, mixed> $arguments Named arguments to bind.
     * @param Closure|null $onSuccess Called on success: `function(array $rows): void`.
     * @param Closure|null $onFailure Called on failure: `function(string $error): void`.
     */
    public function executeCorrect(string $name, array $arguments = [], ?Closure $onSuccess = null, ?Closure $onFailure = null): void {
        $this->dispatch($name, ExecuteModes::CORRECT, $arguments, $onSuccess, $onFailure);
    }

    /**
     * @param string $name
     * @param array $arguments
     * @return \Generator
     */
    public function asyncCorrect(string $name, array $arguments = []): Generator {
        $success = yield Await::RESOLVE;
        $reject = yield Await::REJECT;
        $this->dispatch($name, ExecuteModes::CORRECT, $arguments, $success, $reject);
        return yield from Await::ONCE;
    }

    /**
     * Gracefully shut down the worker thread.
     *
     * Should be called in the plugin's `onDisable()`.
     */
    public function close(): void {
        $this->thread->quit();
    }

    /**
     * Dispatch a query request to the worker thread and register the pending callables.
     *
     * @param string       $name      Registered IQL query name.
     * @param string       $mode      Execution mode.
     * @param array<string, mixed> $arguments Named arguments.
     * @param Closure|null $onSuccess Success callable.
     * @param Closure|null $onFailure Failure callable.
     */
    private function dispatch(string $name, string $mode, array $arguments, ?Closure $onSuccess, ?Closure $onFailure): void {
        $queryId = $this->nextQueryId++;

        $this->pending[$queryId] = new InkPendingQuery(
            queryId: $queryId,
            mode: $mode,
            onSuccess: $onSuccess,
            onFailure: $onFailure,
        );

        $this->mainToThread->write(new InkQueryRequest(
            queryId: $queryId,
            queryName: $name,
            mode: $mode,
            args: $arguments,
        ));
    }

    /**
     * @return void
     */
    private function handleResponses(): void {
        while (($response = $this->threadToMain->read()) !== null) {
            $pending = $this->pending[$response->queryId] ?? null;
            if ($pending === null) {
                continue;
            }
            unset($this->pending[$response->queryId]);

            if ($response->success) {
                $this->resolveSuccess($pending, $response);
            } else {
                $this->resolveFailure($pending, $response);
            }
        }
    }

    /**
     * @param InkPendingQuery $pending
     * @param InkQueryResponse $response
     * @return void
     */
    private function resolveSuccess(InkPendingQuery $pending, InkQueryResponse $response): void {
        if ($pending->onSuccess === null) {
            return;
        }
        try {
            match ($pending->mode) {
                ExecuteModes::SELECT, ExecuteModes::CORRECT => ($pending->onSuccess)($response->getRows()),
                ExecuteModes::INSERT            => ($pending->onSuccess)($response->recordId, $response->affectedRows),
                default             => ($pending->onSuccess)(),
            };
        } catch (\Throwable $e) {
            $this->plugin->getLogger()->error("[Ink] onSuccess callable threw: {$e->getMessage()}");
        }
    }

    /**
     * @param InkPendingQuery $pending
     * @param InkQueryResponse $response
     * @return void
     */
    private function resolveFailure(InkPendingQuery $pending, InkQueryResponse $response): void {
        $this->plugin->getLogger()->error("[Ink] Query '{$pending->mode}' (id={$pending->queryId}) failed: {$response->errorMessage}");
        if ($pending->onFailure === null) {
            return;
        }
        try {
            ($pending->onFailure)($response->errorMessage);
        } catch (\Throwable $e) {
            $this->plugin->getLogger()->error("[Ink] onFailure callable threw: {$e->getMessage()}");
        }
    }

    /**
     * Load the Ink connection settings from the plugin's `ink.json` configuration file.
     *
     * Expected `ink.json` structure:
     * ```json
     * {
     *     "host": "127.0.0.1",
     *     "port": 7777,
     *     "private-key": "path/to/key.bin"
     * }
     * ```
     *
     * If `private-key` is a relative path, it is resolved against the plugin's data folder.
     *
     * @return InkConfig
     */
    private function loadConfig(): InkConfig {
        $this->plugin->saveResource('ink.json');
        $configPath = $this->plugin->getDataFolder() . 'ink.json';
        $raw = new Config($configPath, Config::JSON);

        $config = new InkConfig();
        $config->host = (string) ($raw->get('host', '127.0.0.1'));
        $config->port = (int)    ($raw->get('port', 7777));

        $keyPath = (string) ($raw->get('private-key', ''));
        if ($keyPath !== '' && !str_starts_with($keyPath, '/') && !str_starts_with($keyPath, '\\') && !preg_match('/^[A-Z]:/i', $keyPath)) {
            $keyPath = $this->plugin->getDataFolder() . $keyPath;
        }
        $config->privateKeyPath = $keyPath;

        return $config;
    }
}
