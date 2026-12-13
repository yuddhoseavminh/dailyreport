import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import { Loader2 } from 'lucide-react';
import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

const buttonVariants = cva(
    'inline-flex items-center justify-center gap-1.5 whitespace-nowrap rounded-lg text-sm font-medium transition-colors disabled:pointer-events-none disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0 cursor-pointer',
    {
        variants: {
            variant: {
                primary: 'bg-primary text-primary-fg hover:brightness-110 active:brightness-95',
                secondary: 'bg-surface text-fg border border-line-strong/70 hover:bg-surface-2',
                ghost: 'text-fg hover:bg-neutral-soft',
                danger: 'bg-danger text-white hover:brightness-110',
                success: 'bg-success text-white hover:brightness-110 dark:text-slate-900',
                soft: 'bg-primary-soft text-primary hover:brightness-95',
            },
            size: {
                sm: 'h-8 px-2.5 text-[13px]',
                md: 'h-9 px-3.5',
                lg: 'h-10 px-4',
                icon: 'h-8 w-8',
            },
        },
        defaultVariants: { variant: 'primary', size: 'md' },
    },
);

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
    asChild?: boolean;
    loading?: boolean;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(
    ({ className, variant, size, asChild, loading, children, disabled, ...props }, ref) => {
        const Comp = asChild ? Slot : 'button';
        return (
            <Comp ref={ref} className={cn(buttonVariants({ variant, size }), className)} disabled={disabled || loading} {...props}>
                {asChild ? (
                    children
                ) : (
                    <>
                        {loading && <Loader2 className="animate-spin" />}
                        {children}
                    </>
                )}
            </Comp>
        );
    },
);
Button.displayName = 'Button';
