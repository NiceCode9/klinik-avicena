@extends('layouts.app')

@section('title', 'Ubah Radiologi')
@section('page-title', 'Ubah Radiologi')

@section('content')
    <div class="card">
        <div class="card-body">
            <form method="post" action="{{ route('radiologi.update', $radiologi) }}">
                @csrf
                @method('put')
                @include('master.radiologi._form')
            </form>
        </div>
    </div>
@endsection
