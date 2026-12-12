<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\FormRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// The simple checks: a name of only numbers, a phone with three digits...
class FormRulesTest extends TestCase
{
    use RefreshDatabase;

    public static function values(): array
    {
        $cases = [
            'person' => [
                ['Maria Reyes', 'José Peña', "Ana-Liza D'Cruz", 'Juan Dela Cruz Jr.', 'Ng'],
                ['12345', 'Juan123', 'J', '...', '<b>Ana</b>', '😀😀'],
            ],
            'words' => [['7-Eleven', 'Café', 'Brgy. 5, Calauan', "Two\nlines"], ['12345', '---', '!!!']],
            'phone' => [
                ['0917 123 4567', '+63 917 123 4567', '(049) 501-1234', '501 1234'],
                ['123', '-------', 'call me', '1234567890123456'],
            ],
            'email' => [['maria@gmail.com', 'a.b@uplb.edu.ph'], ['maria@gmail']],
            'registrationNumber' => [['DTI-12345', '2026/0001'], ['none', '1', '12_34']],
            'newPassword' => [['mango1234', 'password'], ['12345678', '--------']],
        ];

        $all = [];
        foreach ($cases as $rule => [$fine, $wrong]) {
            foreach ($fine as $value) {
                $all["{$rule}: {$value}"] = [$rule, $value, true];
            }
            foreach ($wrong as $value) {
                $all["{$rule}: not {$value}"] = [$rule, $value, false];
            }
        }

        return $all;
    }

    #[DataProvider('values')]
    public function test_the_rule(string $rule, string $value, bool $fine): void
    {
        $this->assertSame($fine, Validator::make(['x' => $value], ['x' => FormRules::$rule()])->passes());
    }

    public function test_signing_up_with_a_number_as_name_is_refused_on_the_website_and_the_app(): void
    {
        $form = ['name' => '12345', 'email' => 'maria@gmail', 'password' => '12345678', 'password_confirmation' => '12345678'];

        $this->from('/register')->post('/register', $form)->assertRedirect('/register')->assertSessionHasErrors([
            'name' => FormRules::PERSON_MESSAGE, 'email' => FormRules::EMAIL_MESSAGE, 'password' => FormRules::PASSWORD_MESSAGE,
        ]);
        $this->postJson('/api/v1/auth/register', $form)->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
        $this->assertSame(0, User::count());
    }

    public function test_the_browser_gets_the_same_check(): void
    {
        $this->get('/register')
            ->assertSee('pattern="' . e(FormRules::PERSON_PATTERN) . '"', false)
            ->assertSee(FormRules::PERSON_MESSAGE);
    }

    public function test_changing_the_name_to_a_number_is_refused(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => 'Maria Reyes']);

        $this->actingAs($user)->put('/account', ['name' => '12345', 'email' => $user->email])->assertSessionHasErrors('name');
        $this->assertSame('Maria Reyes', $user->fresh()->name);
    }

    public function test_an_old_password_of_only_numbers_still_logs_in(): void
    {
        $user = User::factory()->create(['password' => '12345678']);

        $this->post('/login', ['email' => $user->email, 'password' => '12345678'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_place_types_and_interests_need_words(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post('/admin/categories', ['name' => '12345'])->assertSessionHasErrors('name');
        $this->post('/admin/interests', ['name' => '12345', 'color' => 'green'])->assertSessionHasErrors('name');
        $this->post('/admin/destinations', ['name' => '12345', 'phone' => '123', 'description' => '1'])
            ->assertSessionHasErrors(['name', 'phone', 'description']);
    }
}
