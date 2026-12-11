import type { VariantProps } from 'class-variance-authority';
import { cva } from 'class-variance-authority';

export { default as Alert } from './Alert.vue';
export { default as AlertDescription } from './AlertDescription.vue';
export { default as AlertTitle } from './AlertTitle.vue';

export const alertVariants = cva(
    'alert d-flex align-items-start gap-2 rounded-3 border mb-0 small',
    {
        variants: {
            variant: {
                default: 'bg-body-tertiary text-body border-secondary-subtle',
                destructive:
                    'bg-danger-subtle text-danger-emphasis border-danger-subtle',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

export type AlertVariants = VariantProps<typeof alertVariants>;
