@extends('admin.layout')

@section('title', __('admin.content.shop_edit'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.content.shop_edit')" :lead="__('admin.content.fallback_hint')">
            <x-slot:actions>
                <x-ui.button :href="route('admin.shop.index')" variant="ghost" size="sm">← {{ __('admin.content.back') }}</x-ui.button>
            </x-slot:actions>
        </x-admin.head>

        @include('admin.partials.flash')

        <x-ui.panel as="form" class="ui-admin-form" method="POST" action="{{ route('admin.shop.update', $item) }}">
            @csrf
            @method('PUT')
            @include('admin.partials.bilingual-field', ['name' => 'name', 'label' => __('admin.content.field_name'), 'model' => $item])
            @include('admin.partials.bilingual-field', ['name' => 'description', 'label' => __('admin.content.field_description'), 'model' => $item, 'multiline' => true])
            <div class="ui-admin-form__actions">
                <x-ui.button type="submit">{{ __('admin.content.save') }}</x-ui.button>
            </div>
        </x-ui.panel>
    </div>
@endsection
