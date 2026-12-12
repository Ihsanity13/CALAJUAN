@extends('errors.plain')

@php
    // Planned (php artisan down) says 'Service Unavailable'; anything else is our own explanation
    $said = $exception->getMessage();
    $own = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException && $said !== '' && $said !== 'Service Unavailable';
@endphp

@section('title', $own ? 'Calajuan is having a moment' : 'Calajuan is being updated')
@section('code', '503')
@section('message', $own ? $said : "We'll be back in a few minutes. Thanks for waiting.")
