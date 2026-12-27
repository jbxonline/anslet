<?php

namespace Anslet\Roles;

readonly class Role
{
    public const string DEFAULT_COLOR = '#5746dc';

    public const string DEFAULT_ICON = 'shield';

    public const array ICONS = ['shield', 'star', 'user', 'heart', 'chat', 'flag', 'book', 'bolt'];

    public function __construct(
        public int|string $id,
        public string $driver,
        public string $display_name,
        public string $color,
        public string $icon,
        public ?string $name = null,
        public ?int $users_count = null,
        public bool $protected = false,
        public bool $global = false,
    ) {}

    public function key(): string
    {
        return $this->driver.'-'.$this->id;
    }
}
