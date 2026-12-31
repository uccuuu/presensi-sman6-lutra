<?php

namespace Tests\Feature\User;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use Database\Seeders\RoleSeeder;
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

    public function test_a_lost_phone_stops_receiving_push_after_the_admin_resets_the_account()
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create()->assignRole('siswa');
        $admin = User::factory()->create()->assignRole('admin');

        foreach (['panel.accounts.reset-devices' => 'delete', 'panel.accounts.reset-password' => 'put'] as $route => $method) {
            $this->actingAs($user)->post(route('push.store'), $this->subscription)->assertNoContent();
            $this->actingAs($admin)->{$method}(route($route, $user))->assertSessionHasNoErrors();
            $this->assertSame(0, $user->pushSubscriptions()->count());
        }
    }

    public function test_only_browser_push_services_are_accepted_as_endpoint()
    {
        $user = User::factory()->create();
        $post = fn (string $endpoint) => $this->actingAs($user)->post(route('push.store'), [...$this->subscription, 'endpoint' => $endpoint]);

        // Alamat lain ditolak supaya server tidak bisa disuruh menghubungi jaringan dalam (SSRF).
        foreach (['http://fcm.googleapis.com/x', 'https://10.0.0.1/push', 'https://localhost/x', 'https://fcm.googleapis.com.jahat.com/x', 'https://fcm.googleapis.com@10.0.0.1/x', 'https://jahatpush.apple.com/x'] as $endpoint) {
            $post($endpoint)->assertSessionHasErrors('endpoint');
        }
        foreach (['https://updates.push.services.mozilla.com/wpush/v2/a', 'https://web.push.apple.com/a', 'https://db5p.notify.windows.com/w/?token=a'] as $endpoint) {
            $post($endpoint)->assertNoContent();
        }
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
