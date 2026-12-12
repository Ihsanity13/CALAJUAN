@extends('errors.page')

@php
    // Our own explanations are shown; Laravel's technical ones (405...) aren't
    $said = in_array($exception->getStatusCode(), [409, 410, 422], true) ? $exception->getMessage() : '';
@endphp

@section('title', "That didn't work")
@section('code', $exception->getStatusCode())
@section('message', $said ?: 'Something about this request was off. Go back and try again.')
