@extends('admin.layout')

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/progression-stats.css') }}">
@endsection

@section('content')
    <main class="standart-page progression-stats">
        <header class="ps-page-head">
            <p class="ps-eyebrow">{{ __('progression_stats.admin_eyebrow') }}</p>
            <h1>{{ __('progression_stats.admin_title') }}</h1>
            @if ($stats !== null)
                <p class="ps-meta">{{ __('progression_stats.generated', [
                    'version' => $stats['snapshot_version'],
                    'time' => \Illuminate\Support\Carbon::parse($stats['generated_at'])->setTimezone(config('app.timezone'))->locale(app()->getLocale())->isoFormat('lll'),
                ]) }}</p>
            @endif
        </header>

        @if ($stats === null)
            <div class="ps-empty">
                <p>{{ __('progression_stats.no_model') }}</p>
            </div>
        @else
            @php
                $locale = app()->getLocale();
                $formatNumber = fn (float $value, int $decimals = 0) => number_format($value, $decimals, __('common.number.decimal'), __('common.number.thousands'));
                $niceMax = function (int $value): int {
                    if ($value <= 4) {
                        return 4;
                    }
                    $step = 10 ** (strlen((string) $value) - 1);
                    foreach ([1, 2, 2.5, 5, 10] as $factor) {
                        if ($value <= $factor * $step) {
                            return (int) ($factor * $step);
                        }
                    }

                    return $value;
                };
                $generated = \Illuminate\Support\Carbon::parse($stats['generated_at']);
                $activityByDay = collect($stats['activity'])->pluck('completed', 'day');
                $activityDays = [];
                for ($i = 29; $i >= 0; $i--) {
                    $day = $generated->copy()->subDays($i)->toDateString();
                    $activityDays[] = ['day' => $day, 'completed' => (int) ($activityByDay[$day] ?? 0)];
                }
                $activityTotal = array_sum(array_column($activityDays, 'completed'));
                $activityPeak = max(array_column($activityDays, 'completed'));
                $activityMax = $niceMax($activityPeak);
                $stages = $stats['stages'];
                $histMax = $niceMax(max(array_column($stages, 'progressions') ?: [0]));
                $activeRatio = $stats['progressions'] === 0 ? 0 : $stats['active_progressions'] / $stats['progressions'];

                $cumulative = 0;
                $medianStage = null;
                foreach ($stages as $stage) {
                    $cumulative += $stage['progressions'];
                    if ($medianStage === null && $stats['progressions'] > 0 && $cumulative * 2 >= $stats['progressions']) {
                        $medianStage = $stage['number'];
                    }
                }
                $stageCount = count($stages);
                $mixOf = fn (int $index) => $stageCount <= 1 ? 100 : (int) round(100 - 80 * $index / ($stageCount - 1));

                // Completion curve, drawn in a 440 x 220 box, about the card width: 40 px left for the axis, 28 px below for the stage numbers.
                $curve = ['w' => 440, 'h' => 220, 'left' => 40, 'right' => 10, 'top' => 24, 'bottom' => 28];
                $plotW = $curve['w'] - $curve['left'] - $curve['right'];
                $plotH = $curve['h'] - $curve['top'] - $curve['bottom'];
                $points = [];
                foreach ($stages as $i => $stage) {
                    $points[] = [
                        'x' => round($curve['left'] + ($stageCount <= 1 ? $plotW / 2 : $plotW * $i / ($stageCount - 1)), 1),
                        'y' => round($curve['top'] + (1 - $stage['reached_rate']) * $plotH, 1),
                        'stage' => $stage,
                    ];
                }
                // A value label is skipped when it would sit on the previous shown one; the table below has every value.
                $shown = null;
                foreach ($points as $i => $point) {
                    $isLast = $i === count($points) - 1;
                    $points[$i]['labeled'] = $shown === null
                        || ($isLast && abs($point['y'] - $shown['y']) >= 14)
                        || (!$isLast && (abs($point['x'] - $shown['x']) >= 34 || abs($point['y'] - $shown['y']) >= 14));
                    if ($points[$i]['labeled']) {
                        $shown = $point;
                    }
                }
                $line = implode(' ', array_map(fn ($p) => "{$p['x']},{$p['y']}", $points));
                $baseY = $curve['top'] + $plotH;
                $area = $points === [] ? '' : 'M' . $points[0]['x'] . ',' . $baseY . ' L' . $line . ' L' . end($points)['x'] . ',' . $baseY . ' Z';
                $milestonesByStage = collect($stats['milestones'])->sortBy([['stage', 'asc'], ['title', 'asc']])->groupBy('stage');
            @endphp

            <dl class="ps-kpis">
                <div class="ps-kpi">
                    <dt>{{ __('progression_stats.progressions') }}</dt>
                    <dd class="ps-kpi__value" data-stat="progressions"><x-number :value="$stats['progressions']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('progression_stats.progressions_hint') }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('progression_stats.active_progressions') }}</dt>
                    <dd class="ps-kpi__value" data-stat="active"><x-number :value="$stats['active_progressions']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('progression_stats.active_hint', ['percent' => __('common.number.percent', ['value' => $formatNumber($activeRatio * 100)])]) }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('progression_stats.milestones_30d') }}</dt>
                    <dd class="ps-kpi__value" data-stat="activity-total"><x-number :value="$activityTotal" /></dd>
                    <dd class="ps-kpi__hint">{{ __('progression_stats.per_day', ['count' => $formatNumber($activityTotal / 30, 1)]) }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('progression_stats.playtime_players') }}</dt>
                    <dd class="ps-kpi__value" data-stat="playtime-players"><x-number :value="$stats['playtime']['players']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('progression_stats.playtime_players_hint') }}</dd>
                </div>
                <div class="ps-kpi">
                    <dt>{{ __('progression_stats.playtime_total') }}</dt>
                    <dd class="ps-kpi__value" data-stat="playtime-total"><x-duration :seconds="$stats['playtime']['seconds']" /></dd>
                    <dd class="ps-kpi__hint">{{ __('progression_stats.playtime_total_hint') }}</dd>
                </div>
            </dl>

            <h2 class="ps-section-title">{{ __('progression_stats.overview_title') }}</h2>
            <div class="ps-grid ps-grid--overview">
                <section class="ps-card" data-chart="histogram">
                    <h2>{{ __('progression_stats.stages_title') }}</h2>
                    <p class="ps-meta">{{ __('progression_stats.histogram_hint') }}</p>
                    <div class="ps-plot" style="--ps-columns: {{ max(1, $stageCount) }}">
                        <ul class="ps-plot__grid" aria-hidden="true">
                            <li style="--ps-at: 1"><span><x-number :value="$histMax" /></span></li>
                            <li style="--ps-at: 0.5"><span><x-number :value="$histMax / 2" :decimals="$histMax % 2 === 0 ? 0 : 1" /></span></li>
                            <li style="--ps-at: 0"><span>0</span></li>
                        </ul>
                        <ol class="ps-plot__bars" aria-label="{{ __('progression_stats.stages_title') }}">
                            @foreach ($stages as $stage)
                                <li data-stage="{{ $stage['number'] }}" @class(['is-zero' => $stage['progressions'] === 0])>
                                    <span class="ps-plot__value" data-col="at"><x-number :value="$stage['progressions']" /></span>
                                    <span class="ps-plot__bar" style="--ps-value: {{ round($stage['progressions'] / $histMax, 4) }}"></span>
                                    <span class="ps-plot__label">{{ $stage['number'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <p class="ps-plot__axis-title">{{ __('progression_stats.stage_axis') }}</p>
                </section>

                <section class="ps-card" data-chart="distribution">
                    <h2>{{ __('progression_stats.distribution_title') }}</h2>
                    <p class="ps-meta">{{ __('progression_stats.distribution_hint') }}</p>
                    <div class="ps-stack" aria-hidden="true">
                        @foreach ($stages as $i => $stage)
                            @if ($stage['progressions'] > 0)
                                <span class="ps-stack__part" style="--ps-share: {{ round($stage['progressions'] / max(1, $stats['progressions']), 4) }}; --ps-mix: {{ $mixOf($i) }}%">
                                    @if ($stage['progressions'] / max(1, $stats['progressions']) >= 0.06){{ $stage['number'] }}@endif
                                </span>
                            @endif
                        @endforeach
                    </div>
                    <ol class="ps-legend">
                        @foreach ($stages as $i => $stage)
                            <li data-stage="{{ $stage['number'] }}">
                                <span class="ps-legend__swatch" style="--ps-mix: {{ $mixOf($i) }}%" aria-hidden="true"></span>
                                <span class="ps-legend__name">{{ __('progression_stats.stage_badge', ['number' => $stage['number']]) }}</span>
                                <span class="ps-legend__value"><x-number :value="$stage['progressions']" /></span>
                                <span class="ps-legend__share" data-col="share"><x-percent :ratio="$stats['progressions'] === 0 ? 0 : $stage['progressions'] / $stats['progressions']" /></span>
                            </li>
                        @endforeach
                    </ol>
                    @if ($medianStage !== null)
                        <p class="ps-meta ps-stack__median" data-stat="median-stage">{{ __('progression_stats.median_stage', ['number' => $medianStage]) }}</p>
                    @endif
                </section>

                <section class="ps-card" data-chart="curve">
                    <h2>{{ __('progression_stats.curve_title') }}</h2>
                    <p class="ps-meta">{{ __('progression_stats.curve_hint') }}</p>
                    <svg class="ps-curve" viewBox="0 0 {{ $curve['w'] }} {{ $curve['h'] }}" role="img" aria-label="{{ __('progression_stats.curve_title') }}">
                        <defs>
                            <linearGradient id="ps-curve-fill" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="var(--arf-color-brand-orange)" stop-opacity="0.45" />
                                <stop offset="1" stop-color="var(--arf-color-brand-orange)" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        @foreach ([1, 0.5, 0] as $tick)
                            @php($y = $curve['top'] + (1 - $tick) * $plotH)
                            <line class="ps-curve__grid" x1="{{ $curve['left'] }}" x2="{{ $curve['w'] - $curve['right'] }}" y1="{{ $y }}" y2="{{ $y }}" />
                            <text class="ps-curve__axis" x="{{ $curve['left'] - 8 }}" y="{{ $y + 4 }}" text-anchor="end"><x-percent :ratio="$tick" /></text>
                        @endforeach
                        @if ($area !== '')
                            <path class="ps-curve__area" d="{{ $area }}" fill="url(#ps-curve-fill)" />
                            <polyline class="ps-curve__line" points="{{ $line }}" />
                        @endif
                        @foreach ($points as $point)
                            <g data-stage="{{ $point['stage']['number'] }}">
                                <circle class="ps-curve__dot" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="5" />
                                @if ($point['labeled'])
                                    <text class="ps-curve__value" x="{{ $point['x'] + ($loop->first ? 6 : ($loop->last ? -6 : 0)) }}" y="{{ $point['y'] - 11 }}" text-anchor="{{ $loop->first ? 'start' : ($loop->last ? 'end' : 'middle') }}" data-col="reached-rate"><x-percent :ratio="$point['stage']['reached_rate']" /></text>
                                @endif
                                <text class="ps-curve__axis" x="{{ $point['x'] }}" y="{{ $curve['h'] - 10 }}" text-anchor="middle">{{ $point['stage']['number'] }}</text>
                            </g>
                        @endforeach
                    </svg>
                    <p class="ps-plot__axis-title">{{ __('progression_stats.stage_axis') }}</p>
                </section>

                <section class="ps-card" data-chart="activity">
                    <h2>{{ __('progression_stats.activity_title') }}</h2>
                    @if ($activityTotal === 0)
                        <div class="ps-empty">
                            <p class="ps-empty__title">{{ __('progression_stats.activity_empty_title') }}</p>
                            <p>{{ __('progression_stats.none') }}</p>
                        </div>
                    @else
                        <p class="ps-meta">{{ __('progression_stats.activity_peak', ['count' => $activityPeak]) }}</p>
                        <div class="ps-plot ps-plot--dense" style="--ps-columns: 30">
                            <ul class="ps-plot__grid" aria-hidden="true">
                                <li style="--ps-at: 1"><span><x-number :value="$activityMax" /></span></li>
                                <li style="--ps-at: 0.5"><span><x-number :value="$activityMax / 2" :decimals="$activityMax % 2 === 0 ? 0 : 1" /></span></li>
                                <li style="--ps-at: 0"><span>0</span></li>
                            </ul>
                            <ol class="ps-plot__bars" aria-label="{{ __('progression_stats.activity_title') }}">
                                @foreach ($activityDays as $i => $day)
                                    @php($date = \Illuminate\Support\Carbon::parse($day['day'])->locale($locale))
                                    <li data-day="{{ $day['day'] }}" @class(['is-labeled' => (29 - $i) % 7 === 0, 'is-zero' => $day['completed'] === 0])>
                                        <span class="ps-plot__bar" style="--ps-value: {{ round($day['completed'] / $activityMax, 4) }}"></span>
                                        <span class="ps-plot__tip">{{ $date->isoFormat('D MMM') }}: <span data-col="completed">{{ $day['completed'] }}</span></span>
                                        <span class="ps-plot__label" aria-hidden="true">{{ $date->isoFormat('D/M') }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                </section>
            </div>

            <section class="ps-card ps-section" data-section="stages">
                <h2>{{ __('progression_stats.stage_detail_title') }}</h2>
                <div class="ps-table-wrap">
                    <table class="ps-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('progression_stats.stage') }}</th>
                                <th scope="col" class="is-num">{{ __('progression_stats.at_stage') }}</th>
                                <th scope="col" class="is-num">{{ __('progression_stats.reached') }}</th>
                                <th scope="col" class="ps-table__bar-col">{{ __('progression_stats.curve_title') }}</th>
                                <th scope="col" class="is-num">{{ __('progression_stats.median_time') }}</th>
                                <th scope="col" class="is-num">{{ __('progression_stats.samples') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stages as $stage)
                                <tr data-stage="{{ $stage['number'] }}">
                                    <th scope="row">
                                        <span class="ps-stage__badge" aria-hidden="true">{{ $stage['number'] }}</span>
                                        <span class="ps-table__name">{{ $stage['name'] }}</span>
                                    </th>
                                    <td class="is-num" data-col="at"><x-number :value="$stage['progressions']" /></td>
                                    <td class="is-num" data-col="reached"><x-number :value="$stage['reached']" /></td>
                                    <td class="ps-table__bar-col">
                                        <div class="ps-table__bar">
                                            <span class="ps-bar" aria-hidden="true"><span style="--ps-value: {{ $stage['reached_rate'] }}"></span></span>
                                            <small data-col="reached-rate"><x-percent :ratio="$stage['reached_rate']" /></small>
                                        </div>
                                    </td>
                                    <td class="is-num" data-col="median"><x-duration :seconds="$stage['median_seconds']" /></td>
                                    <td class="is-num" data-col="samples"><x-number :value="$stage['samples']" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <h2 class="ps-section-title">{{ __('progression_stats.milestones_title') }}</h2>
            <div class="ps-grid ps-grid--detail">
                <section class="ps-card ps-card--wide">
                    <h2>{{ __('progression_stats.stalls_title') }}</h2>
                    <p class="ps-meta">{{ __('progression_stats.stalls_hint') }}</p>
                    @if ($stats['stalls'] === [])
                        <div class="ps-empty">
                            <p class="ps-empty__title">{{ __('progression_stats.stalls_empty_title') }}</p>
                            <p>{{ __('progression_stats.stalls_empty') }}</p>
                        </div>
                    @else
                        @php($waitingMax = max(1, max(array_column($stats['stalls'], 'waiting'))))
                        <ol class="ps-stalls">
                            @foreach ($stats['stalls'] as $milestone)
                                <li data-milestone="{{ $milestone['key'] }}">
                                    <span class="ps-stalls__rank" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <div class="ps-stalls__body">
                                        <div class="ps-stalls__head">
                                            <span class="ps-stalls__title" title="{{ $milestone['title'] }}">{{ $milestone['title'] }}</span>
                                            <span class="ps-chip">{{ __('progression_stats.stage_badge', ['number' => $milestone['stage']]) }}</span>
                                        </div>
                                        <span class="ps-bar" aria-hidden="true"><span style="--ps-value: {{ round($milestone['waiting'] / $waitingMax, 4) }}"></span></span>
                                        <dl class="ps-stalls__meta">
                                            <div><dt>{{ __('progression_stats.waiting') }}</dt><dd data-col="waiting"><x-number :value="$milestone['waiting']" /></dd></div>
                                            <div><dt>{{ __('progression_stats.completed') }}</dt><dd data-col="completed"><x-number :value="$milestone['completed']" /></dd></div>
                                            <div><dt>{{ __('progression_stats.rate') }}</dt><dd data-col="rate"><x-percent :ratio="$milestone['rate']" /></dd></div>
                                        </dl>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>

                <section class="ps-card ps-card--wide" data-section="milestones">
                    <h2>{{ __('progression_stats.milestones_title') }}</h2>
                    <p class="ps-meta">{{ __('progression_stats.milestones_hint') }}</p>
                    <div class="ps-table-wrap ps-table-wrap--scroll">
                        <table class="ps-table ps-table--compact">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('progression_stats.milestone') }}</th>
                                    <th scope="col" class="is-num">{{ __('progression_stats.completed') }}</th>
                                    <th scope="col" class="ps-table__bar-col">{{ __('progression_stats.rate') }}</th>
                                    <th scope="col" class="is-num">{{ __('progression_stats.waiting') }}</th>
                                </tr>
                            </thead>
                            @foreach ($milestonesByStage as $number => $rows)
                                <tbody>
                                    <tr class="ps-table__group"><th colspan="4" scope="rowgroup">{{ __('progression_stats.stage_badge', ['number' => $number]) }}</th></tr>
                                    @foreach ($rows as $milestone)
                                        <tr data-milestone="{{ $milestone['key'] }}">
                                            <th scope="row"><span class="ps-table__name" title="{{ $milestone['key'] }}">{{ $milestone['title'] }}</span></th>
                                            <td class="is-num" data-col="completed"><x-number :value="$milestone['completed']" /></td>
                                            <td class="ps-table__bar-col">
                                                <div class="ps-table__bar">
                                                    <span class="ps-bar" aria-hidden="true"><span style="--ps-value: {{ $milestone['rate'] }}"></span></span>
                                                    <small data-col="rate"><x-percent :ratio="$milestone['rate']" /></small>
                                                </div>
                                            </td>
                                            <td class="is-num" data-col="waiting"><x-number :value="$milestone['waiting']" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </section>
            </div>
        @endif
    </main>
@endsection
