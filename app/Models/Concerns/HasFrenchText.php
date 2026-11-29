<?php

namespace App\Models\Concerns;

use App\Support\LocalizedText;

/**
 * For models whose player-facing columns each have a `<column>_fr` twin. The model lists them in
 * `protected array $frenchText`. The English column stays what is stored and edited; reads for players go
 * through {@see localized()} or {@see inLocale()}.
 */
trait HasFrenchText
{
    public function localized(string $column, ?string $locale = null): ?string
    {
        return LocalizedText::pick($this->getAttribute($column), $this->getAttribute($column . '_fr'), $locale ?? app()->getLocale());
    }

    /**
     * A copy whose translatable columns hold the text for the locale, for views and API responses. Never save it.
     */
    public function inLocale(?string $locale = null): static
    {
        $copy = clone $this;
        foreach ($this->frenchText as $column) {
            $copy->setAttribute($column, $this->localized($column, $locale));
        }

        return $copy;
    }
}
