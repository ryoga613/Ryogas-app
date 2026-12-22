import { cn } from '@/lib/utils';

export interface ResultMessageContent {
    text: string;
    isError: boolean;
}

// 操作の結果の文（「承認しました」など）。うまくいったら緑、だめなら赤。message が null なら何も出さない
export default function ResultMessage({ message }: { message: ResultMessageContent | null }) {
    if (message === null) {
        return null;
    }

    return (
        <p
            role={message.isError ? 'alert' : 'status'}
            className={cn('text-sm font-medium', message.isError ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400')}
        >
            {message.text}
        </p>
    );
}
