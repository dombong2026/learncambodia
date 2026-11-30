@props(['course', 'quote' => null, 'localized' => false])
@php($quote ??= \App\Support\CoursePricing::quote($course->pricing))
<span {{ $attributes }}>
    @if($quote['model'] === 'paid')
        @if($quote['offer'])<span>{{ $quote['offer'] }} · </span>@endif
        @if($quote['amount_minor'] < $quote['base_minor'])
            <s>{{ \App\Support\CoursePricing::formatAmount($quote['base_minor'], $quote['currency']) }}</s>
        @endif
        <strong>{{ \App\Support\CoursePricing::formatAmount($quote['amount_minor'], $quote['currency']) }}</strong>
    @elseif($quote['model'] === 'membership')
        @if($localized)
            {{ __('detail.membership_plan', ['plan' => $quote['plan']]) }}
        @else
            <strong>{{ $quote['plan'] }}</strong> membership
        @endif
    @else
        <strong>{{ $localized ? __('detail.free') : 'Free' }}</strong>
    @endif
</span>
