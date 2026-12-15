@extends('layouts.app')

@section('title', 'Tambah Parameter Lab')
@section('page-title', 'Tambah Parameter Lab')

@section('content')
    <div class="card">
        <div class="card-body">
            <form method="post" action="{{ route('parameter-lab.store') }}">
                @csrf
                @include('master.parameter_lab._form')
            </form>
        </div>
    </div>
@endsection
