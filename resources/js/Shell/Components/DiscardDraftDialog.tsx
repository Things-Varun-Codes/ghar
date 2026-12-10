import type { ComponentProps } from 'react';
import ConfirmDialog from '@/Shell/Components/ConfirmDialog';

type Props = Omit<
    ComponentProps<typeof ConfirmDialog>,
    'onConfirm' | 'variant' | 'description'
> & {
    onDiscard: () => void;
    description: string;
};

/** The "throw this draft away?" prompt; driven by `useDraftCloseGate().prompt`. */
export default function DiscardDraftDialog({
    onDiscard,
    cancelLabel = 'Keep editing',
    confirmLabel = 'Discard',
    ...rest
}: Props) {
    return (
        <ConfirmDialog
            {...rest}
            variant="destructive"
            onConfirm={onDiscard}
            cancelLabel={cancelLabel}
            confirmLabel={confirmLabel}
        />
    );
}
