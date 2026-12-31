{{--
  IndicatorStat card: Filament's stat view (filament/widgets stats-overview-widget/stat) plus a
  badge, a progress bar and an attention state. Colours use Filament's palette variables, and
  every indicator is also written as text, so nothing relies on colour alone.
--}}
@php
    use Filament\Support\Enums\IconPosition;
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\StatsOverviewWidgetComponent\StatComponent\ChartComponent;
    use Filament\Widgets\View\Components\StatsOverviewWidgetComponent\StatComponent\DescriptionComponent;
    use Filament\Widgets\View\Components\StatsOverviewWidgetComponent\StatComponent\StatsOverviewWidgetStatChartComponent;

    $chartColor = $getChartColor() ?? 'gray';
    $chartComponentClass = app()->bound(ChartComponent::class) ? ChartComponent::class : StatsOverviewWidgetStatChartComponent::class;
    $descriptionColor = $getDescriptionColor() ?? 'gray';
    $descriptionIcon = $getDescriptionIcon();
    $descriptionIconPosition = $getDescriptionIconPosition();
    $url = $getUrl();
    $tag = $url ? 'a' : 'div';
@endphp

<{!! $tag !!}
    @if ($url)
        {{ \Filament\Support\generate_href_html($url, $shouldOpenUrlInNewTab()) }}
    @endif
    {{
        $getExtraAttributeBag()
            ->class([
                'fi-wi-stats-overview-stat',
            ])
            ->style($needsAttention() ? ['background-color: color-mix(in oklab, var(--warning-50) 70%, transparent)', 'box-shadow: 0 0 0 1px var(--warning-300)'] : [])
    }}
>
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            {{ \Filament\Support\generate_icon_html($getIcon()) }}

            <span class="fi-wi-stats-overview-stat-label">
                {{ $getLabel() }}
            </span>

        </div>

        @if (filled($badge = $getBadge()))
            <div style="display: flex; margin-top: -0.25rem">
                <x-filament::badge :color="$getBadgeColor()" size="sm">{{ $badge }}</x-filament::badge>
            </div>
        @endif

        @if (filled($value = $getValue()))
            <div class="fi-wi-stats-overview-stat-value">
                {{ $value }}
            </div>
        @else
            <div class="fi-wi-stats-overview-stat-placeholder">
                {{ $getPlaceholder() }}
            </div>
        @endif

        @if ($description = $getDescription())
            <div
                {{ (new FilamentComponentAttributeBag)->color(DescriptionComponent::class, $descriptionColor)->class(['fi-wi-stats-overview-stat-description']) }}
            >
                @if ($descriptionIcon && in_array($descriptionIconPosition, [IconPosition::Before, 'before']))
                    {{ \Filament\Support\generate_icon_html($descriptionIcon, attributes: (new FilamentComponentAttributeBag)) }}
                @endif

                <span>
                    {{ $description }}
                </span>

                @if ($descriptionIcon && in_array($descriptionIconPosition, [IconPosition::After, 'after']))
                    {{ \Filament\Support\generate_icon_html($descriptionIcon, attributes: (new FilamentComponentAttributeBag)) }}
                @endif
            </div>
        @endif
        @if (($progress = $getProgress()) !== null)
            <div style="margin-top: 0.25rem">
                <div role="progressbar" aria-valuenow="{{ round($progress) }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $getLabel() }}: {{ round($progress) }}%"
                    style="height: 0.5rem; border-radius: 9999px; background: var(--gray-200); overflow: hidden">
                    <div style="height: 100%; width: {{ $progress }}%; border-radius: 9999px; background: var(--{{ $getProgressColor() }}-500)"></div>
                </div>
                @if (filled($caption = $getProgressCaption()))
                    <p style="margin: 0.5rem 0 0; font-size: 0.8125rem; color: var(--gray-500)">{{ $caption }}</p>
                @endif
            </div>
        @endif

    </div>

    @if ($chart = $getChart())
        @php
            $chartAttributes = (new FilamentComponentAttributeBag)
                ->color($chartComponentClass, $chartColor)
                ->class(['fi-wi-stats-overview-stat-chart']);
        @endphp

        {{-- An empty function to initialize the Alpine component with until it's loaded with `x-load`. --}}
        <div x-data="{ statsOverviewStatChart() {} }">
            <div
                x-load
                x-load-src="{{ FilamentAsset::getAlpineComponentSrc('stats-overview/stat/chart', 'filament/widgets') }}"
                wire:key="{{ $this->getId() }}.{{ $getKey() }}.chart.{{ md5(serialize($chartAttributes->getAttributes())) }}"
                wire:ignore
                x-data="statsOverviewStatChart({
                            key: @js($getKey(false)),
                            labels: @js(array_keys($chart)),
                            values: @js(array_values($chart)),
                        })"
                {{ $chartAttributes }}
            >
                {{-- The label and value are already exposed as text, so the trend sparkline is decorative. --}}
                <canvas x-ref="canvas" aria-hidden="true"></canvas>

                {{--
                    These empty elements carry the colors the chart should be painted in, so that a theme
                    can set them with an ordinary `color` declaration.
                --}}
                <span
                    aria-hidden="true"
                    x-ref="backgroundColorElement"
                    class="fi-wi-stats-overview-stat-chart-bg-color"
                ></span>

                <span
                    aria-hidden="true"
                    x-ref="borderColorElement"
                    class="fi-wi-stats-overview-stat-chart-border-color"
                ></span>
            </div>
        </div>
    @endif
</{!! $tag !!}>
