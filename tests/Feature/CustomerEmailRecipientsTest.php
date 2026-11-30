<?php

namespace Tests\Feature;

use App\Filament\Pages\CustomerEmail;
use App\Models\EmailTemplate;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class CustomerEmailRecipientsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_customers_are_listed_and_emailed(): void
    {
        config()->set('mail.default', 'array');
        $this->actingAs(User::factory()->create([
            'account_type' => 'admin',
            'approval_status' => 'approved',
            'admin_sales_channel' => 'all',
        ]), 'admin');
        Filament::setCurrentPanel('admin');

        $active = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'approved']);
        $suspended = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'suspended']);
        $pending = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'pending']);
        $deleted = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'approved']);
        $deleted->delete();

        $page = Livewire::test(CustomerEmail::class);
        $options = (new ReflectionMethod(CustomerEmail::class, 'customerOptions'))->invoke($page->instance(), 'wholesale');

        $this->assertSame([$active->id], array_keys($options));

        $template = EmailTemplate::create([
            'name' => 'news',
            'subject' => 'News',
            'content' => '<p>Hi {{name}}</p>',
            'status' => 1,
            'sales_channel' => 'wholesale',
        ]);

        // Inactive customers are not valid choices: the form rejects them and nothing is sent.
        $page->fillForm([
            'sales_channel' => 'wholesale',
            'template_id' => (string) $template->id,
            'user_ids' => [(string) $active->id, (string) $suspended->id],
        ])->call('send')->assertHasFormErrors(['user_ids.1']);
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());

        Livewire::test(CustomerEmail::class)->fillForm([
            'sales_channel' => 'wholesale',
            'template_id' => (string) $template->id,
            'user_ids' => [(string) $active->id],
        ])->call('send')->assertHasNoFormErrors();

        $recipients = collect(app('mailer')->getSymfonyTransport()->messages())
            ->flatMap(fn ($message) => array_map(fn ($address) => $address->getAddress(), $message->getOriginalMessage()->getTo()))
            ->all();

        $this->assertSame([$active->email], $recipients);
    }
}
