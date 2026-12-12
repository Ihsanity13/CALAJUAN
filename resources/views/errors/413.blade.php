{{-- Refused before the site even starts (no login or session yet), so it's the plain page --}}
@extends('errors.plain')

@section('title', 'Those files are too big')
@section('code', '413')
@section('message', 'They add up to more than we can take at once. Go back and send fewer photos, or smaller ones.')
