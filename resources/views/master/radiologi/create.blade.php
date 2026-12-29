@extends('layouts.app')

@section('title', 'Tambah Radiologi')
@section('page-title', 'Tambah Radiologi')

@section('content')
    <div class="card">
        <div class="card-body">
            <form method="post" action="{{ route('radiologi.store') }}">
                @csrf
                @include('master.radiologi._form')
            </form>
        </div>
    </div>
@endsection
