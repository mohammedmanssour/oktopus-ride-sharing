<?php

namespace Modules\Shared\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Iterator;

/**
 * php iteration would be something like
 * while($iterator->valid()) {
 *  $iterator->current();
 * $iterator->next();
 * }
 */
class LaravelQueryBuilderWithCursorPaginationIterator implements Iterator
{
    public const DEFAULT_BATCH_SIZE = 500;

    private ?CursorPaginator $currentBatch = null;

    private int $currentBatchPosition = 0;

    private int $totalPosition = 0;

    private ?Cursor $cursor = null;

    public function __construct(
        public Builder $query,
        public int $batchSize = self::DEFAULT_BATCH_SIZE,
    ) {}

    public function current(): mixed
    {
        // make sure we have a batch
        $this->nextBatch();
        if ($this->currentBatch->has($this->currentBatchPosition)) {
            return $this->currentBatch->get($this->currentBatchPosition);
        }

        return null;
    }

    /**
     * PHP will use this method to notify us that a new item is requested
     */
    public function next(): void
    {
        $this->currentBatchPosition++;
        $this->totalPosition++;
    }

    public function key(): int
    {
        return $this->totalPosition;
    }

    public function rewind(): void
    {
        $this->currentBatch = null;
        $this->currentBatchPosition = 0;
        $this->totalPosition = 0;
    }

    /**
     * The purpose of this function is to check if we still can iterate
     * if yes then php will request for the item
     * if no then php will halt the iteration
     */
    public function valid(): bool
    {
        /**
         * if no batch is loaded
         * or next batch is requested
         */
        if (is_null($this->currentBatch) || $this->currentBatchPosition > $this->batchSize - 1) {
            $this->nextBatch(true);
        }

        return $this->currentBatch->isNotEmpty() && $this->currentBatchPosition < $this->currentBatch->count();
    }

    protected function getTotalPosition(): int
    {
        return $this->totalPosition;
    }

    protected function getBatchSize(): int
    {
        return $this->batchSize;
    }

    private function nextBatch(bool $forceLoad = false): void
    {
        if (! is_null($this->currentBatch) && ! $forceLoad) {
            return;
        }

        $this->currentBatchPosition = 0;
        $this->currentBatch = $this->loadNextBatch();
    }

    public function loadNextBatch(): CursorPaginator
    {
        /**
         * if currentBatch is already on last page then no need to try and get the next patch
         * Return empty Cusror Paginator
         */
        if ($this->currentBatch?->onLastPage()) {
            return new CursorPaginator(
                collect([]),
                $this->batchSize
            );
        }

        $models = $this->query->cursorPaginate(
            perPage: $this->getBatchSize(),
            cursor: $this->cursor
        );

        $this->cursor = $models->nextCursor();

        return $models;
    }
}
