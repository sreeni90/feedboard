@props(['status'])
@php($status = $status instanceof \App\Enums\PostStatus ? $status : \App\Enums\PostStatus::from($status))
<span {{ $attributes->merge(['class' => 'inline-block rounded-full px-2 py-0.5 text-xs font-semibold '.match ($status) {
    \App\Enums\PostStatus::Open => 'bg-zinc-100 text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100',
    \App\Enums\PostStatus::Planned => 'bg-sky-100 text-sky-900 dark:bg-sky-900 dark:text-sky-100',
    \App\Enums\PostStatus::InProgress => 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100',
    \App\Enums\PostStatus::Shipped => 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900 dark:text-emerald-100',
    \App\Enums\PostStatus::Declined => 'bg-red-100 text-red-900 dark:bg-red-900 dark:text-red-100',
}]) }}>{{ $status->label() }}</span>
