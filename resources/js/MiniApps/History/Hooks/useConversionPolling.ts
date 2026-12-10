import { useEffect, useEffectEvent } from 'react';

const INTERVAL_MS = 4000;
const MAX_TICKS = 15;

export function useConversionPolling(active: boolean, onTick: () => void) {
    const tick = useEffectEvent(onTick);

    useEffect(() => {
        if (!active) {
            return;
        }

        let ticks = 0;
        const id = window.setInterval(() => {
            ticks += 1;
            tick();

            if (ticks >= MAX_TICKS) {
                window.clearInterval(id);
            }
        }, INTERVAL_MS);

        return () => window.clearInterval(id);
    }, [active]);
}
