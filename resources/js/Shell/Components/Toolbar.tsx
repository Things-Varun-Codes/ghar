import type { ReactNode } from 'react';

type ToolbarProps = {
    /* Left out, the controls have the band to themselves (no empty row above them on a phone). */
    count?: ReactNode;
    controls: ReactNode;
    background?: string;
    className?: string;
};

export default function Toolbar({
    count,
    controls,
    background = 'var(--shell-bg)',
    className,
}: ToolbarProps) {
    const rootClassName = ['shell-toolbar', className]
        .filter(Boolean)
        .join(' ');

    return (
        <div className={rootClassName} style={{ backgroundColor: background }}>
            {count != null && <div>{count}</div>}
            <div>{controls}</div>
        </div>
    );
}
