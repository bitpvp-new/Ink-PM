<?php

declare(strict_types=1);

namespace bitpvp\inkpm\thread\stack;

use pmmp\thread\ThreadSafe;
use pmmp\thread\ThreadSafeArray;


final class InkQueryRequest extends ThreadSafe {

    /** @var ThreadSafeArray<string, mixed> */
    public readonly ThreadSafeArray $arguments;

    /**
     * @param int $queryId
     * @param string $queryName
     * @param string $mode
     * @param array $args
     */
    public function __construct(
        public readonly int    $queryId,
        public readonly string $queryName,
        public readonly string $mode,
        array                  $args,
    ){
        $this->arguments = ThreadSafeArray::fromArray($args);
    }
}
