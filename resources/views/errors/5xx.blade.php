@extends('errors.plain')

@section('title', 'Something went wrong on our side')
@section('code', $exception->getStatusCode())
@section('message', "It's not you. Try again in a moment.")
