import { cn } from '@/lib/utils';

export interface ResultMessageContent {
    text: string;
    isError: boolean;
}

// 画面の中に出す、操作の結果の文。アプリの中で操作がうまくいったときの文（「承認しました」など）は、トーストで出す（lib/flash-toast.ts）。
// うまくいったら緑、だめなら赤。message が null なら何も出さない
export default function ResultMessage({ message }: { message: ResultMessageContent | null }) {
    if (message === null) {
        return null;
    }

    return (
        <p role={message.isError ? 'alert' : 'status'} className={cn('text-sm font-medium', message.isError ? 'text-destructive' : 'text-success')}>
            {message.text}
        </p>
    );
}
