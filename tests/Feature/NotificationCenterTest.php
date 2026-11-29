<?php

use App\Notifications\PushAlert;

test('alerts land in the notification centre and can be read', function () {
    $user = createAdminUser();
    $user->notify(new PushAlert('Reward approved! 🎉', 'Enjoy: Movie night', '/rewards'));
    $user->notify(new PushAlert('Hi', 'There', '/dashboard'));

    $res = $this->actingAs($user)->getJson('/notifications')->assertOk()->assertJsonPath('unread', 2)->assertJsonCount(2, 'items');
    $id = $res->json('items.0.id');

    $this->actingAs($user)->postJson("/notifications/$id/read")->assertNoContent();
    $this->actingAs($user)->getJson('/notifications')->assertJsonPath('unread', 1);
    $this->actingAs($user)->postJson('/notifications/read')->assertNoContent();
    $this->actingAs($user)->getJson('/notifications')->assertJsonPath('unread', 0);
});

test('nobody can read or see another person\'s notifications', function () {
    $user = createAdminUser();
    $other = createAdminUser();
    $other->notify(new PushAlert('Private', 'body'));
    $id = $other->notifications()->first()->id;

    $this->actingAs($user)->getJson('/notifications')->assertJsonPath('unread', 0)->assertJsonCount(0, 'items');
    $this->actingAs($user)->postJson("/notifications/$id/read")->assertNoContent();
    expect($other->unreadNotifications()->count())->toBe(1);
});
