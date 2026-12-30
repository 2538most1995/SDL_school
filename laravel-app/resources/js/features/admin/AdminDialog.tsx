import Modal from '@mui/material/Modal';
import type { ReactNode } from 'react';

type AdminDialogProps = {
    titleId: string;
    onClose: () => void;
    children: ReactNode;
    className: string;
};

export function AdminDialog({ titleId, onClose, children, className }: AdminDialogProps) {
    return (
        <Modal
            open
            container={() => document.querySelector<HTMLElement>('.portal-shell') ?? document.body}
            onClose={onClose}
            className="grid place-items-center overflow-y-auto p-3"
            slotProps={{ backdrop: { className: 'backdrop-blur-sm' } }}
        >
            <section role="dialog" aria-modal="true" aria-labelledby={titleId} tabIndex={-1} className={className}>
                {children}
            </section>
        </Modal>
    );
}
