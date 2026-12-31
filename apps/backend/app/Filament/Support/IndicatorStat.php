<?php

namespace App\Filament\Support;

use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Filament's stat card with extra indicators: a badge next to the label, a progress bar with a
 * caption, a highlighted "needs attention" state, and trends from {@see Trend}. Everything else
 * (icon, description, sparkline, link) is Filament's own.
 */
class IndicatorStat extends Stat
{
    protected string $view = 'filament.widgets.indicator-stat';

    protected ?string $badge = null;

    protected string $badgeColor = 'primary';

    protected ?float $progress = null;

    protected ?string $progressCaption = null;

    protected string $progressColor = 'primary';

    protected bool $attention = false;

    public function badge(?string $label, string $color = 'primary'): static
    {
        $this->badge = $label;
        $this->badgeColor = $color;

        return $this;
    }

    /** @param float|null $percent 0–100; null hides the bar */
    public function progress(?float $percent, ?string $caption = null, string $color = 'primary'): static
    {
        $this->progress = $percent === null ? null : max(0.0, min(100.0, $percent));
        $this->progressCaption = $caption;
        $this->progressColor = $color;

        return $this;
    }

    /** Highlights the card (warning tint) and adds a "Needs attention" badge when $on is true. */
    public function attention(bool $on = true, string $label = 'Needs attention'): static
    {
        $this->attention = $on;
        if ($on && $this->badge === null) {
            $this->badge($label, 'warning');
        }

        return $this;
    }

    public function trend(Trend $trend): static
    {
        $this->description($trend->description())
            ->descriptionColor($trend->color());
        if ($icon = $trend->icon()) {
            $this->descriptionIcon($icon);
        }
        if ($chart = $trend->chart()) {
            $this->chart($chart)->chartColor($trend->color() === 'gray' ? 'primary' : $trend->color());
        }

        return $this;
    }

    public function getBadge(): ?string
    {
        return $this->badge;
    }

    public function getBadgeColor(): string
    {
        return $this->badgeColor;
    }

    public function getProgress(): ?float
    {
        return $this->progress;
    }

    public function getProgressCaption(): ?string
    {
        return $this->progressCaption;
    }

    public function getProgressColor(): string
    {
        return $this->progressColor;
    }

    public function needsAttention(): bool
    {
        return $this->attention;
    }
}
