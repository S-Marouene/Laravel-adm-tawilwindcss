@extends('formateur.layouts.app')

@section('title', __('training.results_page_title'))

@section('content')
    @include('training.partials._results_sheet', [
        'backLabel' => __('training.attendance_back_to_sheet'),
    ])
@endsection
