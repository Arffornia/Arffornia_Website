{{-- Error pages with the full site chrome (4xx). Server errors use errors/minimal instead. --}}
@extends('layout')

@section('title', __("errors.$key.title"))

@section('extraHead')
    <link rel="stylesheet" href="{{ asset('css/pages/errors.css') }}">
@endsection

@section('content')
    @include('errors.card')
@endsection
