<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

// THE SITE'S OWN "ARE YOU SURE?" DIALOG (public/js/forms.js) instead of the browser's confirm() box.
class ConfirmDialogTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_has_the_dialog_and_the_forms_script(): void
    {
        $this->get(route('home'))
            ->assertSee('data-confirm-dialog', false)
            ->assertSee('js/forms.js', false);
    }

    public function test_no_view_uses_the_browsers_confirm_box_any_more(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $this->assertStringNotContainsString('confirm(', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_delete_forms_ask_with_a_title_a_message_and_a_named_button(): void
    {
        $visitor = User::factory()->create();
        $place = Destination::factory()->create(['name' => 'Tom & Jerry\'s "Grill"']);
        Review::create(['user_id' => $visitor->id, 'destination_id' => $place->id, 'rating' => 4]);

        $this->actingAs($visitor)
            ->get(route('destinations.show', $place))
            ->assertSee('data-confirm-title="Delete your review?"', false)
            ->assertSee('data-confirm-button="Delete review"', false);

        // Names are escaped into the attributes, quotes and all
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.destinations.index'))
            ->assertSee('data-confirm-title="Delete &ldquo;Tom &amp; Jerry&#039;s &quot;Grill&quot;&rdquo;?"', false)
            ->assertSee('data-confirm-button="Delete place"', false);
    }

    public function test_deleting_an_account_asks_first(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('account.edit'))
            ->assertSee('data-confirm-title="Delete your account?"', false);
    }

    public function test_the_saved_message_can_be_closed(): void
    {
        $this->actingAs(User::factory()->create())
            ->withSession(['success' => 'Saved.'])
            ->get(route('home'))
            ->assertSee('Saved.')
            ->assertSee('data-flash-close', false)
            ->assertSee('js/flash.js', false);
    }
}
