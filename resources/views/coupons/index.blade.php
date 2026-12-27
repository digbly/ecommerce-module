@extends('admin::layouts.app')

@section('content')
    @include('ecommerce::partials.header', ['createUrl' => $abilities['create'] ? route('admin.ecommerce.coupons.create') : null])

    <x-ui.card class="overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-200/80 bg-slate-50/70 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:border-white/10 dark:bg-slate-900/40 dark:text-slate-400">
                    <tr>
                        <th class="px-6 py-3">{{ __('ecommerce.fields.code') }}</th>
                        <th class="px-6 py-3">{{ __('ecommerce.fields.discount') }}</th>
                        <th class="px-6 py-3">{{ __('ecommerce.fields.used') }}</th>
                        <th class="px-6 py-3">{{ __('ecommerce.fields.expires_at') }}</th>
                        <th class="px-6 py-3">{{ __('ecommerce.fields.active') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                    @forelse ($coupons as $coupon)
                        <tr>
                            <td class="px-6 py-4 font-medium text-slate-900 dark:text-white">{{ $coupon->code }}</td>
                            <td class="px-6 py-4">{{ $coupon->type === 'percent' ? $coupon->value.'%' : \Modules\Ecommerce\Support\Money::format($coupon->value) }}</td>
                            <td class="px-6 py-4">{{ $coupon->used_count }} / {{ $coupon->usage_limit ?? '∞' }}</td>
                            <td class="px-6 py-4">{{ $coupon->expires_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="px-6 py-4">
                                <x-ui.badge :variant="$coupon->is_active ? 'emerald' : 'slate'" size="sm">
                                    {{ __('ecommerce.'.($coupon->is_active ? 'yes' : 'no')) }}
                                </x-ui.badge>
                            </td>
                            <td class="px-6 py-4">
                                @include('ecommerce::partials.row-actions', [
                                    'editUrl' => $abilities['update'] ? route('admin.ecommerce.coupons.edit', $coupon) : null,
                                    'deleteUrl' => $abilities['delete'] ? route('admin.ecommerce.coupons.destroy', $coupon) : null,
                                ])
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-14 text-center text-sm text-slate-500">{{ __('ecommerce.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-ui.pagination :paginator="$coupons" />
    </x-ui.card>
@endsection
