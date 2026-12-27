@extends('admin::layouts.app')

@section('content')
    @include('ecommerce::partials.header')

    @php
        $money = fn (?int $cents) => \Modules\Ecommerce\Support\Money::toDecimal($cents);
        $value = $coupon->value === null ? '' : ($coupon->type === 'percent' ? $coupon->value : $money($coupon->value));
    @endphp

    <x-ui.card class="p-5">
        <form method="POST" action="{{ $coupon->exists ? route('admin.ecommerce.coupons.update', $coupon) : route('admin.ecommerce.coupons.store') }}" class="space-y-5">
            @csrf
            @if ($coupon->exists)
                @method('PUT')
            @endif

            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input name="code" :label="__('ecommerce.fields.code')" :value="$coupon->code" />

                <x-ui.select name="type" :label="__('ecommerce.fields.type')">
                    @foreach (['percent', 'fixed'] as $type)
                        <option value="{{ $type }}" @selected(old('type', $coupon->type) === $type)>{{ __('ecommerce.coupon_type.'.$type) }}</option>
                    @endforeach
                </x-ui.select>

                <x-ui.input name="value" :label="__('ecommerce.fields.value')" :value="$value" inputmode="decimal" />
                <x-ui.input name="min_subtotal" :label="__('ecommerce.fields.min_subtotal')" :value="$coupon->min_subtotal ? $money($coupon->min_subtotal) : ''" inputmode="decimal" />
                <x-ui.input name="max_discount" :label="__('ecommerce.fields.max_discount')" :value="$money($coupon->max_discount)" inputmode="decimal" />
                <x-ui.input name="usage_limit" type="number" min="1" :label="__('ecommerce.fields.usage_limit')" :value="$coupon->usage_limit" />
                <x-ui.input name="per_user_limit" type="number" min="1" :label="__('ecommerce.fields.per_user_limit')" :value="$coupon->per_user_limit" />
                <x-ui.input name="starts_at" type="datetime-local" :label="__('ecommerce.fields.starts_at')" :value="$coupon->starts_at?->format('Y-m-d\TH:i')" />
                <x-ui.input name="expires_at" type="datetime-local" :label="__('ecommerce.fields.expires_at')" :value="$coupon->expires_at?->format('Y-m-d\TH:i')" />
            </div>

            <x-ui.checkbox name="is_active" :label="__('ecommerce.fields.active')" :checked="session()->hasOldInput() ? (bool) old('is_active') : $coupon->is_active" :use-old="false" />

            <div class="flex justify-end gap-3">
                <x-ui.button variant="outline" :href="route('admin.ecommerce.coupons.index')">{{ __('ecommerce.actions.back') }}</x-ui.button>
                <x-ui.button type="submit">{{ __('ecommerce.actions.save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endsection
