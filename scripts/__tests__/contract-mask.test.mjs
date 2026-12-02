import assert from 'node:assert/strict';
import { test } from 'node:test';

import { mask } from '../contract/mask.mjs';

test('sorts keys, strips signed queries and hides secrets', () => {
    const out = mask(
        {
            b: [{ url: '/storage/a.jpg?expires=1&signature=abc', n: 1 }],
            a: 'plain?x=1',
            token: 'tok123',
        },
        ['tok123'],
    );

    assert.deepEqual(Object.keys(out), ['a', 'b', 'token']);
    assert.equal(out.b[0].url, '/storage/a.jpg?<signed>');
    assert.equal(out.a, 'plain?x=1');
    assert.equal(out.token, '<secret>');
    assert.equal(out.b[0].n, 1);
});
