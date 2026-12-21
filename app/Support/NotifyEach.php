<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * 何人かに同じ知らせを、1人ずつ送る。
 * Notification::send はまとめて送り、1人で失敗するとそこで止まって、残りの人に届かない。
 * ここでは1人ずつ送り、失敗した人はログに残して（report）、次の人へ進む
 */
final class NotifyEach
{
    /** @param iterable<User> $users */
    public static function send(iterable $users, Notification $notification): void
    {
        foreach ($users as $user) {
            try {
                $user->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
