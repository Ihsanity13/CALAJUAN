<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// JUNK INPUT: whatever someone types into the address bar, every page and API address
// answers with a page or a clear refusal (4xx), never a server error.
class BadInputTest extends TestCase
{
    use RefreshDatabase;

    private const IDS = ['abc', '0', '-1', '99999999999999999999999', '1.5', '%00'];

    private const QUERIES = [
        'q' => ['%00', 'a%FF'], 'q[]' => ['x'], 'sort' => ['zzz'], 'sort[]' => ['name'],
        'category' => ['abc', '99999999999999999999999'], 'category[]' => ['abc'], 'category[][]' => ['1'],
        'categories[]' => ['abc', '99999999999999999999999'], 'interests[]' => ['abc', '99999999999999999999999'],
        'interests' => ['abc'], 'interests[][]' => ['1'], 'types[]' => ['abc', '99999999999999999999999'], 'type[]' => ['x'],
        'price[]' => ['abc', '99999999999999999999999'], 'price[][]' => ['1'], 'price' => ['abc'], 'rating' => ['abc'], 'rating[]' => ['1'],
        'page' => ['abc', '-5', '99999999999999999999999'], 'page[]' => ['1'], 'per_page' => ['-1', 'abc'], 'per_page[]' => ['1'],
        'show[]' => ['x'], 'list' => ['zzz'], 'list[]' => ['want'], 'lat' => ['abc', '999'], 'lat[]' => ['1'],
        'places[]' => ['abc', '99999999999999999999999'], 'places' => ['1'], 'places[][]' => ['1'], 'date' => ['abc', '9999-99-99'], 'date[]' => ['x'],
        'time' => ['99:99'], 'length' => ['abc'], 'budget' => ['abc', '99999999999999999999999'], 'people' => ['-1', 'abc'],
        'transport' => ['zzz'], 'email[]' => ['x'], 'plan' => ['abc', '99999999999999999999999'], 'plan[]' => ['1'], 'open' => ['abc'], 'mode[]' => ['car'],
    ];

    public function test_no_get_address_breaks_on_junk(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['app.debug' => false]);   // the real error pages, not the (slow) debug one
        Http::fake(['*' => Http::response([], 500)]);   // weather and directions: never the real services
        $users = [
            'user' => User::factory()->create(),
            'owner' => User::factory()->create(['role' => 'owner']),
            'admin' => User::factory()->create(['role' => 'admin']),
        ];
        $broken = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods()) || preg_match('#^(_|storage|up$|sanctum)|fallback#', $uri)) {
                continue;
            }

            // Ask as someone who may open it
            $middleware = implode(' ', $route->gatherMiddleware());
            $role = preg_match('/role:(\w+)/', $middleware, $match) ? $match[1] : 'user';
            $user = preg_match('/(^| )guest/', $middleware) ? null : $users[$role];

            foreach ($this->addresses($uri) as $address) {
                $this->app['auth']->forgetGuards();
                if ($user) {
                    $this->actingAs($user, str_starts_with($uri, 'api') ? 'sanctum' : 'web');
                }

                // A failed query spoils PostgreSQL's whole transaction, and a test runs in one:
                // give each address its own, so one bad address doesn't fail all the next ones
                DB::beginTransaction();
                $response = $this->get('/' . ltrim($address, '/'));
                DB::rollBack();

                if ($response->status() >= 500) {
                    $why = $response->exception ? preg_replace('/\s+/', ' ', mb_substr($response->exception->getMessage(), 0, 110)) : '';
                    $broken[] = "/$address  $why";
                }
            }
        }

        $this->assertSame([], $broken, count($broken) . " addresses broke:\n" . implode("\n", $broken));
    }

    /** @return list<string> */
    private function addresses(string $uri): array
    {
        if (str_contains($uri, '{')) {
            return array_map(fn (string $id) => preg_replace('/\{[^}]+\}/', $id, $uri), self::IDS);
        }

        $addresses = [];
        foreach (self::QUERIES as $name => $values) {
            foreach ($values as $value) {
                $addresses[] = "$uri?$name=$value";
            }
        }

        return $addresses;
    }
}
