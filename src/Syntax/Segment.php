<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Syntax;

final readonly class Segment
{
    /** @param list<list<string>> $elements element => components */
    public function __construct(public string $tag, public array $elements = [])
    {
    }

    /**
     * A string argument is an element with a single component.
     *
     * @param string|list<string> ...$elements
     */
    public static function of(string $tag, string|array ...$elements): self
    {
        return new self($tag, array_map(
            static fn (string|array $e): array => is_array($e) ? array_values($e) : [$e],
            array_values($elements),
        ));
    }

    /** Returns '' when the element or component is absent. */
    public function get(int $element, int $component = 0): string
    {
        return $this->elements[$element][$component] ?? '';
    }
}
