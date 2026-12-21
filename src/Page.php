<?php

declare(strict_types=1);

namespace CloudPrint;

use CloudPrint\Exception\InvalidResponse;
use CloudPrint\Internal\Payload;
use Countable;
use Generator;
use IteratorAggregate;
use Traversable;

/**
 * @template T
 * @implements IteratorAggregate<int, T>
 */
final readonly class Page implements IteratorAggregate, Countable
{
    /** @param list<T> $items */
    public function __construct(public array $items, public ?string $nextCursor)
    {
    }

    /**
     * @internal
     * @template U
     * @param callable(Payload): U $map
     * @return self<U>
     */
    public static function fromPayload(Payload $data, string $key, callable $map): self
    {
        $cursor = $data->nullableString('next_cursor');
        if ($cursor !== null && trim($cursor) === '') {
            throw new InvalidResponse('Expected a non-empty next_cursor or null.');
        }

        return new self($data->map($key, $map), $cursor);
    }

    /**
     * @internal
     * @template U
     * @param callable(?string): self<U> $fetch
     * @return Generator<int, U>
     */
    public static function iterate(callable $fetch): Generator
    {
        $cursor = null;
        $seen = [];
        do {
            $page = $fetch($cursor);
            $cursor = $page->nextCursor;
            if ($cursor !== null) {
                if (isset($seen[$cursor])) {
                    throw new InvalidResponse('The server repeated a pagination cursor.');
                }
                $seen[$cursor] = true;
            }
            foreach ($page as $item) {
                yield $item;
            }
        } while ($cursor !== null);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        yield from $this->items;
    }
}
