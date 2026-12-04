<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Syntax;

use Duesentrieb26\PhpEdifact\Exception\SyntaxException;

final class Tokenizer
{
    /**
     * Splits UTF-8 text into segments. A leading UNA sets the delimiters and is not returned as a segment.
     *
     * @return array{0: Delimiters, 1: list<Segment>}
     */
    public static function parse(string $utf8Text): array
    {
        $text = ltrim($utf8Text);
        $d = new Delimiters();
        $pos = 0;
        if (str_starts_with($text, 'UNA')) {
            $d = Delimiters::fromUna(substr($text, 3, 6));
            $pos = 9;
        }

        // Delimiters are ASCII and never occur inside a UTF-8 multibyte sequence, so bytes are safe to walk.
        $segments = [];
        $elements = [[]];
        $buffer = '';
        $started = false;
        for ($length = strlen($text); $pos < $length; $pos++) {
            $char = $text[$pos];
            if (!$started && ($char === "\r" || $char === "\n")) {
                continue;
            }
            $started = true;
            if ($char === $d->release && $pos + 1 < $length) {
                $buffer .= $text[++$pos];
            } elseif ($char === $d->component) {
                $elements[array_key_last($elements)][] = $buffer;
                $buffer = '';
            } elseif ($char === $d->element) {
                $elements[array_key_last($elements)][] = $buffer;
                $elements[] = [];
                $buffer = '';
            } elseif ($char === $d->segment) {
                $elements[array_key_last($elements)][] = $buffer;
                $tag = array_shift($elements)[0];
                $segments[] = new Segment($tag, $elements);
                $elements = [[]];
                $buffer = '';
                $started = false;
            } else {
                $buffer .= $char;
            }
        }

        if (trim($buffer) !== '' || $elements !== [[]]) {
            throw new SyntaxException(sprintf('Segment %d is not terminated', count($segments) + 1));
        }
        if ($segments === []) {
            throw new SyntaxException('No EDIFACT segments found');
        }

        return [$d, $segments];
    }

    /**
     * Joins segments into text without UNA and without line breaks.
     *
     * @param list<Segment> $segments
     */
    public static function format(array $segments, Delimiters $d = new Delimiters()): string
    {
        $escape = static fn (string $value): string => preg_replace(
            '/[' . preg_quote($d->release . $d->component . $d->element . $d->segment, '/') . ']/',
            addcslashes($d->release, '\\$') . '$0',
            $value,
        );

        $out = '';
        foreach ($segments as $segment) {
            $elements = [];
            foreach ($segment->elements as $components) {
                while ($components !== [] && end($components) === '') {
                    array_pop($components);
                }
                $elements[] = implode($d->component, array_map($escape, $components));
            }
            while ($elements !== [] && end($elements) === '') {
                array_pop($elements);
            }
            $out .= implode($d->element, [$segment->tag, ...$elements]) . $d->segment;
        }

        return $out;
    }
}
