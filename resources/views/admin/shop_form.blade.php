@extends('admin.layout')

@section('extraHead')
    @include('admin.partials.content-head')
@endsection

@section('content')
    <main class="standart-page ac-page">
        <div class="ac-header">
            <h1>{{ __('admin.content.shop_edit') }}</h1>
            <a href="{{ route('admin.shop.index') }}">{{ __('admin.content.back') }}</a>
        </div>
        @if (session('status'))
            <p class="ac-status" role="status">{{ session('status') }}</p>
        @endif
        <p class="ac-hint">{{ __('admin.content.fallback_hint') }}</p>
        <form class="ac-form" method="POST" action="{{ route('admin.shop.update', $item) }}">
            @csrf
            @method('PUT')
            @include('admin.partials.bilingual-field', ['name' => 'name', 'label' => __('admin.content.field_name'), 'model' => $item])
            @include('admin.partials.bilingual-field', ['name' => 'description', 'label' => __('admin.content.field_description'), 'model' => $item, 'multiline' => true])
            <button class="ac-button" type="submit">{{ __('admin.content.save') }}</button>
        </form>
    </main>
@endsection
