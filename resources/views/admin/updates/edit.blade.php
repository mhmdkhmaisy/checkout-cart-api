@extends('admin.layout')

@section('title', 'Edit Update - Aragon RSPS Admin')

@section('header', 'Edit Update')

@section('content')
    @include('admin.updates.partials.form', ['update' => $update])
@endsection
