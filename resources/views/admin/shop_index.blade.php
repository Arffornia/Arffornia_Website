@extends('admin.layout')

@section('extraHead')
    @include('admin.partials.content-head')
@endsection

@section('content')
    <main class="standart-page ac-page">
        <div class="ac-header">
            <h1>{{ __('admin.content.shop_title') }}</h1>
        </div>
        <table class="ac-table">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin.content.locale_en') }}</th>
                    <th scope="col">{{ __('admin.content.locale_fr') }}</th>
                    <th scope="col"><span class="visually-hidden">{{ __('admin.content.edit') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td>{{ $item->name ?: '—' }}</td>
                        <td>{{ $item->name_fr ?: '—' }}</td>
                        <td><a href="{{ route('admin.shop.edit', $item) }}">{{ __('admin.content.edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3">{{ __('admin.content.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </main>
@endsection
