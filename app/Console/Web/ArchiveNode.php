<?php

declare(strict_types=1);

namespace App\Console\Web;

/**
 * One entry in the archive as the console sees it: an uppercase 8.3-ish name,
 * a size, a date, and optionally a download URL or text body.
 */
final class ArchiveNode
{
    public function __construct(
        public readonly string $name,
        public readonly bool $isDirectory = false,
        public readonly int $size = 0,
        public readonly ?string $date = null,
        public readonly ?string $url = null,
        public readonly ?string $body = null,
        public readonly bool $editable = false,
        public readonly mixed $model = null,
    ) {}

    public static function dir(string $name, ?string $date = null, mixed $model = null): self
    {
        return new self(
            name: mb_strtoupper($name),
            isDirectory: true,
            date: $date,
            model: $model,
        );
    }

    public static function file(
        string $name,
        int $size,
        ?string $date = null,
        ?string $url = null,
        ?string $body = null,
        bool $editable = false,
        mixed $model = null,
    ): self {
        return new self(
            name: mb_strtoupper($name),
            isDirectory: false,
            size: $size,
            date: $date,
            url: $url,
            body: $body,
            editable: $editable,
            model: $model,
        );
    }

    public function displayDate(): string
    {
        return $this->date ?? '';
    }
}
