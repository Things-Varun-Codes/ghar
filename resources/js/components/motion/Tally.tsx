import {
    animate,
    motion,
    useMotionValue,
    useReducedMotion,
    useTransform,
} from 'motion/react';
import { useEffect } from 'react';

import { DURATION, tween } from './presets';

/*
 * A figure that counts from what it showed to what it shows now, so switching whose spending or
 * which dates reads as the same number changing. Arrives at once on first render and with less motion.
 */
export default function Tally({
    value,
    format,
}: {
    value: number;
    format: (value: number) => string;
}) {
    const reduce = useReducedMotion();
    const current = useMotionValue(value);
    const text = useTransform(current, (at) => format(Math.round(at)));

    useEffect(() => {
        if (reduce) {
            current.jump(value);

            return;
        }

        const controls = animate(current, value, tween(DURATION.media));

        return () => controls.stop();
    }, [current, value, reduce]);

    return <motion.span>{text}</motion.span>;
}
