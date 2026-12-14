<?php

namespace App\Filament\Tables\Columns;

use Filament\Tables\Columns\TextColumn;

class LayoutAwareToggleableTextColumn extends TextColumn
{
    public function isToggleable(): bool
    {
        // Keep hidden layout columns in the toggle form so users can show them again.
        return (bool) $this->evaluate($this->isToggleable);
    }
}
