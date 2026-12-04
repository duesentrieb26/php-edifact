<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

use Duesentrieb26\PhpEdifact\Exception\ValidationException;

/** Collects everything a profile does not accept while writing, so the caller sees all of it at once. */
final class Problems
{
    /** @var list<string> */
    private array $problems = [];

    public function add(string $message): void
    {
        $this->problems[] = $message;
    }

    /**
     * Returns the trimmed value, or null when unset.
     *
     * Identifiers are not altered: too long is a problem, and so is any character that is not
     * printable ISO-8859-1, because the charset conversion would silently replace it on the wire.
     * The one exception is the minus sign U+2212, which pasted order numbers carry: it becomes "-".
     */
    public function id(string $label, ?string $value, int $max): ?string
    {
        $value = str_replace('−', '-', trim($value ?? ''));
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->add(sprintf('%s "%s" is longer than %d characters', $label, $value, $max));
        }
        if (preg_match('/[^\x{20}-\x{7E}\x{A0}-\x{FF}]/u', $value) !== 0) {
            $this->add(sprintf('%s "%s" contains characters that are not printable ISO-8859-1', $label, $value));
        }

        return $value;
    }

    /** Like id(), but an unset value is a problem too. */
    public function required(string $label, ?string $value, int $max): string
    {
        $value = $this->id($label, $value, $max);
        if ($value === null) {
            $this->add(sprintf('%s is required', $label));
        }

        return $value ?? '';
    }

    public function throwIfAny(): void
    {
        if ($this->problems !== []) {
            throw new ValidationException($this->problems);
        }
    }
}
