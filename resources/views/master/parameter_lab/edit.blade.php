@extends('layouts.app')

@section('title', 'Ubah Parameter Lab')
@section('page-title', 'Ubah Parameter Lab')

@section('content')
    <div class="card">
        <div class="card-body">
            <form method="post" action="{{ route('parameter-lab.update', $parameterLab) }}">
                @csrf
                @method('put')
                @include('master.parameter_lab._form')
            </form>
        </div>
    </div>
@endsection
