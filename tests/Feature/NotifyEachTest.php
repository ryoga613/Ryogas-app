<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\MemberJoinRequested;
use App\Support\NotifyEach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class NotifyEachTest extends TestCase
{
    use RefreshDatabase;

    // 送れた人数を返す
    public function test_returns_number_of_users_notified(): void
    {
        Notification::fake();
        $users = User::factory()->count(2)->active()->create();

        $sent = NotifyEach::send(fn () => $users, new MemberJoinRequested(User::factory()->pending()->create()));

        $this->assertSame(2, $sent);
    }

    // 宛先を探すところでエラーが出ても、500 にせず、ログに残して 0 を返す
    public function test_error_while_finding_recipients_is_reported_not_thrown(): void
    {
        Exceptions::fake();
        $member = User::factory()->pending()->create();

        $sent = NotifyEach::send(function (): iterable {
            throw new RuntimeException('DB につながりません');
        }, new MemberJoinRequested($member));

        $this->assertSame(0, $sent);
        Exceptions::assertReported(RuntimeException::class);
    }
}
