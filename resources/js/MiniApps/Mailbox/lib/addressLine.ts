/* Who a postcard is to, on the one line an address has: "Kabir, Meera & Ravi", or "Kabir, Meera & 2 more". */
export function addressLine(names: string[]): string {
    if (names.length > 3) {
        return `${names.slice(0, 2).join(', ')} & ${names.length - 2} more`;
    }

    return names.length > 1
        ? `${names.slice(0, -1).join(', ')} & ${names.at(-1)}`
        : (names[0] ?? '');
}
