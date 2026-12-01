{{--
    "← Parent page" link at the top of a page opened from another one (the Salary payments
    → Pay list pattern). Always goes to the page's fixed parent, never browser history, so
    it still works after a form was submitted, the page reloaded or opened in a new tab.

    When the user came from that same parent with filters / a page number in the address
    (e.g. ?month=2026-11&page=3), they go back to exactly that view.

    <x-back-link :href="route('creditors.index')" label="Creditors" />
--}}
@props(['href', 'label'])
@php
    $target = $href;
    $previous = url()->previous();
    if ($previous && $previous !== url()->current()
        && strtok($previous, '?') === strtok($href, '?')
        && str_contains($previous, '?')) {
        $target = $previous;
    }
@endphp
<a href="{{ $target }}" {{ $attributes->merge(['class' => 'small no-print d-inline-block']) }}><i class="bx bx-arrow-back"></i> {{ $label }}</a>
