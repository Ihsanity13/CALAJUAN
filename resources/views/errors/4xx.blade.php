@extends('errors.page')

@section('title', "That didn't work")
@section('code', $exception->getStatusCode())
@section('message', 'Something about this request was off. Go back and try again.')
