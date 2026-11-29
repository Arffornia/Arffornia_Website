@extends('admin.layout')

@section('title', __('admin.content.shop_title'))

@section('content')
    <div class="ui-wrap ui-page ui-admin-page">
        <x-admin.head :title="__('admin.content.shop_title')" :lead="__('admin.content.shop_lead')" />

        @include('admin.partials.flash')

        <x-ui.panel>
            @if ($items->isEmpty())
                <div class="ui-empty">
                    <x-ui.hex as="span"><x-ui.px-icon name="crate" /></x-ui.hex>
                    <p>{{ __('admin.content.shop_empty') }}</p>
                </div>
            @else
                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.content.name') }} · {{ __('admin.content.locale_en') }}</th>
                                <th scope="col">{{ __('admin.content.name') }} · {{ __('admin.content.locale_fr') }}</th>
                                <th scope="col" class="is-actions"><span class="ui-visually-hidden">{{ __('admin.content.actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td>@include('admin.partials.text-cell', ['value' => $item->name])</td>
                                    <td>@include('admin.partials.text-cell', ['value' => $item->name_fr])</td>
                                    <td class="is-actions">@include('admin.partials.edit-link', ['href' => route('admin.shop.edit', $item)])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panel>
    </div>
@endsection
