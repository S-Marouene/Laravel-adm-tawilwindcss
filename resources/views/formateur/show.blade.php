@extends('formateur.layouts.app')

@section('title', __('training.attendance_sheet_title'))

@section('content')
    @include('training.partials._attendance_sheet')
@endsection
