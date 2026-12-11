import type { VariantProps } from 'class-variance-authority';
import { cva } from 'class-variance-authority';

export { default as Button } from './Button.vue';

export const buttonVariants = cva(
    'btn d-inline-flex align-items-center justify-content-center gap-2 text-nowrap fw-medium',
    {
        variants: {
            variant: {
                default: 'btn-primary',
                destructive: 'btn-danger',
                outline: 'btn-outline-secondary',
                secondary: 'btn-secondary',
                ghost: 'btn-ghost',
                link: 'btn-link text-decoration-none',
            },
            size: {
                default: 'px-3 py-2',
                sm: 'btn-sm px-3',
                lg: 'btn-lg px-4',
                icon: 'btn-icon',
                'icon-sm': 'btn-icon-sm',
                'icon-lg': 'btn-icon',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export type ButtonVariants = VariantProps<typeof buttonVariants>;
