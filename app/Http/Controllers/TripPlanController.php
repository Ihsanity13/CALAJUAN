<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Models\TripPlan;
use App\Services\TripPlanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// SAVED TRIP PLANS (Saved > Plans). The planner page's "Save plan" sends the
// plan's stops (in their final order) and choices here; opening one sends the
// visitor back to the planner, which plans it again for that day.
class TripPlanController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $today = today(Destination::TIMEZONE)->toDateString();

        // Coming up first (soonest first), then the past ones (latest first)
        $plans = $user->tripPlans()
            ->orderByRaw('starts_on < ? asc', [$today])
            ->orderByRaw('case when starts_on >= ? then starts_on end asc', [$today])
            ->orderBy('starts_on', 'desc')
            ->latest('id')
            ->get();

        // Every stop of every plan, in one query
        $places = Destination::approved()
            ->with(['category', 'primaryImage'])
            ->whereIn('id', $plans->pluck('place_ids')->flatten()->unique()->all())
            ->get()
            ->keyBy('id');

        return view('user.saved-plans', [
            'plans' => $plans,
            'places' => $places,
            'counts' => app(\App\Services\SavedPlaces::class)->counts($user) + ['plans' => $plans->count()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->tripPlans()->count() >= TripPlan::MAX_PER_USER) {
            return back()->with('plan_error', 'You have ' . TripPlan::MAX_PER_USER . ' saved plans. Delete one under Saved > Plans to save another.');
        }

        $plan = $user->tripPlans()->create($this->contents($request));

        return redirect()->to(route('planner', $plan->plannerQuery()) . '#plan')
            ->with('success', 'Plan saved. You\'ll find it under Saved > Plans.');
    }

    // Opening a saved plan: the planner, for the saved day (or the next one like it)
    public function show(Request $request, TripPlan $plan): RedirectResponse
    {
        $this->own($request, $plan);

        $redirect = redirect()->to(route('planner', $plan->plannerQuery()) . '#plan');
        if ($plan->isPast()) {
            $redirect->with('plan_notice', 'This plan was for ' . $plan->starts_on->format('l, j M') . ', which has passed, so it\'s planned for ' . $plan->nextDay()->format('l, j M') . '. Change the day if you like, then save the changes.');
        }

        return $redirect;
    }

    // Rename it (name only), or replace what's in it with the plan on screen ("Save changes")
    public function update(Request $request, TripPlan $plan): RedirectResponse
    {
        $this->own($request, $plan);

        if ($request->has('places')) {
            $plan->update($this->contents($request));

            return redirect()->to(route('planner', $plan->plannerQuery()) . '#plan')->with('success', 'Changes saved.');
        }

        $data = $request->validate(['name' => ['nullable', 'string', 'max:80']]);
        $plan->update(['name' => filled($data['name'] ?? null) ? trim($data['name']) : null]);

        return back()->with('success', 'Renamed to "' . $plan->title() . '".');
    }

    public function destroy(Request $request, TripPlan $plan): RedirectResponse
    {
        $this->own($request, $plan);
        $title = $plan->title();
        $plan->delete();

        return redirect()->route('saved.plans')->with('success', 'Deleted "' . $title . '".');
    }

    // Guests' "Log in to save this plan": the login page sends them back here,
    // and this sends them on to the same plan
    public function loginToSave(Request $request): RedirectResponse
    {
        return redirect()->to(route('planner', $request->query()) . '#plan');
    }

    // Other people's plans don't exist, as far as this visitor can tell
    private function own(Request $request, TripPlan $plan): void
    {
        abort_unless($plan->user_id === $request->user()->id, 404);
    }

    // The plan as sent by the planner page's form
    private function contents(Request $request): array
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'places' => ['required', 'array', 'min:1', 'max:' . TripPlanner::MAX_STOPS],
            'places.*' => ['integer', 'distinct', Rule::exists('destinations', 'id')->where('status', Destination::STATUS_APPROVED)],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'length' => ['required', 'integer', Rule::in(array_keys(TripPlanner::LENGTHS))],
            'budget' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'people' => ['required', 'integer', 'min:1', 'max:30'],
            'transport' => ['required', Rule::in(array_keys(TripPlanner::TRANSPORT))],
        ]);

        return array_filter([
            'name' => filled($data['name'] ?? null) ? trim($data['name']) : null,
            'place_ids' => array_map('intval', $data['places']),
            'starts_on' => $data['date'],
            'starts_at' => $data['time'],
            'length_minutes' => (int) $data['length'],
            'budget' => isset($data['budget']) ? (int) $data['budget'] : null,
            'people' => (int) $data['people'],
            'transport' => $data['transport'],
        ], fn ($value, $key) => $key !== 'name' || $request->has('name'), ARRAY_FILTER_USE_BOTH);
    }
}
