/**
 * Makes an Inertia payload comparable between runs: keys sorted, and values that change
 * every run (signed-URL queries, `secrets` such as a fresh reset token) replaced.
 */

const SIGNED = /\?.*signature=/i;

export function mask(value, secrets = []) {
    if (Array.isArray(value)) {
        return value.map((v) => mask(v, secrets));
    }

    if (value && typeof value === 'object') {
        return Object.fromEntries(
            Object.keys(value)
                .sort()
                .map((k) => [k, mask(value[k], secrets)]),
        );
    }

    if (typeof value === 'string') {
        let s = secrets.reduce(
            (acc, x) => acc.replaceAll(x, '<secret>'),
            value,
        );

        if (SIGNED.test(s)) {
            s = s.replace(/\?.*$/, '?<signed>');
        }

        return s;
    }

    return value;
}
