@extends('layouts.app')

@section('title', __('Today timeline lab'))

@push('styles')
<style>
    .pl-lab { max-width: 880px; margin: 0 auto; padding: 18px 16px 60px; }
    .pl-lab-note {
        display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
        margin-bottom: 14px; padding: 8px 12px;
        border: 1px solid #ececf1; border-radius: 10px;
        background: #fafafb; color: #5c6270;
        font-size: 12.5px; font-weight: 500;
    }
    .pl-lab-note a { color: #4f5bd5; text-decoration: underline; }
</style>
@endpush

@section('content')
<div class="pl-lab">
    <div class="pl-lab-note">
        <span>{{ __('Today timeline lab') }}</span>
        <span>·</span>
        <span dir="ltr">{{ $date->toDateString() }}</span>
        <span>·</span>
        <a href="{{ route('planner.today.lab', ['date' => $date->toDateString(), 'vue' => '0']) }}">vue=0</a>
        <a href="{{ route('planner.today.lab', ['date' => $date->toDateString()]) }}">vue=1</a>
    </div>

    @include('planner.today._section', ['date' => $date])
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/planner-today.js') }}?v={{ filemtime(public_path('assets/js/planner-today.js')) }}" defer></script>
<script src="{{ asset('assets/js/planner-today-add.js') }}?v={{ filemtime(public_path('assets/js/planner-today-add.js')) }}" defer></script>
<script src="{{ asset('assets/js/plans-add-sheet.js') }}" defer></script>
@endpush
