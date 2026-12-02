<?php

namespace App\Support\Imports\Sheets;

/**
 * One column of an import template.
 *
 * kind: text   kept as text (phone numbers keep their leading zero)
 *       number whole number
 *       money  amount with 2 decimals
 *       date   a real date (dd/mm/yyyy in Excel)
 *       yesno  Yes / No dropdown
 *       list:Name  dropdown from the Lists sheet's "Name" column
 */
final class Column
{
    public function __construct(
        public readonly string $key,
        public readonly string $header,
        public readonly bool $required = false,
        public readonly string $kind = 'text',
        public readonly int $width = 18,
        public readonly string $note = '',
        public readonly ?string $example = null,
    ) {
    }

    public function label(): string
    {
        return $this->header . ($this->required ? ' *' : '');
    }

    /** The Lists sheet range this column picks from, or null. */
    public function listName(): ?string
    {
        if ($this->kind === 'yesno') {
            return 'YesNo';
        }

        return str_starts_with($this->kind, 'list:') ? substr($this->kind, 5) : null;
    }
}
