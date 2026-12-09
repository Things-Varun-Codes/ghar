import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { Tally } from '@/components/motion';

const money = (value: number) => `£${value}`;

describe('Tally', () => {
    it('shows its figure from the first render', () => {
        render(<Tally value={1200} format={money} />);

        expect(screen.getByText('£1200')).toBeTruthy();
    });

    it('lands on the new figure when it changes', async () => {
        const { rerender } = render(<Tally value={1200} format={money} />);

        rerender(<Tally value={350} format={money} />);

        expect(await screen.findByText('£350')).toBeTruthy();
    });
});
