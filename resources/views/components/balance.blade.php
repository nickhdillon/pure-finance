@props(['amount' => 0, 'debt' => false])

<span {{ $attributes->class(['text-red-600 dark:text-red-400' => $debt && $amount > 0]) }}>
	${{ Number::format($amount ?? 0, 2) }}
</span>
