{{-- The plan as hidden fields, for saving it (TripPlanController). Expects $fields. --}}
@foreach ($fields['places'] as $placeId)
    <input type="hidden" name="places[]" value="{{ $placeId }}">
@endforeach
@foreach (['date', 'time', 'length', 'budget', 'people', 'transport'] as $key)
    @if ($fields[$key] !== null)
        <input type="hidden" name="{{ $key }}" value="{{ $fields[$key] }}">
    @endif
@endforeach
