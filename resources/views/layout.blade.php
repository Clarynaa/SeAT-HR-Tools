@extends('web::layouts.grids.12')

@section('title', 'HR Tools · '.ucfirst($section))
@section('page_header', ucfirst($section))

@section('full')
    @if(session('hr_message'))
        <div class="alert alert-success">{{ session('hr_message') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @yield('hr_content')
@endsection
