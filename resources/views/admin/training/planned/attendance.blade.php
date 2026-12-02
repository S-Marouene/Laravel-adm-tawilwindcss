@extends('admin.layouts.admin')

@section('title', __('training.attendance_admin_title'))

@section('content')
    @include('training.partials._attendance_sheet')
@endsection
