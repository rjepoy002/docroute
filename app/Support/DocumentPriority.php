<?php

namespace App\Support;

enum DocumentPriority: string
{
    case Normal = 'Normal';
    case High = 'High';
    case Urgent = 'Urgent';

    public const DEFAULT = self::Normal;

    public function rank(): int
    {
        return match ($this) {
            self::Normal => 1,
            self::High => 2,
            self::Urgent => 3,
        };
    }

    public function storedValues(): array
    {
        $value = strtolower($this->value);

        return $this === self::Normal ? [$value, 'low'] : [$value];
    }

    public static function fromStored(?string $value): ?self
    {
        $value = strtolower(trim($value ?? '', ' '));
        foreach (self::cases() as $priority) {
            if (in_array($value, $priority->storedValues(), true)) {
                return $priority;
            }
        }

        return null;
    }
}
