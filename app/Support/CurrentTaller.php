<?php

namespace App\Support;

use App\Models\Taller;

class CurrentTaller
{
    private ?Taller $taller = null;

    public function set(Taller $taller): void
    {
        $this->taller = $taller;
    }

    public function clear(): void
    {
        $this->taller = null;
    }

    public function taller(): ?Taller
    {
        return $this->taller;
    }

    public function id(): ?int
    {
        return $this->taller?->id;
    }
}
