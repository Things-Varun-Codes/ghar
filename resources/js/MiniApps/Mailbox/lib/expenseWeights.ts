export type WeightedMode = 'shares' | 'percent';

/* Matches Expense::MAX_SHARES and Expense::WHOLE_PERCENT (hundredths of a percent). */
export const MAX_SHARES = 1000;
export const WHOLE_PERCENT = 10_000;

/*
 * A typed weight as the server takes it: whole shares, or a percent in hundredths. Blank is 0
 * (not sharing); anything unreadable or out of range is null.
 */
export function parseWeight(text: string, mode: WeightedMode): number | null {
    const typed = text.trim();

    if (typed === '') {
        return 0;
    }

    if (mode === 'shares') {
        const shares = /^\d+$/.test(typed) ? Number(typed) : NaN;

        return shares >= 0 && shares <= MAX_SHARES ? shares : null;
    }

    const match = /^(\d{1,3})(?:\.(\d{1,2}))?%?$/.exec(typed);

    if (!match) {
        return null;
    }

    const hundredths =
        Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));

    return hundredths <= WHOLE_PERCENT ? hundredths : null;
}

/* A stored weight back into the box it was typed in. */
export function weightInput(weight: number, mode: WeightedMode): string {
    return mode === 'shares' ? String(weight) : String(weight / 100);
}

/*
 * Roughly what each weight comes to, for the form to show while typing. The server hands out
 * the odd minor units, so a figure may be one unit off.
 */
export function weightedPreview(total: number, weights: number[]): number[] {
    const sum = weights.reduce((all, weight) => all + weight, 0);

    return weights.map((weight) =>
        sum > 0 ? Math.floor((total * weight) / sum) : 0,
    );
}
