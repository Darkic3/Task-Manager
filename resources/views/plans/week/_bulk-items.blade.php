{{-- Rendered for bulk allocation: one card per task, same order as ticked. --}}
@foreach($items as $item)
    @include('plans.week._item', ['item' => $item])
@endforeach
