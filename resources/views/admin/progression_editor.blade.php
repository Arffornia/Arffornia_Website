@extends('admin.layout')

@section('title', __('progression_editor.title'))

@section('extraHead')
    @vite(['resources/js/progression-editor.ts'])
    <link rel="stylesheet" href="{{ asset('css/pages/progression-editor.css') }}">
@endsection

@section('content')
    <div id="progression-editor" class="pe" aria-label="{{ __('progression_editor.title') }}">
        <p class="pe-hint">{{ __('progression_editor.loading') }}</p>
    </div>
    <script>
        window.ArfforniaEditor = @json($config);
    </script>
@endsection
