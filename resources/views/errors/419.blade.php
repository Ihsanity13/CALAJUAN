@extends('errors.page')

@section('title', 'This page was open too long')
@section('code', '419')
@section('message', "For your safety, forms stop working after a while. Go back, reload the page, and send it again. What you typed may need to be filled in again.")

@section('actions')
    <a class="btn btn-gold" href="{{ url()->previous() }}">Go back</a>
@endsection
