import type { VariantProps } from 'class-variance-authority';
import { cva } from 'class-variance-authority';

export { default as Badge } from './Badge.vue';

export const badgeVariants = cva(
    'badge rounded-pill d-inline-flex align-items-center justify-content-center gap-1 fw-medium border text-nowrap',
    {
        variants: {
            variant: {
                default: 'border-transparent text-bg-primary',
                secondary:
                    'border-transparent bg-body-secondary text-body-emphasis',
                destructive: 'border-transparent text-bg-danger',
                outline: 'border-secondary-subtle bg-transparent text-body',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

export type BadgeVariants = VariantProps<typeof badgeVariants>;
