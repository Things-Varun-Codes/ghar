import type { HTMLAttributes } from 'react';

type Props = HTMLAttributes<HTMLElement> & {
    /** The room's card class. */
    base: string;
};

export default function AppCard({ base, className, ...rest }: Props) {
    return (
        <article
            className={[base, className].filter(Boolean).join(' ')}
            {...rest}
        />
    );
}
