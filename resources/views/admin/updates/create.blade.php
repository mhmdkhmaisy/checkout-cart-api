@extends('admin.layout')

@section('title', 'Create Update - Aragon RSPS Admin')

@section('header', 'Create New Update')

@section('content')
    @include('admin.updates.partials.form', ['update' => null])
@endsection
