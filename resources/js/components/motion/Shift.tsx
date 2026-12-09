import { AnimatePresence, motion } from 'motion/react';
import type { ReactNode } from 'react';
import { DURATION, tween } from './presets';

/* A list whose rows change rank when its figures change: rows that leave fade before the rest move up. */
export function ShiftList({ children }: { children: ReactNode }) {
    return <AnimatePresence initial={false}>{children}</AnimatePresence>;
}

/* One row: it glides to its new place, and fades in or out when it joins or leaves the list. */
export function ShiftItem({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <motion.li
            layout="position"
            className={className}
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0, transition: tween(DURATION.out) }}
            transition={tween(DURATION.media)}
        >
            {children}
        </motion.li>
    );
}
