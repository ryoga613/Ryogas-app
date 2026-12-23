import { Button } from '@/components/ui/button';
import { LoaderCircle } from 'lucide-react';

// フォームを送るボタン。送っている間は、くるくる回る印を出して押せなくする（2回送られないように）
export default function SubmitButton({ processing, children }: { processing: boolean; children: React.ReactNode }) {
    return (
        <Button type="submit" size="lg" className="w-full" disabled={processing}>
            {processing && <LoaderCircle className="animate-spin" />}
            {children}
        </Button>
    );
}
