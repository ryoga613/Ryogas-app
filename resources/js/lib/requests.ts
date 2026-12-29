import { router } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';

/**
 * サーバーへ送っている途中かどうかを、アプリ全体で1か所で数える。
 * Inertia は、次を送ると、前の送信の答えを待つのをやめる。サーバーでは済んでいても、できたかどうかを知らせられず、
 * 足す欄に文字が残って、もう一度押すと2つできてしまう。サーバーに届く前なら、何も知らせずに取り消されてしまう。
 * そこで、途中なら押せなくする（やることの一覧・EditDialog・ConfirmDialog）か、終わるのを待ってから送る（トースト）
 */
let sendingCount = 0;
// 送信が終わるのを待っている操作
const waiting: (() => void)[] = [];
// 数が変わったときに知らせる相手（useIsSending を使っている部品）
const listeners = new Set<() => void>();

function changeCount(difference: 1 | -1): void {
    sendingCount += difference;
    listeners.forEach((listener) => listener());
}

function runNext(): void {
    if (sendingCount !== 0) {
        return;
    }
    waiting.shift()?.();
    // 今の操作が、何も送らずに終わることがある（もう探さなくてよくなった検索など）。
    // 送信が終わる合図が来ないので、次が待っていれば、少しあとで自分から動かす
    if (waiting.length > 0) {
        setTimeout(runNext);
    }
}

// app.tsx で1回だけ呼ぶ
export function setUpRequestCount(): void {
    router.on('start', () => changeCount(1));
    router.on('finish', () => {
        changeCount(-1);
        // setTimeout：この合図は、次の送信に替わるときも、それが始まるすぐ前に届く。少しあとで、本当に空いたかを確かめる
        setTimeout(runNext);
    });
}

// 送っている途中なら、終わってから実行する。画面のどこからでも押せる、トーストのボタンで使う
export function runWhenIdle(action: () => void): void {
    waiting.push(action);
    runNext();
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

// 送っている途中なら true。ボタンを押せなくするのに使う
export const useIsSending = () => useSyncExternalStore(subscribe, () => sendingCount > 0);
