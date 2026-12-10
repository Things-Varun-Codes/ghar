import type { Person } from '@/types/person';

/* Mid-sentence `who` ("you", "Meera") and sentence-start `Who` ("You") for the viewer's household. */
export function namesFor(household: Person[], viewerId: number) {
    const who = (id: number) =>
        id === viewerId
            ? 'you'
            : (household.find((person) => person.id === id)?.name ?? 'someone');
    const Who = (id: number) => (id === viewerId ? 'You' : who(id));

    return { who, Who };
}
