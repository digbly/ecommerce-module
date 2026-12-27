@extends('admin::layouts.app')

@section('content')
    @include('ecommerce::partials.header')

    <x-ui.card class="p-5">
        <form method="POST" action="{{ route('admin.ecommerce.settings.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <x-ui.input name="ecommerce_unpaid_expiry_hours" type="number" min="25" :label="__('ecommerce.settings.expiry_hours')" :value="$expiryHours" />

            <div class="flex justify-end">
                <x-ui.button type="submit">{{ __('ecommerce.actions.save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endsection
