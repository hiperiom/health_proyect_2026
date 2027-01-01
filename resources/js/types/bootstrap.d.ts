declare module 'bootstrap/js/dist/tooltip' {
    export default class Tooltip {
        constructor(
            element: Element,
            options?: {
                title?: string | (() => string);
                placement?: 'auto' | 'top' | 'bottom' | 'left' | 'right';
                trigger?: string;
                container?: string | Element | false;
                customClass?: string;
            },
        );
        static getInstance(element: Element): Tooltip | null;
        show(): void;
        hide(): void;
        dispose(): void;
    }
}
