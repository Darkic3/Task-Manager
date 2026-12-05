{{-- Recursive compact row for a task inside a chapter section.
     Vars: $task, $grouped (tasks grouped by parent_id), $depth, $rootId --}}
@php
    $isDone = $task->status === 'completed';
    $chOverdue = $task->due_date
        && \Carbon\Carbon::parse($task->due_date)->startOfDay()->lt(now()->startOfDay())
        && $task->status !== 'completed';
    $chDueRel = null;
    if ($task->due_date) {
        $d = \Carbon\Carbon::parse($task->due_date)->startOfDay();
        $dd = (int) round(now()->copy()->startOfDay()->diffInDays($d, false));
        if ($dd === 0) {
            $chDueRel = __('Today');
        } elseif ($dd === 1) {
            $chDueRel = __('Tomorrow');
        } elseif ($dd === -1) {
            $chDueRel = __('1d late');
        } elseif ($dd < 0) {
            $chDueRel = __(':days d late', ['days' => abs($dd)]);
        } elseif ($dd > 1) {
            $chDueRel = __(':days d left', ['days' => $dd]);
        }
    }
    $kids = $grouped->get($task->id, collect());
    $padProp = app()->getLocale() === 'fa' ? 'padding-right' : 'padding-left';

    /* Scheduled (today or future)? — shows a pretty chip + fills the shortcut button */
    $rowDue = $task->due_date ? \Carbon\Carbon::parse($task->due_date)->startOfDay() : null;
    $rowScheduled = $task->time_period && $rowDue
        && $rowDue->gte(now()->startOfDay())
        && $task->status !== 'completed';
    $rowIsToday = $rowScheduled && $rowDue->isToday();
    $rowPlannedPeriod = $rowScheduled
        ? (config("routines.periods.{$task->time_period}.label") ? __(config("routines.periods.{$task->time_period}.label")) : __(ucfirst($task->time_period)))
        : null;
    $rowPlannedIcon = config("routines.periods.{$task->time_period}.icon") ?? 'bi-calendar-day';
    $rowSchedLabel = $rowScheduled
        ? ($rowIsToday ? $rowPlannedPeriod : trim(($chDueRel ?? '') . ' · ' . $rowPlannedPeriod, ' ·'))
        : null;
    $rowPlannedToday = $rowIsToday;
@endphp
<div class="cu-ch-row {{ $isDone ? 'is-done' : '' }}"
     data-id="{{ $task->id }}"
     data-root="{{ $rootId }}"
     data-depth="{{ $depth }}"
     data-parent="{{ $task->parent_id ?? '' }}"
     data-title="{{ strtolower($task->title) }}"
     data-priority="{{ $task->priority }}"
     data-project="{{ $task->project_id }}"
     data-status="{{ $task->status }}"
     data-due="{{ $task->due_date ?? '' }}"
     style="{{ $padProp }}:calc(10px + {{ $depth }} * 20px);">
    <input type="checkbox" class="cu-select-box" data-id="{{ $task->id }}" title="{{ __('Select task') }}">
    <button class="cu-check {{ $isDone ? 'done' : '' }}"
            title="{{ $isDone ? __('Mark as To Do') : __('Mark as Completed') }}">
        <i class="bi {{ $isDone ? 'bi-check-circle-fill' : 'bi-circle' }}"></i>
    </button>
    @if($kids->count() > 0)
        <button type="button" class="cu-ch-task-toggle collapsed" data-target="ch-children-{{ $task->id }}"
                title="{{ __('Expand / Collapse') }}" aria-expanded="false"
                onclick="var row=this.closest('.cu-ch-row'); var t=row?row.nextElementSibling:null; if(t&&t.classList.contains('cu-ch-children')){var h=t.style.display==='none'||t.classList.contains('is-collapsed'); if(h){t.style.display='';t.classList.remove('is-collapsed');}else{t.style.display='none';t.classList.add('is-collapsed');} this.classList.toggle('collapsed',!h); this.setAttribute('aria-expanded', h?'true':'false');}">
            <i class="bi bi-chevron-down"></i>
        </button>
    @else
        <span class="cu-ch-task-spacer"></span>
    @endif
<a href="{{ route('tasks.show', $task->id) }}" class="cu-task-title" title="{{ $task->title }}">
    {{ $task->title }}
</a>
<span class="cu-priority {{ $task->priority }}" title="{{ __(ucfirst($task->priority)) }} {{ __('Priority') }}">{{ __(ucfirst($task->priority)) }}</span>
@if($rowScheduled)
        <span class="cu-today-chip" title="{{ __('Scheduled') }} · {{ $rowSchedLabel }}">
            <i class="bi {{ $rowPlannedIcon }}"></i>{{ $rowSchedLabel }}
        </span>
    @endif
    @php $rowPlanNext = \App\Services\Plan\TaskScheduleService::nextLabel(($taskSchedules[$task->id] ?? null)['next'] ?? null); @endphp
    @if($rowPlanNext)
        <span class="cu-today-chip" style="background:#ecfdf5;color:#047857;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ __('Planned') }} · {{ $rowPlanNext }}">📅 {{ $rowPlanNext }}</span>
    @endif
    @if($task->due_date)
        <span class="cu-due {{ $chOverdue ? 'overdue' : '' }}" title="{{ app_date($d) }}">
            {{ $chDueRel }}
        </span>
    @endif
    @if($kids->count() > 0)
        <span class="cu-mini" title="{{ $kids->count() }} {{ __('Subtasks') }}">
            <i class="bi bi-diagram-3"></i>{{ $kids->count() }}
        </span>
    @endif
    @if(! $isDone)
        <button type="button"
                class="cu-day-shortcut {{ $rowScheduled ? 'is-set' : '' }}"
                data-add-day
                data-id="{{ $task->id }}"
                data-title="{{ $task->title }}"
                data-period="{{ $task->time_period }}"
                data-date="{{ $task->due_date ? \Carbon\Carbon::parse($task->due_date)->toDateString() : '' }}"
                title="{{ $rowScheduled ? __('Change day\'s slot') . ' · ' . $rowSchedLabel : __('Schedule task') }} (T)">
            <i class="bi {{ $rowScheduled ? 'bi-calendar2-check' : 'bi-calendar-plus' }}"></i>
            <span>{{ $rowScheduled ? $rowSchedLabel . ' ✓' : __('Plan') }}</span>
            <span class="cu-day-kbd">T</span>
        </button>
    @endif
    <div class="dropdown cu-card-menu">
        <button class="cu-task-menu-btn" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-three-dots"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size:13px;border-radius:8px;">
            @if(! $isDone)
                <li><button type="button" class="dropdown-item" data-add-day data-id="{{ $task->id }}" data-title="{{ $task->title }}" data-period="{{ $task->time_period }}"><i class="bi bi-calendar-plus me-2"></i>{{ __('Schedule task') }}</button></li>
                <li><hr class="dropdown-divider"></li>
            @endif
            <li><a class="dropdown-item" href="{{ route('tasks.show', $task->id) }}"><i class="bi bi-eye me-2"></i>{{ __('View') }}</a></li>
            <li><a class="dropdown-item" href="{{ route('tasks.edit', $task->id) }}?return_to={{ urlencode(request()->fullUrl()) }}"><i class="bi bi-pencil me-2"></i>{{ __('Edit') }}</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><button class="dropdown-item text-danger cu-del-task" data-id="{{ $task->id }}"><i class="bi bi-trash me-2"></i>{{ __('Delete') }}</button></li>
        </ul>
    </div>
</div>
@if($kids->count() > 0)
    <div class="cu-ch-children is-collapsed" id="ch-children-{{ $task->id }}" style="display:none;">
        @foreach($kids as $kid)
            @include('tasks._chapter-row', ['task' => $kid, 'grouped' => $grouped, 'depth' => $depth + 1, 'rootId' => $rootId])
        @endforeach
    </div>
@endif
