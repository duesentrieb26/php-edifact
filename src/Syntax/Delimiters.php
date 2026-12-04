<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Syntax;

use Duesentrieb26\PhpEdifact\Exception\SyntaxException;

final readonly class Delimiters
{
    public function __construct(
        public string $component = ':',
        public string $element = '+',
        public string $decimal = ',',
        public string $release = '?',
        public string $segment = "'",
    ) {
    }

    /** @param string $sixChars the six characters following "UNA"; the fifth (reserved) is ignored */
    public static function fromUna(string $sixChars): self
    {
        if (strlen($sixChars) !== 6) {
            throw new SyntaxException('UNA must be followed by six service characters');
        }

        // a space as release character means there is none
        return new self($sixChars[0], $sixChars[1], $sixChars[2], rtrim($sixChars[3]), $sixChars[5]);
    }

    public function una(): string
    {
        return 'UNA' . $this->component . $this->element . $this->decimal . $this->release . ' ' . $this->segment;
    }
}
