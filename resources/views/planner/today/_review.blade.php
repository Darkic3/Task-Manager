@php
    $optionLabels = [
        'keep' => __('Keep'),
        'today' => __('Today'),
        'tomorrow' => __('Tomorrow'),
        'date' => __('Another date'),
        'backlog' => __('Backlog'),
        'cancel' => __('Dismiss'),
        'skip' => __('Not done'),
        'slip' => __('Log a slip'),
    ];
    $queue = $queue ?? [];
    $todayRows = $today ?? [];
    $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
@endphp
<div class="pl-today-review-backdrop" data-plt-review-backdrop>
    <div class="pl-today-review-sheet" role="dialog" aria-modal="true" aria-labelledby="plTodayReviewTitle">
        <header class="pl-today-review-head">
            <i class="bi bi-moon-stars" aria-hidden="true"></i>
            <h2 id="plTodayReviewTitle">{{ __('Day review') }}</h2>
            <span class="pl-today-review-date" dir="ltr">{{ app_num($date) }}</span>
            <button type="button" class="pl-today-review-close" data-plt-review-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>

        <form data-plt-review-form>
            <input type="hidden" name="date" value="{{ $date }}">
            <div class="pl-today-review-scroll">
                @if(count($queue))
                    <section class="pl-today-review-sec">
                        <h3><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ __('Needs a decision') }} <span class="n">{{ app_num(count($queue)) }}</span></h3>
                        @foreach($queue as $row)
                            @include('planner.today._review-row', ['row' => $row, 'optionLabels' => $optionLabels, 'date' => $date])
                        @endforeach
                    </section>
                @endif

                <section class="pl-today-review-sec">
                    <h3><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('Not done today') }} <span class="n">{{ app_num(count($todayRows)) }}</span></h3>
                    @forelse($todayRows as $row)
                        @include('planner.today._review-row', ['row' => $row, 'optionLabels' => $optionLabels, 'date' => $date])
                    @empty
                        <p class="pl-today-review-empty"><i class="bi bi-check2-circle" aria-hidden="true"></i> {{ __('Nothing unfinished.') }}</p>
                    @endforelse
                </section>

                <section class="pl-today-review-sec">
                    <h3><i class="bi bi-moon" aria-hidden="true"></i> {{ __('Night') }}</h3>
                    @if(!empty($sleep))
                        <div class="pl-today-review-grid">
                            <label>{{ __('Bedtime') }} ({{ $sleep['title'] }})
                                <input type="time" name="sleep_time"
                                       value="{{ $sleep['value'] !== null ? gmdate('H:i', (int) $sleep['value'] * 60) : '' }}"
                                       placeholder="{{ $sleep['target_time'] ? substr((string) $sleep['target_time'], 0, 5) : '' }}">
                                <input type="hidden" name="sleep_routine_id" value="{{ $sleep['routine_id'] }}">
                            </label>
                        </div>
                    @endif
                    <label class="pl-today-review-block">{{ __('One-sentence reflection (optional)') }}
                        <textarea name="reflection" rows="2" maxlength="2000">{{ $reflection['note'] ?? '' }}</textarea>
                        <input type="hidden" name="reflection_id" value="{{ $reflection['id'] ?? '' }}">
                    </label>
                </section>

                @if(!empty($gaps))
                    <section class="pl-today-review-sec">
                        <h3><i class="bi bi-clock-history" aria-hidden="true"></i> {{ __('Empty gaps') }}</h3>
                        @foreach($gaps as $gap)
                            <div class="pl-today-review-gap">
                                <span dir="ltr">{{ app_num($gap['start']) }}–{{ app_num($gap['end']) }}</span>
                                <span>{{ app_num($gap['minutes']) }} {{ __('min') }}</span>
                                <button type="button" data-plt-gap-log
                                        data-start="{{ $gap['start'] }}" data-end="{{ $gap['end'] }}">
                                    {{ __('Log what I did') }}
                                </button>
                            </div>
                        @endforeach
                    </section>
                @endif

                <section class="pl-today-review-sec is-summary">
                    <h3><i class="bi bi-clipboard-data" aria-hidden="true"></i> {{ __('Summary') }}</h3>
                    <p class="pl-today-review-summary" dir="ltr">
                        {{ app_num($hm($summary['planned'] ?? 0)) }} {{ __('planned') }}
                        · {{ app_num($hm($summary['done'] ?? 0)) }} {{ __('done') }}
                        · {{ app_num($hm($summary['unplanned'] ?? 0)) }} {{ __('unplanned') }}
                    </p>
                    @if(!empty($tomorrow))
                        <p class="pl-today-review-tomorrow">
                            <b>{{ __('Tomorrow') }}</b>
                            ({{ app_num($tomorrow['total'] ?? 0) }}):
                            {{ implode('، ', array_slice($tomorrow['first'] ?? [], 0, 3)) }}
                        </p>
                    @endif
                </section>
            </div>

            <footer class="pl-today-review-foot">
                <button type="button" class="pl-today-review-later" data-plt-review-close>{{ __('Later') }}</button>
                <button type="submit" class="pl-today-review-save">{{ __('Close day') }}</button>
            </footer>
        </form>
    </div>
</div>
