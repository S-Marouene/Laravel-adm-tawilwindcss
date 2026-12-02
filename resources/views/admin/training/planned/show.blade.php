@extends('admin.layouts.admin')
@section('title', $session->typeLabel())
@section('content')
    @include('admin.training.partials._session_roster')
@endsection
