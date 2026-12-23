import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ComponentProps } from 'react';

type LinkProps = ComponentProps<typeof Link>;

export default function TextLink({ className = '', children, ...props }: LinkProps) {
    return (
        <Link
            className={cn(
                'text-primary decoration-input focus-visible:ring-ring rounded-sm font-bold underline underline-offset-4 outline-hidden transition-colors duration-300 ease-out hover:decoration-current! focus-visible:ring-[3px]',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}
