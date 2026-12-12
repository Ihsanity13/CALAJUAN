<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Services\TripOptions;
use App\Services\TripPlanner;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// THE TRIP PLANNER PAGE (/plan): the form, and the plan under it once sent.
// The form is sent with GET, so a plan is a link: it can be bookmarked, shared,
// or opened again later. The "Swap" and "Skip" buttons are links too.
class PlannerController extends Controller
{
    public function show(Request $request, TripPlanner $planner): View
    {
        $now = now(Destination::TIMEZONE);
        $input = $this->clean($request);
        $sent = $request->has('mode');

        // Starting values: a meal then coffee, from the next half hour, for 2 hours.
        // Late at night or before 8 AM, from 9 AM instead (today or tomorrow).
        $start = $now->copy()->addMinutes(30 - $now->minute % 30)->second(0);
        if ($start->hour < 8) {
            $start->setTime(9, 0);
        } elseif ($start->hour >= 21) {
            $start->addDay()->setTime(9, 0);
        }
        $form = array_replace([
            'mode' => 'build',
            'date' => $start->toDateString(),
            'time' => $start->format('H:i'),
            'length' => 120,
            'budget' => '',
            'people' => 1,
            'transport' => 'tricycle',
            'stops' => ['meal', 'cafe'],
            'places' => [],
            'keep_order' => false,
            'from_here' => false,
            'lat' => null,
            'lng' => null,
        ], $sent ? $input : array_filter($input, fn ($value) => $value !== null && $value !== []));

        // From a place's "Plan a trip with this place": start with that place chosen
        if (! $sent && $form['places'] !== []) {
            $form['mode'] = 'pick';
        }

        $plan = null;
        if ($sent) {
            $validator = Validator::make($input, $this->rules($now), $this->messages());
            if ($validator->fails()) {
                // Shown next to the fields, without a redirect (this page is a GET)
                view()->share('errors', (new ViewErrorBag)->put('default', $validator->errors()));
            } else {
                // Real roads from TomTom (one request a plan), up to 20 plans a minute per
                // visitor like the place page's directions; after that, estimated rides
                $roads = RateLimiter::attempt('plan-roads:' . $request->ip(), 20, fn () => true);
                $plan = $planner->plan($this->options($validator->validated()), $request->user(), $roads);
            }
        }

        // Opened from Saved > Plans: "Save changes" updates that plan
        $user = $request->user();
        $savedPlan = $user?->role === 'user' && is_numeric($request->query('plan'))
            ? $user->tripPlans()->find((int) $request->query('plan'))
            : null;

        return view('planner.show', [
            'savedPlan' => $savedPlan,
            'form' => $form,
            'sent' => $sent,
            'plan' => $plan,
            'choosable' => TripPlanner::choosablePlaces(),
        ]);
    }

    // The query string, tidied: "₱1,500" => 1500, empty stop rows dropped
    private function clean(Request $request): array
    {
        $list = fn (string $key) => array_values(array_filter((array) $request->query($key, []), fn ($v) => is_scalar($v) && $v !== ''));
        // One value each: ?date[]=x (a list where one value belongs) counts as not sent
        $one = fn (string $key) => is_scalar($value = $request->query($key)) ? $value : null;
        $budget = $one('budget');

        return [
            'mode' => $one('mode'),
            'date' => $one('date'),
            'time' => $one('time'),
            'length' => $one('length'),
            'budget' => is_string($budget) ? (preg_replace('/[₱,\s]/u', '', $budget) ?: null) : null,
            'people' => $one('people'),
            'transport' => $one('transport'),
            'stops' => $list('stops'),
            'places' => array_map('intval', $list('places')),
            'keep_order' => $request->boolean('keep_order'),
            'from_here' => $request->boolean('from_here'),
            'lat' => $one('lat') ?: null,
            'lng' => $one('lng') ?: null,
        ];
    }

    private function rules(CarbonInterface $now): array
    {
        return [
            'mode' => ['required', Rule::in(['build', 'pick'])],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $now->toDateString(), 'before_or_equal:' . $now->copy()->addDays(90)->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'length' => ['required', 'integer', Rule::in(array_keys(TripPlanner::LENGTHS))],
            'budget' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'people' => ['required', 'integer', 'min:1', 'max:30'],
            'transport' => ['required', Rule::in(array_keys(TripPlanner::TRANSPORT))],
            'stops' => ['exclude_unless:mode,build', 'required', 'array', 'max:' . TripPlanner::MAX_STOPS],
            'stops.*' => ['exclude_unless:mode,build', Rule::in(array_keys(TripPlanner::KINDS))],
            'places' => ['exclude_unless:mode,pick', 'required', 'array', 'max:' . TripPlanner::MAX_STOPS],
            'places.*' => ['exclude_unless:mode,pick', 'integer', 'distinct', Rule::exists('destinations', 'id')->where('status', Destination::STATUS_APPROVED)],
            'keep_order' => ['boolean'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ];
    }

    private function messages(): array
    {
        return [
            'date.after_or_equal' => 'Pick today or a later day.',
            'date.before_or_equal' => 'Plan up to 3 months ahead.',
            'date.*' => 'Pick a day.',
            'time.*' => 'Enter a start time, like 10:00 AM.',
            'budget.integer' => 'Enter a whole peso amount, like 1000.',
            'budget.*' => 'Enter a peso amount up to ₱1,000,000.',
            'people.*' => 'Enter how many are going, from 1 to 30.',
            'stops.required' => 'Add at least one stop.',
            'stops.max' => 'Plan up to ' . TripPlanner::MAX_STOPS . ' stops.',
            'stops.*' => 'Choose a kind of stop.',
            'places.required' => 'Add at least one place.',
            'places.max' => 'Plan up to ' . TripPlanner::MAX_STOPS . ' places.',
            'places.*.distinct' => 'Each place can be in the plan once.',
            'places.*' => 'One of the places isn\'t available. Choose another.',
            'lat.*' => 'Your location didn\'t come through. Try again, or untick "Start from where I am".',
            'lng.*' => 'Your location didn\'t come through. Try again, or untick "Start from where I am".',
        ];
    }

    private function options(array $data): TripOptions
    {
        return new TripOptions(
            mode: $data['mode'],
            start: CarbonImmutable::createFromFormat('Y-m-d H:i', $data['date'] . ' ' . $data['time'], Destination::TIMEZONE)->second(0),
            minutes: (int) $data['length'],
            budget: isset($data['budget']) ? (int) $data['budget'] : null,
            people: (int) $data['people'],
            transport: $data['transport'],
            lat: isset($data['lat']) ? (float) $data['lat'] : null,
            lng: isset($data['lng']) ? (float) $data['lng'] : null,
            kinds: $data['stops'] ?? [],
            placeIds: array_map('intval', $data['places'] ?? []),
            keepOrder: (bool) ($data['keep_order'] ?? false),
        );
    }
}
