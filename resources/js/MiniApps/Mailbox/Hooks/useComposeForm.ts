import type { FormDataType } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { useEffect, useEffectEvent, useId } from 'react';
import { formSubmitOptions } from '@/lib/mutation';
import type { HouseholdMember } from '@/MiniApps/Mailbox/Components/RecipientPicker';
import { defaultRecipientIds } from '@/MiniApps/Mailbox/Components/RecipientPicker';

const SEND_FAILED_MESSAGE = "Couldn't send that. Try again.";

type Recipients = { recipient_ids: number[] };

type Options<T> = {
    /* For error reports: 'Mailbox/CitationSheet'. */
    component: string;
    action: string;
    members: HouseholdMember[];
    fields: Omit<T, 'recipient_ids'>;
    /* What makes it a draft worth asking about before closing; who it's for alone isn't. */
    dirtyFields: (keyof T)[];
    /* Fields that show their own errors; recipient_ids always does. */
    shownFields: (keyof T & string)[];
    /* Once someone is chosen, why it can't be sent yet, or null. */
    missing: (data: T) => string | null;
};

/*
 * What every Mailbox compose sheet shares: the form with who it's for chosen when there is only
 * one other person, the draft gate, the hint that says why it can't be sent yet, and a send
 * whose rejection reports only which fields were refused, never what was written.
 */
export function useComposeForm<T extends Recipients & FormDataType<T>>({
    component,
    action,
    members,
    fields,
    dirtyFields,
    shownFields,
    missing,
}: Options<T>) {
    const hintId = useId();
    const form = useForm<T>({
        recipient_ids: defaultRecipientIds(members),
        ...fields,
    } as T);
    // Inertia's isDirty compares the whole form, so a field that doesn't count keeps its
    // default equal to its value.
    const untracked = (Object.keys(form.data) as (keyof T)[]).filter(
        (key) => !dirtyFields.includes(key),
    );
    const untrackedValues = JSON.stringify(
        untracked.map((key) => form.data[key]),
    );
    const followUntracked = useEffectEvent(() => {
        form.setDefaults(
            Object.fromEntries(
                untracked.map((key) => [key, form.data[key]]),
            ) as Partial<T>,
        );
    });

    useEffect(() => {
        followUntracked();
    }, [untrackedValues]);

    const hint =
        (form.data.recipient_ids as number[]).length === 0
            ? 'Choose who it’s for.'
            : missing(form.data);

    const reset = () => {
        form.reset();
    };

    // A list's errors arrive per item: recipient_ids.0.
    const isShownField = (key: string) =>
        ['recipient_ids', ...shownFields].some(
            (field) => key === field || key.startsWith(`${field}.`),
        );

    const send = (url: string, options: { onSuccess: () => void }) =>
        form.post(url, {
            preserveScroll: true,
            preserveState: 'errors',
            ...formSubmitOptions({
                component,
                action,
                isShownField,
                message: SEND_FAILED_MESSAGE,
                onSuccess: options.onSuccess,
            }),
        });

    return {
        form,
        isDirty: form.isDirty,
        reset,
        hint,
        hintId,
        /* For the submit's aria-describedby. */
        describedBy: hint ? hintId : undefined,
        /* What the sheet's footer shows: nothing while sending. */
        sheetHint: form.processing ? null : hint,
        send,
    };
}
