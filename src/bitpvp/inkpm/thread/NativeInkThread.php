<?php

declare(strict_types=1);

namespace bitpvp\inkpm\thread;

use bitpvp\inkpm\thread\drivers\IpcResponseDriver;
use bitpvp\inkpm\thread\drivers\IpcRequestDriver;
use bitpvp\inkpm\thread\stack\InkQueryRequest;
use bitpvp\inkpm\thread\stack\InkQueryResponse;
use bitpvp\inkpm\utils\ExecuteModes;
use bitpvp\inkpm\utils\InkConfig;
use bitpvp\inkpm\utils\LoggerConnector;
use inkphp\DataConnector;
use inkphp\result\AppendResult;
use inkphp\result\QueryResult;
use pmmp\thread\ThreadSafeArray;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\thread\log\ThreadSafeLogger;
use pocketmine\thread\Thread;
use React\Promise\Promise;
use ReflectionClass;
use Throwable;
use function dirname;
use function is_file;

/**
 * Dedicated worker thread that owns the TCP connection to the Ink database.
 */
final class NativeInkThread extends Thread {

    /** @var ThreadSafeArray<int, string> . */
    private ThreadSafeArray $iqlFiles;

    private bool $disconnected = false;

    /**
     * @param ThreadSafeLogger    $logger
     * @param SleeperHandlerEntry $entry
     * @param IpcRequestDriver         $mainToThread
     * @param IpcResponseDriver          $threadToMain
     * @param InkConfig           $config
     * @param string[]            $iqlFiles     Paths to .iql query files.
     */
    public function __construct(
        private ThreadSafeLogger    $logger,
        private SleeperHandlerEntry $entry,
        private IpcRequestDriver    $mainToThread,
        private IpcResponseDriver   $threadToMain,
        private InkConfig           $config,
        array                       $iqlFiles,
    ){
        $this->iqlFiles = ThreadSafeArray::fromArray($iqlFiles);
    }

    protected function onRun(): void {
        // pmmpthread does not automatically execute Composer's autoload_files in worker threads.
        // Load React\Promise functions (resolve, reject, etc.) from the same path as Promise.
        $promiseFile = (new ReflectionClass(Promise::class))->getFileName();
        if ($promiseFile !== false) {
            $functionsInclude = dirname($promiseFile) . '/functions_include.php';
            if (is_file($functionsInclude)) {
                require_once $functionsInclude;
            }
        }

        $notifier = $this->entry->createNotifier();
        \GlobalLogger::set($this->logger);
        $logger = new LoggerConnector($this->logger);

        $connector = new DataConnector(
            logger: $logger,
        );

        foreach ($this->iqlFiles as $iqlFile) {
            $connector->loadQueries($iqlFile);
        }

        $connected = false;
        $connectError = null;

        $connector->getLoop()->addPeriodicTimer(0.1, function () use ($connector): void {
            if($this->isKilled && !$this->disconnected) {
                $connector->close();
                $connector->getLoop()->stop();
                $this->synchronized(function (): void {
                    $this->disconnected = true;
                });
            }
        });
        $connector->getLoop()->addPeriodicTimer(0.1, function () use ($connector, $notifier, $logger, &$connected, &$connectError): void {
            if (!$connected && $connectError === null) {
                return;
            }
            while (($request = $this->mainToThread->read()) !== null) {
                if ($connectError !== null) {
                    $this->threadToMain->write(
                        InkQueryResponse::fromError($request->queryId, $request->mode, $connectError),
                    );
                    $notifier->wakeupSleeper();
                    continue;
                }
                $queryId   = $request->queryId;
                $queryName = $request->queryName;
                $mode      = $request->mode;

                $arguments = [];
                foreach ($request->arguments as $key => $value) {
                    $arguments[$key] = $value;
                }

                $promise = match ($mode) {
                    ExecuteModes::SELECT  => $connector->executeSelect($queryName, $arguments),
                    ExecuteModes::INSERT  => $connector->executeInsert($queryName, $arguments),
                    ExecuteModes::CORRECT => $connector->executeCorrect($queryName, $arguments),
                    default   => $connector->executeGeneric($queryName, $arguments),
                };

                $promise->then(
                    function (QueryResult|AppendResult $result) use ($queryId, $mode, $notifier, $logger, $queryName): void {
                        $response = match (true) {
                            $result instanceof AppendResult => InkQueryResponse::fromAppend(
                                $queryId,
                                $result->recordId,
                                1,
                            ),
                            $mode === ExecuteModes::SELECT || $mode === ExecuteModes::CORRECT => InkQueryResponse::fromRows(
                                $queryId,
                                $mode,
                                $result->rows,
                            ),
                            default => InkQueryResponse::fromGeneric($queryId, $mode),
                        };

                        $logger->debug("Ink query '$queryName' (id=$queryId) completed successfully.");
                        $this->threadToMain->write($response);
                    },
                    function (Throwable $error) use ($queryId, $mode, $notifier, $logger, $queryName): void {
                        $logger->error("Ink query '$queryName' (id=$queryId) failed: {$error->getMessage()}");
                        $this->threadToMain->write(
                            InkQueryResponse::fromError($queryId, $mode, $error->getMessage()),
                        );
                    },
                )->finally($notifier->wakeupSleeper(...));
            }
        });

        $connector->connect($this->config->host, $this->config->port, $this->config->privateKeyPath, 15)
            ->then(
                function () use ($logger, &$connected): void {
                    $connected = true;
                    $logger->debug("Connected via TCP to Ink={$this->config->host}:{$this->config->port}");
                },
                function (Throwable $error) use ($logger, &$connectError): void {
                    $connectError = $error->getMessage();
                    $logger->error("Could not connect to Ink={$this->config->host}:{$this->config->port}: {$error->getMessage()}");
                },
            );
        $connector->getLoop()->run();
    }
}
