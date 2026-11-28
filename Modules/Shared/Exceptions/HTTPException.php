<?php

namespace Modules\Shared\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class HTTPException extends \Exception implements HttpExceptionInterface
{
    public int $status = 500;

    /**
     * Returns the status code.
     */
    public function getStatusCode(): int
    {
        return $this->status;
    }

    /**
     * Returns response headers.
     */
    public function getHeaders(): array
    {
        return [];
    }
}
