<?php

declare(strict_types=1);

namespace bitpvp\inkpm\thread\drivers;

use bitpvp\inkpm\thread\stack\InkQueryRequest;
use pmmp\thread\ThreadSafe;
use pmmp\thread\ThreadSafeArray;

class IpcRequestDriver extends ThreadSafe {

    /** @var ThreadSafeArray<int, InkQueryRequest> */
    private ThreadSafeArray $buffer;

    public function __construct(?ThreadSafeArray $buffer = null) {
        $this->buffer = $buffer ?? new ThreadSafeArray();
    }

    /**
     * @param InkQueryRequest $request
     * @return void
     */
    public function write(InkQueryRequest $request): void {
        $this->synchronized(function (InkQueryRequest $request): void {
            $this->buffer[] = $request;
        }, $request);
    }

    public function read(): ?InkQueryRequest {
        return $this->synchronized(function(): ?InkQueryRequest {
            return $this->buffer->shift();
        });
    }
}
