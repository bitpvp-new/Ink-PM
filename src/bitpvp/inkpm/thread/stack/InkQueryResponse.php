<?php

declare(strict_types=1);

namespace bitpvp\inkpm\thread\stack;

use bitpvp\inkpm\utils\ExecuteModes;
use pmmp\thread\ThreadSafe;
use pmmp\thread\ThreadSafeArray;


final class InkQueryResponse extends ThreadSafe {

    /**
     * @param int $queryId
     * @param bool $success
     * @param string $mode
     * @param ThreadSafeArray|null $rows
     * @param int $recordId
     * @param int $affectedRows
     * @param string $errorMessage
     */
    public function __construct(
        public readonly int               $queryId,
        public readonly bool              $success,
        public readonly string            $mode,
        public readonly ?ThreadSafeArray  $rows = null,
        public readonly int               $recordId = 0,
        public readonly int               $affectedRows = 0,
        public readonly string            $errorMessage = '',
    ){}

    /**
     * Build a successful response for a READ or CORRECT query.
     *
     * @param int                         $queryId
     * @param string                      $mode
     * @param list<array<string, mixed>>  $rows
     * @return self
     */
    public static function fromRows(int $queryId, string $mode, array $rows): self {
        return new self(
            queryId: $queryId,
            success: true,
            mode: $mode,
            rows: ThreadSafeArray::fromArray(
                array_map(static fn(array $row) => ThreadSafeArray::fromArray($row), $rows)
            ),
        );
    }

    /**
     * Build a successful response for an APPEND query.
     *
     * @param int $queryId
     * @param int $recordId     The new record's ID.
     * @param int $affectedRows Number of rows affected.
     * @return self
     */
    public static function fromAppend(int $queryId, int $recordId, int $affectedRows): self {
        return new self(
            queryId: $queryId,
            success: true,
            mode: ExecuteModes::INSERT,
            recordId: $recordId,
            affectedRows: $affectedRows,
        );
    }

    /**
     * Build a successful response for a generic query with no specific result shape.
     *
     * @param int    $queryId
     * @param string $mode
     * @return self
     */
    public static function fromGeneric(int $queryId, string $mode): self {
        return new self(
            queryId: $queryId,
            success: true,
            mode: $mode,
        );
    }

    /**
     * Build an error response.
     *
     * @param int    $queryId
     * @param string $mode
     * @param string $errorMessage
     * @return self
     */
    public static function fromError(int $queryId, string $mode, string $errorMessage): self {
        return new self(
            queryId: $queryId,
            success: false,
            mode: $mode,
            errorMessage: $errorMessage,
        );
    }

    /**
     * Convert the thread-safe rows back to a plain PHP array.
     *
     * @return list<array<string, mixed>>
     */
    public function getRows(): array {
        if ($this->rows === null) {
            return [];
        }
        $result = [];
        foreach ($this->rows as $threadSafeRow) {
            $row = [];
            if ($threadSafeRow instanceof ThreadSafeArray) {
                foreach ($threadSafeRow as $key => $value) {
                    $row[$key] = $value;
                }
            }
            $result[] = $row;
        }
        return $result;
    }
}
