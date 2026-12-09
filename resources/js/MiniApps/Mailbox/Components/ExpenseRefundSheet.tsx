import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId } from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Textarea } from '@/components/ui/textarea';
import { formSubmitOptions } from '@/lib/mutation';
import CharCount from '@/MiniApps/Mailbox/Components/CharCount';
import type { ExpensePayload } from '@/MiniApps/Mailbox/Components/ExpenseSheet';
import MoneyField from '@/MiniApps/Mailbox/Components/MoneyField';
import PersonChoice from '@/MiniApps/Mailbox/Components/PersonChoice';
import {
    formatMoney,
    moneyInput,
    parseMoney,
} from '@/MiniApps/Mailbox/lib/money';
import { store } from '@/routes/apps/our-exchange/expenses/refunds';
import FormField from '@/Shell/Components/FormField';
import FormSheet from '@/Shell/Components/FormSheet';
import PersonAvatar from '@/Shell/Components/PersonAvatar';
import SubmitButton from '@/Shell/Components/SubmitButton';
import type { Person } from '@/types/person';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    expense: ExpensePayload;
    /* Who is in the group now: who can have got it back. */
    members: Person[];
    /* Everyone the expense names, a former member among them. */
    household: Person[];
    /* What each person who shared it can still get back. */
    refundable: { user_id: number; amount: number }[];
    viewerId: number;
};

const SHOWN_FIELDS = [
    'amount',
    'received_by_id',
    'spent_on',
    'user_ids',
    'notes',
];
const NOTES_MAX = 1000;

/* Money that came back for an expense: a return, a cancelled booking, part of a deposit. */
export default function ExpenseRefundSheet({
    open,
    onOpenChange,
    expense,
    members,
    household,
    refundable,
    viewerId,
}: Props) {
    const { today } = usePage().props;
    const hintId = useId();
    const backToId = useId();
    const left = refundable.filter((row) => row.amount > 0);
    const total = left.reduce((sum, row) => sum + row.amount, 0);
    const form = useForm({
        amount: moneyInput(total),
        received_by_id: members.some((one) => one.id === expense.paid_by_id)
            ? expense.paid_by_id
            : viewerId,
        spent_on: today,
        back_to: 'everyone' as 'everyone' | 'some',
        user_ids: [] as number[],
        notes: '',
    });
    const { data, setData, processing, errors } = form;
    const amount = parseMoney(data.amount);
    const chosen =
        data.back_to === 'everyone'
            ? left
            : left.filter((row) => data.user_ids.includes(row.user_id));
    const most = chosen.reduce((sum, row) => sum + row.amount, 0);
    const name = (id: number) =>
        id === viewerId
            ? 'You'
            : (household.find((one) => one.id === id)?.name ?? 'Someone');

    const hint =
        data.back_to === 'some' && chosen.length === 0
            ? 'Choose who it goes back to.'
            : !amount
              ? 'Enter how much came back.'
              : amount > most
                ? `Up to ${formatMoney(most)} can come back.`
                : null;
    const disabled = processing || hint !== null;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (disabled) {
            return;
        }

        form.transform((values) => ({
            amount,
            received_by_id: values.received_by_id,
            spent_on: values.spent_on,
            user_ids: values.back_to === 'some' ? values.user_ids : null,
            notes: values.notes.trim() || null,
        }));
        form.post(store.url(expense.id), {
            preserveScroll: true,
            ...formSubmitOptions({
                component: 'Mailbox/ExpenseRefundSheet',
                action: 'expense.refund',
                isShownField: (key) => SHOWN_FIELDS.includes(key),
                onSuccess: () => onOpenChange(false),
            }),
        });
    };

    const toggle = (userId: number, on: boolean) => {
        const ids = on
            ? [...data.user_ids, userId]
            : data.user_ids.filter((id) => id !== userId);
        const back = left
            .filter((row) => ids.includes(row.user_id))
            .reduce((sum, row) => sum + row.amount, 0);

        // The amount follows the people chosen; it can be typed lower after.
        setData({ ...data, user_ids: ids, amount: moneyInput(back) });
    };

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title="Money back"
            description={`Some or all of ${expense.title} came back.`}
            isDirty={form.isDirty}
            onSubmit={handleSubmit}
            hint={processing ? null : hint}
            hintId={hintId}
            footer={
                <SubmitButton
                    processing={processing}
                    disabled={disabled}
                    busyText="Adding…"
                    aria-describedby={hint ? hintId : undefined}
                >
                    Add refund
                </SubmitButton>
            }
        >
            <div>
                <MoneyField
                    id="expense-refund-amount"
                    label="How much came back"
                    value={data.amount}
                    onChange={(value) => setData('amount', value)}
                    amount={amount}
                    error={errors.amount}
                />
                <p className="mailbox-field-helper">
                    {amount === most ? (
                        "That's all of it."
                    ) : (
                        <>
                            {formatMoney(most)} can still come back.{' '}
                            <Button
                                type="button"
                                variant="link"
                                className="h-auto p-0"
                                onClick={() =>
                                    setData('amount', moneyInput(most))
                                }
                            >
                                All of it
                            </Button>
                        </>
                    )}
                </p>
            </div>

            <PersonChoice
                legend="Who got it"
                name="expense-refund-to"
                people={members}
                viewerId={viewerId}
                value={data.received_by_id}
                onChange={(id) => setData('received_by_id', id)}
                error={errors.received_by_id}
            />

            <div>
                <p id={backToId} className="mailbox-field-label">
                    Who it goes back to
                </p>
                <RadioGroup
                    aria-labelledby={backToId}
                    value={data.back_to}
                    onValueChange={(value) =>
                        setData({
                            ...data,
                            back_to: value as 'everyone' | 'some',
                            user_ids: [],
                            amount: moneyInput(total),
                        })
                    }
                    className="flex flex-wrap gap-x-6 gap-y-0"
                >
                    <label className="mailbox-check-label">
                        <RadioGroupItem value="everyone" />
                        Everyone, as they shared it
                    </label>
                    <label className="mailbox-check-label">
                        <RadioGroupItem value="some" />
                        Only some people
                    </label>
                </RadioGroup>
            </div>

            {data.back_to === 'some' && (
                <fieldset className="mailbox-recipients">
                    <legend className="sr-only">Who it goes back to</legend>
                    <ul className="mailbox-refund-people">
                        {left.map((row) => {
                            const person = household.find(
                                (one) => one.id === row.user_id,
                            );

                            return (
                                <li key={row.user_id}>
                                    <label className="mailbox-check-label">
                                        <Checkbox
                                            checked={data.user_ids.includes(
                                                row.user_id,
                                            )}
                                            onCheckedChange={(on) =>
                                                toggle(row.user_id, on)
                                            }
                                        />
                                        {person && (
                                            <PersonAvatar
                                                person={person}
                                                size={24}
                                            />
                                        )}
                                        <span className="mailbox-expense-row-main">
                                            {name(row.user_id)}
                                        </span>
                                        <span className="mailbox-expense-quiet">
                                            up to {formatMoney(row.amount)}
                                        </span>
                                    </label>
                                </li>
                            );
                        })}
                    </ul>
                    {errors.user_ids && (
                        <FieldError>{errors.user_ids}</FieldError>
                    )}
                </fieldset>
            )}

            <FormField
                label="When it came back"
                name="expense-refund-date"
                error={errors.spent_on}
                className="mailbox-form-field"
            >
                <Input
                    id="expense-refund-date"
                    type="date"
                    min={expense.spent_on}
                    max={today}
                    value={data.spent_on}
                    onChange={(e) => setData('spent_on', e.target.value)}
                    className="mailbox-field"
                />
            </FormField>

            <div>
                <FormField
                    label="Notes"
                    name="expense-refund-notes"
                    error={errors.notes}
                    className="mailbox-form-field"
                >
                    <Textarea
                        id="expense-refund-notes"
                        className="mailbox-field"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        rows={3}
                        maxLength={NOTES_MAX}
                        placeholder="What came back, and why"
                    />
                </FormField>
                <CharCount length={data.notes.length} max={NOTES_MAX} />
            </div>
        </FormSheet>
    );
}
