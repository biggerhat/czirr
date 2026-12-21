import { reactive } from 'vue';

type Options = {
    title?: string;
    confirmText?: string;
    destructive?: boolean;
};

export const confirmState = reactive({
    open: false,
    message: '',
    title: 'Are you sure?',
    confirmText: 'Confirm',
    destructive: false,
    resolve: null as null | ((ok: boolean) => void),
});

/**
 * A styled replacement for window.confirm (which is unstyled, blocks the page and looks
 * jarring in an installed app). `await confirm('Delete this?')` → true / false.
 * Wording with "delete" / "remove" gets the red destructive button automatically.
 */
export function useConfirm() {
    function confirm(message: string, options: Options = {}): Promise<boolean> {
        // A second request while one is open cancels the first.
        confirmState.resolve?.(false);

        const destructive =
            options.destructive ??
            /\b(delete|remove|discard|permanently)\b/i.test(message);
        confirmState.message = message;
        confirmState.title =
            options.title ?? (destructive ? 'Delete?' : 'Are you sure?');
        confirmState.confirmText =
            options.confirmText ?? (destructive ? 'Delete' : 'Confirm');
        confirmState.destructive = destructive;
        confirmState.open = true;

        return new Promise<boolean>((resolve) => {
            confirmState.resolve = resolve;
        });
    }

    return { confirm };
}

export function settleConfirm(ok: boolean) {
    confirmState.open = false;
    const r = confirmState.resolve;
    confirmState.resolve = null;
    r?.(ok);
}
