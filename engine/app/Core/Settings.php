<?php
namespace Town\Core;

final class Settings
{
    private ?array $all = null;

    public function __construct(private Db $db) {}

    public function get(string $name, string $default = ''): string
    {
        $this->all ??= array_column($this->db->all('SELECT name, value FROM {settings}'), 'value', 'name');
        return $this->all[$name] ?? $default;
    }

    public function forget(): void { $this->all = null; }

    public function set(string $name, string $value): void
    {
        $this->db->put('settings', ['name' => $name], ['value' => $value]);
        if ($this->all !== null) $this->all[$name] = $value;
    }
}
