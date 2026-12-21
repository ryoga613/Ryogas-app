<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * 何人かに同じ知らせを、1人ずつ送る。
 * Notification::send はまとめて送り、1人で失敗するとそこで止まって、残りの人に届かない。
 * ここでは1人ずつ送り、失敗した人はログに残して（report）、次の人へ進む。
 *
 * 宛先は「探し方」（関数）で受け取り、探すところも try の中で動かす。
 * 宛先そのものを受け取ると、DB から探すところが send() を呼ぶ前（try の外）で動き、
 * DB のエラーがそのまま 500 の画面になってしまうため
 */
final class NotifyEach
{
    /**
     * @param  callable(): iterable<User>  $findUsers  宛先の探し方
     * @return int 送れた人数（宛先を探せなかったときは 0）
     */
    public static function send(callable $findUsers, Notification $notification): int
    {
        try {
            $users = $findUsers();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }

        $sent = 0;
        foreach ($users as $user) {
            try {
                $user->notify($notification);
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }
}
