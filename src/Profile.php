<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact;

/** An industry subset (e.g. ITEK 4.2): its application code in UNH and the translators it offers. */
final class Profile
{
    /** @var array<string, MessageTranslator> keyed by message type */
    private array $translators = [];

    /**
     * @param list<MessageTranslator> $translators
     * @param list<string>            $aliases     further application codes accepted when reading
     */
    public function __construct(
        public readonly string $code,
        array $translators = [],
        public readonly array $aliases = [],
    ) {
        foreach ($translators as $translator) {
            $this->translators[$translator->messageType()] = $translator;
        }
    }

    public static function itek35(): self
    {
        return new self('ITEK35', [new Profile\Itek35\OrdersTranslator(), new Profile\Itek35\OrdrspTranslator(), new Profile\Itek35\DesadvTranslator(), new Profile\Itek35\InvoicTranslator()]);
    }

    public static function itek42(): self
    {
        return new self('ITEK42', [new Profile\Itek42\OrdersTranslator(), new Profile\Itek42\OrdrspTranslator(), new Profile\Itek42\DesadvTranslator(), new Profile\Itek42\InvoicTranslator(), new Profile\Itek42\RetannTranslator(), new Profile\Itek42\RetinsTranslator(), new Profile\Itek42\RemadvTranslator(), new Profile\Itek42\InvrptTranslator(), new Profile\Itek42\SlsrptTranslator()]);
    }

    /** Returns a copy that also offers $translator; a translator for the same message type is replaced. */
    public function with(MessageTranslator $translator): self
    {
        $copy = clone $this;
        $copy->translators[$translator->messageType()] = $translator;

        return $copy;
    }

    public function translator(string $messageType): ?MessageTranslator
    {
        return $this->translators[$messageType] ?? null;
    }

    public function translatorFor(object $document): ?MessageTranslator
    {
        foreach ($this->translators as $translator) {
            if (is_a($document, $translator->documentClass())) {
                return $translator;
            }
        }

        return null;
    }

    public function accepts(string $code): bool
    {
        return $code === $this->code || in_array($code, $this->aliases, true);
    }
}
