{{-- Today-only combined add box. It merges the old «+» sheet, the quick-add task
     box and the existing-task picker into one place: browse projects → chapters
     → sections, tick the tasks (or a whole parent — then confirm to tick
     all of its subtasks too), then give the whole selection ONE time box
     on today's timeline.
     The time box is flexible: a day zone, exact hours, or no time at all.
     Used only inside #plTodayHost (today_view=today). Other views keep their boxes. --}}
@php
    $dayZones = [];
    $projectOptions = [];
    if (auth()->check()) {
        $zoneService = app(\App\Services\DayZoneService::class);
        $zoneService->ensureDefaults(auth()->user());
        $dayZones = $zoneService->resolveForDate(auth()->user(), $date);
        $projectOptions = \App\Models\Project::where('user_id', auth()->id())
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id']);
        $goalOptions = \App\Models\Goal::forUser(auth()->id())->active()
            ->orderBy('title')
            ->get(['id', 'title']);
    } else {
        $goalOptions = collect();
    }
@endphp
<div class="pl-qa" id="plTodayAdd" hidden
     data-date="{{ $date->toDateString() }}"
     data-add-url="{{ route('plans.add') }}"
     data-browse-url="{{ route('plans.browse') }}"
     data-search-url="{{ route('plans.tasks.search') }}"
     data-quick-url="{{ route('planner.quick-add.task') }}"
     data-log-url="{{ route('plans.day.daylog') }}"
     data-i-loading="{{ __('Loading…') }}"
     data-i-empty="{{ __('No tasks here. Pick another folder.') }}"
     data-i-noresult="{{ __('No results.') }}"
     data-i-error="{{ __('Something went wrong. Please try again.') }}"
     data-i-all="{{ __('All projects') }}"
     data-i-topics="{{ __('topics') }}"
     data-i-min="{{ __('min') }}"
     data-i-bundle="{{ __('bundle') }}"
     data-i-selected="{{ __('Selected') }}"
     data-i-selectall="{{ __('Select all here') }}"
     data-i-deselectall="{{ __('Deselect all') }}"
     data-i-add="{{ __('Add to today') }}"
     data-i-added="{{ __('Added to today.') }}"
     data-i-tasks="{{ __('tasks') }}"
     data-i-subtasks-confirm="{{ __('Select all subtasks of this task too?') }}"
     data-i-yes="{{ __('Yes') }}"
     data-i-cancel="{{ __('Cancel') }}">
    <div class="pl-qa-backdrop" data-pta-close></div>
    <div class="pl-qa-dialog pl-qa-dialog-pro" role="dialog" aria-modal="true" aria-labelledby="plTodayAddTitle">
        <div class="pl-qa-pro-head">
            <span class="pl-qa-pro-icon"><i class="bi bi-plus-lg" aria-hidden="true"></i></span>
            <span class="pl-qa-pro-titles">
                <span class="pl-qa-title" id="plTodayAddTitle">{{ __('Add to today') }}</span>
                <span class="pl-qa-sub">{{ app_human_date($date) }} · {{ __('Pick tasks, then give them one time box') }}</span>
            </span>
            <button type="button" class="pl-qa-x" data-pta-close aria-label="{{ __('Close') }}">&times;</button>
        </div>

        <div class="pl-qa-tabs" role="tablist">
            <button type="button" class="pl-qa-tab active" data-pta-tab="existing" role="tab">
                <i class="bi bi-inboxes" aria-hidden="true"></i> {{ __('Existing tasks') }}
            </button>
            <button type="button" class="pl-qa-tab" data-pta-tab="new" role="tab">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('New task') }}
            </button>
            <button type="button" class="pl-qa-tab" data-pta-tab="log" role="tab">
                <i class="bi bi-pencil" aria-hidden="true"></i> {{ __('Log what I did') }}
            </button>
        </div>

        {{-- Existing tasks: project → chapter → task browser --}}
        <div data-pta-panel="existing">
            <div class="pl-bl-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="plTodayAddSearch" autocomplete="off"
                       placeholder="{{ __('Search tasks…') }}" aria-label="{{ __('Search tasks') }}">
                <button type="button" class="pl-qadd-clear" id="plTodayAddClear" hidden
                        aria-label="{{ __('Clear') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
            <div class="pta-nav">
                <div class="pta-crumbs" id="plTodayAddCrumbs"></div>
                <button type="button" class="pta-selectall" id="plTodayAddSelectAll">{{ __('Select all here') }}</button>
            </div>
            <div class="pta-list" id="plTodayAddList" role="listbox" aria-multiselectable="true"
                 aria-label="{{ __('Tasks') }}"></div>
            <div class="pta-picked" id="plTodayAddPicked" hidden></div>

            <div class="pta-box">
                <div class="pta-kind" id="plTodayAddKind" hidden>
                    <span class="pl-qa-label">{{ __('Add as') }}</span>
                    <div class="pta-modes" role="group" aria-label="{{ __('Add as') }}">
                        <button type="button" class="pta-mode active" data-pta-kind="bundle" aria-pressed="true">
                            <i class="bi bi-collection" aria-hidden="true"></i> {{ __('One box') }}
                        </button>
                        <button type="button" class="pta-mode" data-pta-kind="separate" aria-pressed="false">
                            <i class="bi bi-list-ul" aria-hidden="true"></i> {{ __('Separate tasks') }}
                        </button>
                    </div>
                    <p class="pta-hint" data-pta-kind-hint="bundle">{{ __('The selected tasks become one box on today.') }}</p>
                    <p class="pta-hint" data-pta-kind-hint="separate" hidden>{{ __('Each task gets its own row on today with the same time box.') }}</p>
                </div>
                <span class="pl-qa-label">{{ __('Time box') }}</span>
                <div class="pta-modes" role="group" aria-label="{{ __('Time box') }}">
                    <button type="button" class="pta-mode active" data-pta-mode="zone">
                        <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i> {{ __('Day zone') }}
                    </button>
                    <button type="button" class="pta-mode" data-pta-mode="clock">
                        <i class="bi bi-clock" aria-hidden="true"></i> {{ __('Exact time') }}
                    </button>
                    <button type="button" class="pta-mode" data-pta-mode="none">
                        <i class="bi bi-dash-circle" aria-hidden="true"></i> {{ __('No time box') }}
                    </button>
                </div>

                <div class="pta-zones" data-pta-mode-panel="zone" id="plTodayAddZones">
                    @foreach($dayZones as $zoneRow)
                        <button type="button" class="pta-zone" data-pta-zone="{{ $zoneRow['zone']->id }}">
                            <span class="pta-zone-dot" style="background:{{ $zoneRow['zone']->color ?: '#8b5cf6' }}"></span>
                            <span class="pta-zone-name">{{ __($zoneRow['name']) }}</span>
                            @if(!empty($zoneRow['start_time']) && !empty($zoneRow['end_time']))
                                <small dir="ltr">{{ app_num($zoneRow['start_time']) }}–{{ app_num($zoneRow['end_time']) }}</small>
                            @endif
                        </button>
                    @endforeach
                    <button type="button" class="pta-zone is-clear" data-pta-zone="">{{ __('No zone') }}</button>
                </div>

                <div class="pl-qa-row" data-pta-mode-panel="clock" hidden>
                    <div class="pl-qa-field">
                        <span class="pl-qa-label">{{ __('Start') }}</span>
                        <input type="time" id="plTodayAddStart">
                    </div>
                    <div class="pl-qa-field">
                        <span class="pl-qa-label">{{ __('End') }}</span>
                        <input type="time" id="plTodayAddEnd">
                    </div>
                    <div class="pl-qa-field">
                        <span class="pl-qa-label">{{ __('Duration') }}</span>
                        <input type="text" id="plTodayAddDuration" readonly value="—">
                    </div>
                </div>

                <p class="pta-hint" data-pta-mode-panel="none" hidden>{{ __('No time: the task stays in the “No time slot” group.') }}</p>
                <p class="pta-hint">{{ __('Time is optional. Pick a zone, or type exact hours.') }}</p>
            </div>

            <div class="pl-qa-actions pl-qa-actions-split">
                <button type="button" class="pl-qa-secondary" data-pta-close>{{ __('Cancel') }}</button>
                <button type="button" class="pta-submit" id="plTodayAddSubmit" disabled>{{ __('Add to today') }}</button>
            </div>
        </div>

        {{-- New task --}}
        <div data-pta-panel="new" hidden>
            <form data-pta-new>
                <div class="pl-qa-form">
                    <input type="text" name="title" class="pl-qa-input pl-qa-title-input" maxlength="255"
                           autocomplete="off" placeholder="{{ __('What needs to be done?') }}">
                    <div class="pl-qa-error" data-pta-error hidden></div>
                    <div class="pl-qa-field">
                        <span class="pl-qa-label">{{ __('Project') }}</span>
                        <select name="project_id" class="pl-qa-input pl-qa-select">
                            <option value="">{{ __('No project') }}</option>
                            @foreach($projectOptions as $projectOption)
                                <option value="{{ $projectOption->id }}">{{ $projectOption->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <span class="pl-qa-label">{{ __('Day zone') }}</span>
                    <div class="pta-zones" data-pta-new-zones>
                        @foreach($dayZones as $zoneRow)
                            <button type="button" class="pta-zone" data-pta-new-zone="{{ $zoneRow['zone']->id }}">
                                <span class="pta-zone-dot" style="background:{{ $zoneRow['zone']->color ?: '#8b5cf6' }}"></span>
                                <span class="pta-zone-name">{{ __($zoneRow['name']) }}</span>
                            </button>
                        @endforeach
                        <button type="button" class="pta-zone is-clear" data-pta-new-zone="">{{ __('No zone') }}</button>
                    </div>
                    <span class="pl-qa-label">{{ __('Exact time (optional)') }}</span>
                    <div class="pl-qa-row">
                        <div class="pl-qa-field">
                            <span class="pl-qa-label">{{ __('Start') }}</span>
                            <input type="time" name="start_time" id="plTodayAddNewStart">
                        </div>
                        <div class="pl-qa-field">
                            <span class="pl-qa-label">{{ __('End') }}</span>
                            <input type="time" name="end_time" id="plTodayAddNewEnd">
                        </div>
                    </div>
                    <p class="pta-hint">{{ __('Pick a zone, exact hours, or leave the time empty.') }}</p>
                    <div class="pl-qa-actions pl-qa-actions-split">
                        <button type="button" class="pl-qa-secondary" data-pta-close>{{ __('Cancel') }}</button>
                        <button type="submit" class="pta-submit">{{ __('Add task') }}</button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Log what I did --}}
        <div data-pta-panel="log" hidden>
            <form data-pta-log>
                <div class="pl-qa-form">
                    <input type="text" name="title" class="pl-qa-input pl-qa-title-input" maxlength="255"
                           autocomplete="off" placeholder="{{ __('What did you do?') }}">
                    <div class="pl-qa-error" data-pta-error hidden></div>
                    <span class="pl-qa-label">{{ __('Start / End') }}</span>
                    <div class="pl-qa-row">
                        <div class="pl-qa-field">
                            <span class="pl-qa-label">{{ __('Start') }}</span>
                            <input type="time" name="start_time" id="plTodayAddLogStart">
                        </div>
                        <div class="pl-qa-field">
                            <span class="pl-qa-label">{{ __('End') }}</span>
                            <input type="time" name="end_time" id="plTodayAddLogEnd">
                        </div>
                    </div>
                    <span class="pl-qa-label">{{ __('Category') }}</span>
                    <select name="goal_class" class="pta-select">
                        <option value="">{{ __('No category') }}</option>
                        <option value="aligned">{{ __('On track') }}</option>
                        <option value="neutral">{{ __('Neutral') }}</option>
                        <option value="leak">{{ __('Off track') }}</option>
                    </select>
                    <div class="pl-qa-row">
                        <div class="pl-qa-field">
                            <span class="pl-qa-label">{{ __('Goal') }}</span>
                            <select name="goal_id" class="pta-select">
                                <option value="">{{ __('No goal') }}</option>
                                @foreach($goalOptions as $goalOption)
                                    <option value="{{ $goalOption->id }}">{{ $goalOption->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pl-qa-field">
                            <span class="pl-qa-label">{{ __('Project') }}</span>
                            <select name="project_id" class="pta-select">
                                <option value="">{{ __('No project') }}</option>
                                @foreach($projectOptions as $projectOption)
                                    <option value="{{ $projectOption->id }}">{{ $projectOption->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="pl-qa-actions pl-qa-actions-split">
                        <button type="button" class="pl-qa-secondary" data-pta-close>{{ __('Cancel') }}</button>
                        <button type="submit" class="pta-submit">{{ __('Save') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* SweetAlert sits below .pl-qa (z-index 1095); keep the confirm on top. */
body.pl-modal-open .swal2-container{z-index:2000!important;}
#plTodayAdd .pl-qa-dialog{max-height:calc(100vh - 90px);overflow:auto;}
#plTodayAdd .pta-nav{display:flex;align-items:center;gap:8px;padding:8px 16px 2px;min-height:36px;}
#plTodayAdd .pta-crumbs{display:flex;align-items:center;gap:4px;flex-wrap:wrap;flex:1;min-width:0;}
#plTodayAdd .pta-crumb{border:1px solid #e2e8f0;background:#fafbfc;color:#475569;border-radius:8px;padding:3px 9px;font-size:11px;font-weight:800;cursor:pointer;font-family:inherit;max-width:22ch;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#plTodayAdd .pta-crumb:hover{background:#f5f3ff;border-color:#c4b5fd;color:#6d28d9;}
#plTodayAdd .pta-crumb.is-current{background:#ede9fe;border-color:#c4b5fd;color:#5b21b6;cursor:default;}
#plTodayAdd .pta-crumb-sep{color:#cbd5e1;font-size:10px;}
#plTodayAdd .pta-selectall{border:1px solid #ddd6fe;background:#fff;color:#6d28d9;border-radius:8px;padding:4px 10px;font-size:10.8px;font-weight:800;cursor:pointer;font-family:inherit;white-space:nowrap;}
#plTodayAdd .pta-selectall:hover{background:#f5f3ff;}
#plTodayAdd .pta-list{max-height:min(40vh,340px);overflow:auto;padding:6px 12px 8px;display:flex;flex-direction:column;gap:4px;}
#plTodayAdd .pta-folder{display:flex;align-items:center;gap:8px;border:1.5px solid #e2e8f0;background:#fafbfc;border-radius:11px;padding:8px 11px;cursor:pointer;font-family:inherit;text-align:start;width:100%;color:#334155;}
#plTodayAdd .pta-folder:hover{background:#f5f3ff;border-color:#c4b5fd;color:#5b21b6;}
#plTodayAdd .pta-folder>i{color:#7c3aed;font-size:13px;}
#plTodayAdd .pta-folder-name{flex:1;min-width:0;font-size:12.5px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#plTodayAdd .pta-folder-count{font-size:10.5px;font-weight:800;color:#64748b;background:#eef2ff;border-radius:999px;padding:1px 8px;font-variant-numeric:tabular-nums;}
#plTodayAdd .pta-task{display:flex;align-items:center;gap:9px;border:1.5px solid transparent;border-radius:11px;padding:8px 10px;background:#fafbfc;cursor:pointer;}
#plTodayAdd .pta-task:hover{background:#f5f3ff;border-color:#ddd6fe;}
#plTodayAdd .pta-task.is-checked{background:linear-gradient(135deg,#faf5ff,#f3edff);border-color:#c4b5fd;}
#plTodayAdd .pta-task-title{flex:1;min-width:0;font-size:12.5px;font-weight:700;color:#1e293b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#plTodayAdd .pta-task-meta{font-size:10.5px;font-weight:700;color:#94a3b8;font-variant-numeric:tabular-nums;}
#plTodayAdd .pta-task-badge{font-size:9.5px;font-weight:800;color:#7c3aed;background:#ede9fe;border-radius:999px;padding:1px 7px;}
#plTodayAdd .pta-note{padding:10px;text-align:center;color:#94a3b8;font-size:12px;font-weight:700;}
#plTodayAdd .pta-picked{display:flex;flex-wrap:wrap;gap:5px;padding:2px 16px 8px;}
#plTodayAdd .pta-picked[hidden]{display:none;}
#plTodayAdd .pta-chip{display:inline-flex;align-items:center;gap:5px;background:#f1f5f9;border:1px solid #e2e8f0;color:#475569;border-radius:999px;padding:2px 8px;font-size:10.5px;font-weight:800;max-width:26ch;}
#plTodayAdd .pta-chip span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#plTodayAdd .pta-chip button{border:0;background:none;color:#94a3b8;cursor:pointer;font-size:11px;padding:0;line-height:1;}
#plTodayAdd .pta-chip button:hover{color:#b91c1c;}
#plTodayAdd .pta-box{padding:4px 16px 12px;border-top:1px solid #f1f5f9;margin-top:2px;}
#plTodayAdd .pta-box .pl-qa-row{display:flex;gap:8px;margin-top:8px;}
#plTodayAdd .pta-box input[type="time"],#plTodayAdd .pta-box input[type="text"]{flex:1;min-width:0;padding:9px 11px;border:1.5px solid #e2e8f0;border-radius:12px;font-size:12.5px;color:#334155;outline:none;background:#fafbfc;min-height:40px;font-family:inherit;}
#plTodayAdd .pta-box input[readonly]{color:#64748b;background:#f1f5f9;}
#plTodayAdd .pta-box input:focus{border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.12);background:#fff;}
#plTodayAdd .pta-hint{margin:6px 0 0;font-size:10.5px;font-weight:700;color:#94a3b8;line-height:1.7;}
#plTodayAdd .pta-select{min-height:42px;border:1.5px solid #e2e8f0;border-radius:12px;padding:9px 12px;font:inherit;font-size:12.5px;color:#334155;background:#fafbfc;width:100%;}
#plTodayAdd .pta-submit{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:linear-gradient(135deg,#7c3aed 0%,#6d28d9 100%);color:#fff;border:none;border-radius:12px;padding:11px 24px;font-size:13px;font-weight:800;cursor:pointer;font-family:inherit;box-shadow:0 6px 18px -6px rgba(124,58,237,.55);transition:all .18s;}
#plTodayAdd .pta-submit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 22px -6px rgba(124,58,237,.65);}
#plTodayAdd .pta-submit:disabled{opacity:.45;cursor:not-allowed;box-shadow:none;transform:none;}
#plTodayAdd .pta-submit.is-loading{opacity:.7;pointer-events:none;}
#plTodayAdd [data-pta-panel]{display:flex;flex-direction:column;min-height:0;}
#plTodayAdd [data-pta-panel][hidden]{display:none;}
#plTodayAdd [data-pta-panel="existing"]{max-height:min(78vh,760px);}
#plTodayAdd .pta-modes{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;background:#f1f5f9;border-radius:12px;padding:4px;margin-top:6px;}
#plTodayAdd .pta-kind{margin-top:8px;}
#plTodayAdd .pta-kind[hidden]{display:none;}
#plTodayAdd .pta-kind .pta-modes{grid-template-columns:repeat(2,1fr);}
#plTodayAdd .pta-kind .pta-hint[hidden]{display:none;}
#plTodayAdd .pta-mode{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:1px solid transparent;background:transparent;border-radius:9px;min-height:34px;font:inherit;font-size:11.5px;font-weight:800;color:#64748b;cursor:pointer;transition:all .16s;}
#plTodayAdd .pta-mode:hover{background:rgba(255,255,255,.6);}
#plTodayAdd .pta-mode.active{background:#fff;color:#5b21b6;border-color:#ddd6fe;box-shadow:0 3px 10px rgba(124,58,237,.12);}
#plTodayAdd .pta-mode.active>i{color:#7c3aed;}
#plTodayAdd [data-pta-mode-panel][hidden]{display:none;}
#plTodayAdd .pta-zones{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;}
#plTodayAdd .pta-zones[hidden]{display:none;}
#plTodayAdd .pta-zone{display:inline-flex;align-items:center;gap:6px;border:1.5px solid #e2e8f0;background:#fafbfc;color:#475569;border-radius:999px;padding:5px 11px;font:inherit;font-size:11.5px;font-weight:800;cursor:pointer;transition:all .16s;}
#plTodayAdd .pta-zone:hover{border-color:#c4b5fd;color:#6d28d9;background:#faf5ff;}
#plTodayAdd .pta-zone.is-active{background:linear-gradient(135deg,#ede9fe,#e0e7ff);border-color:#a78bfa;color:#5b21b6;}
#plTodayAdd .pta-zone.is-clear{border-style:dashed;color:#94a3b8;}
#plTodayAdd .pta-zone-dot{width:8px;height:8px;border-radius:50%;flex:none;box-shadow:0 0 0 2px #fff;}
#plTodayAdd .pta-zone small{font-size:10px;font-weight:700;color:#94a3b8;font-variant-numeric:tabular-nums;}
#plTodayAdd .pta-zone.is-active small{color:#7c3aed;}
html[dir="rtl"] #plTodayAdd .pta-folder>i:last-child{transform:rotate(180deg);}
html[dir="rtl"] #plTodayAdd .pta-crumb-sep{transform:rotate(180deg);display:inline-block;}
html[dir="rtl"] #plTodayAdd .pta-crumb,html[dir="rtl"] #plTodayAdd .pta-task-title,html[dir="rtl"] #plTodayAdd .pta-folder-name{letter-spacing:0;}
@media (max-width:575.98px){
  #plTodayAdd .pta-list{max-height:32vh;}
  #plTodayAdd .pta-box .pl-qa-row{flex-wrap:wrap;}
  #plTodayAdd .pta-box .pl-qa-field{min-width:calc(50% - 4px);}
  #plTodayAdd .pta-mode{font-size:10.5px;padding:0 4px;}
}
</style>
