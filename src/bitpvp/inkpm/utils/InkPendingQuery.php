<?php

declare(strict_types=1);

namespace bitpvp\inkpm\utils;

use Closure;

final class InkPendingQuery {

    /**
     * @param int           $queryId
     * @param string        $mode
     * @param Closure|null  $onSuccess
     * @param Closure|null  $onFailure
     */
    public function __construct(
        public readonly int      $queryId,
        public readonly string   $mode,
        public readonly ?Closure $onSuccess = null,
        public readonly ?Closure $onFailure = null,
    ){}
}
