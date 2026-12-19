<?php

namespace Tests\Feature\User;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class PushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private array $subscription = [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
        'keys' => ['p256dh' => 'BPublicKey', 'auth' => 'authToken'],
        'contentEncoding' => 'aes128gcm',
    ];

    public function test_a_device_subscribes_and_moves_to_the_last_user()
    {
        [$first, $second] = User::factory()->count(2)->create()->all();

        $this->actingAs($first)->post(route('push.store'), $this->subscription)->assertNoContent();
        $this->actingAs($second)->post(route('push.store'), $this->subscription)->assertNoContent();

        $this->assertSame(0, $first->pushSubscriptions()->count());
        $this->assertSame(1, $second->pushSubscriptions()->count());

        $this->actingAs($second)->delete(route('push.destroy'), ['endpoint' => $this->subscription['endpoint']])->assertNoContent();
        $this->assertSame(0, $second->pushSubscriptions()->count());
    }

    public function test_only_https_endpoints_are_accepted()
    {
        $this->actingAs(User::factory()->create())
            ->post(route('push.store'), [...$this->subscription, 'endpoint' => 'http://10.0.0.1/push'])
            ->assertSessionHasErrors('endpoint');
    }

    public function test_push_channel_is_used_only_with_vapid_keys()
    {
        $author = User::factory()->create();
        $announcement = new Announcement(['target_type' => 'semua', 'title' => 'Libur', 'body' => 'Senin libur']);
        $announcement->author()->associate($author)->save();
        $notification = new NewAnnouncement($announcement);

        config(['webpush.vapid.public_key' => null]);
        $this->assertSame(['database'], $notification->via($author));

        config(['webpush.vapid.public_key' => 'key']);
        $this->assertSame(['database', WebPushChannel::class], $notification->via($author));
        $this->assertSame('Libur', $notification->toWebPush($author)->toArray()['title']);
    }
}
