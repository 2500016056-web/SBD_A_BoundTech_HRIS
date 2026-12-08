import React, { useEffect, useId, useRef } from 'react';

const TONE = {
    danger: {
        icon: 'bg-(--cd-danger-bg) text-(--cd-danger)',
        confirm:
            'bg-(--cd-danger) text-white hover:brightness-95 active:brightness-90 focus-visible:outline-(--cd-danger)',
    },
    primary: {
        icon: 'bg-(--cd-tint) text-(--cd-accent)',
        confirm:
            'bg-(--cd-primary) text-white hover:bg-(--cd-accent-hover) focus-visible:outline-(--cd-primary)',
    },
};

/**
 * Dialog konfirmasi modal berbasis <dialog> bawaan: fokus terkunci di dalam,
 * Escape dan klik latar membatalkan, fokus kembali ke pemicu saat ditutup.
 * Selama `busy`, dialog tidak bisa ditutup dan tombol konfirmasi menampilkan `busyLabel`.
 *
 * @param {{
 *   open: boolean,
 *   title: string,
 *   description?: React.ReactNode,
 *   children?: React.ReactNode,
 *   icon?: React.ReactNode,
 *   confirmLabel: string,
 *   busyLabel?: string,
 *   cancelLabel?: string,
 *   tone?: 'danger'|'primary',
 *   busy?: boolean,
 *   onConfirm: () => void,
 *   onCancel: () => void,
 * }} props
 */
export default function ConfirmDialog({
    open,
    title,
    description = null,
    children = null,
    icon = null,
    confirmLabel,
    busyLabel = 'Memproses...',
    cancelLabel = 'Batal',
    tone = 'danger',
    busy = false,
    onConfirm,
    onCancel,
}) {
    const dialogRef = useRef(null);
    const cancelRef = useRef(null);
    const returnFocusRef = useRef(null);
    const titleId = useId();
    const descriptionId = useId();
    const palette = TONE[tone] ?? TONE.danger;

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) {
            return undefined;
        }

        if (open && !dialog.open) {
            returnFocusRef.current = document.activeElement;
            dialog.showModal();
            cancelRef.current?.focus();
        } else if (!open && dialog.open) {
            dialog.close();
        }

        if (!open) {
            return undefined;
        }

        const root = document.documentElement;
        const previousOverflow = root.style.overflow;
        root.style.overflow = 'hidden';

        return () => {
            root.style.overflow = previousOverflow;
            const target = returnFocusRef.current;
            if (target && typeof target.focus === 'function' && document.contains(target)) {
                target.focus();
            }
        };
    }, [open]);

    const requestCancel = () => {
        if (!busy) {
            onCancel();
        }
    };

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            aria-describedby={description ? descriptionId : undefined}
            onCancel={(event) => {
                event.preventDefault();
                requestCancel();
            }}
            onClick={(event) => {
                if (event.target === dialogRef.current) {
                    requestCancel();
                }
            }}
            className="cd-dialog m-auto w-[min(440px,calc(100%-32px))] max-w-none overflow-visible rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-0 text-(--cd-ink) shadow-[0_24px_64px_-16px_rgba(11,18,32,0.35)] backdrop:bg-[#0B1220]/45 backdrop:backdrop-blur-[3px]"
        >
            <div className="p-6">
                <div className="flex items-start gap-4">
                    {icon && (
                        <span
                            aria-hidden="true"
                            className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full ${palette.icon}`}
                        >
                            {icon}
                        </span>
                    )}
                    <div className="min-w-0 pt-0.5">
                        <h2 id={titleId} className="font-figtree text-[18px] font-semibold leading-[1.3] tracking-[-0.01em]">
                            {title}
                        </h2>
                        {description && (
                            <p id={descriptionId} className="mt-1.5 text-[13px] leading-[1.55] text-(--cd-muted)">
                                {description}
                            </p>
                        )}
                    </div>
                </div>

                {children && <div className="mt-5">{children}</div>}
            </div>

            <div className="flex flex-col-reverse gap-2 border-t border-(--cd-ink)/[0.08] bg-(--cd-bg) px-6 py-4 sm:flex-row sm:justify-end rounded-b-[20px]">
                <button
                    ref={cancelRef}
                    type="button"
                    onClick={requestCancel}
                    disabled={busy}
                    className="inline-flex h-10 items-center justify-center rounded-full border border-(--cd-ink)/[0.14] bg-(--cd-card) px-5 text-[14px] font-medium text-(--cd-ink) transition-colors duration-[160ms] hover:bg-(--cd-surface) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary) disabled:opacity-50"
                >
                    {cancelLabel}
                </button>
                <button
                    type="button"
                    onClick={onConfirm}
                    disabled={busy}
                    aria-busy={busy}
                    className={`inline-flex h-10 items-center justify-center gap-2 rounded-full px-5 text-[14px] font-medium transition-[filter,background-color] duration-[160ms] focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-progress disabled:opacity-80 ${palette.confirm}`}
                >
                    {busy && (
                        <span
                            aria-hidden="true"
                            className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-white/35 border-t-white motion-reduce:animate-none"
                        />
                    )}
                    {busy ? busyLabel : confirmLabel}
                </button>
            </div>
        </dialog>
    );
}
