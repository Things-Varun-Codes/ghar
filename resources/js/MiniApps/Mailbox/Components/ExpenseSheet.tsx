import { useForm, usePage } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useId, useRef, useState } from 'react';
import type { HistoryEntry } from 'whatcategory';

import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formSubmitOptions } from '@/lib/mutation';
import CharCount from '@/MiniApps/Mailbox/Components/CharCount';
import ExpenseDeleteDialog from '@/MiniApps/Mailbox/Components/ExpenseDeleteDialog';
import MoneyField from '@/MiniApps/Mailbox/Components/MoneyField';
import PersonChoice from '@/MiniApps/Mailbox/Components/PersonChoice';
import RecipientPicker from '@/MiniApps/Mailbox/Components/RecipientPicker';
import {
    NO_CATEGORY_ICON,
    useSuggestedCategory,
} from '@/MiniApps/Mailbox/lib/expenseCategories';
import type { ExpenseCategory } from '@/MiniApps/Mailbox/lib/expenseCategories';
import {
    MAX_SHARES,
    parseWeight,
    weightedPreview,
    weightInput,
    WHOLE_PERCENT,
} from '@/MiniApps/Mailbox/lib/expenseWeights';
import type { WeightedMode } from '@/MiniApps/Mailbox/lib/expenseWeights';
import {
    formatMoney,
    leftToAssign,
    moneyInput,
    parseMoney,
} from '@/MiniApps/Mailbox/lib/money';
import { store, update } from '@/routes/apps/our-exchange/expenses';
import FormField from '@/Shell/Components/FormField';
import FormSheet from '@/Shell/Components/FormSheet';
import PersonAvatar from '@/Shell/Components/PersonAvatar';
import SubmitButton from '@/Shell/Components/SubmitButton';
import LinkableIcon from '@/Shell/linkables/LinkableIcon';
import type { Person } from '@/types/person';

type SplitMode = 'equal' | 'exact' | WeightedMode;

export type ExpensePayload = {
    id: number;
    title: string;
    /* Minor units, like every amount here. */
    amount: number;
    spent_on: string;
    split_mode: SplitMode;
    /* An ExpenseCategory key; null has none and reads as the receipt. */
    category: string | null;
    notes: string | null;
    /* Signed for an hour; is_pdf picks a link over a picture. */
    receipt: { url: string; is_pdf: boolean } | null;
    is_settlement: boolean;
    /* Set on money that came back: its amount and shares are negative. */
    refund_of_id: number | null;
    paid_by_id: number;
    /* weight: what was typed in a shares or percent split (percent in hundredths). */
    shares: { user_id: number; amount: number; weight: number | null }[];
    created_by_id: number;
    updated_by_id: number | null;
    created_at: string;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    groupId: number;
    members: Person[];
    viewerId: number;
    /* Set to change or delete one. */
    expense?: ExpensePayload;
    categories: ExpenseCategory[];
    /* The group's earlier titles and categories, so a new one can repeat them. */
    categoryHistory?: HistoryEntry[];
};

type FormShape = {
    title: string;
    amount: string;
    spent_on: string;
    paid_by_id: number;
    split_mode: SplitMode;
    category: string | null;
    notes: string;
    participant_ids: number[];
    /* What each person owes in an exact split, as typed, by user id. */
    shares: Record<string, string>;
    /* Each person's shares or percent in a weighted split, as typed, by user id. */
    weights: Record<string, string>;
    /* A new receipt to upload, replacing any there was. */
    receipt: File | null;
    remove_receipt: boolean;
};

const TITLE_MAX = 120;
const NOTES_MAX = 1000;
/* Matches Expense::RECEIPT_TYPES and RECEIPT_MAX_KB. A phone turns a HEIC photo into JPEG for these. */
const RECEIPT_ACCEPT = 'image/jpeg,image/png,image/webp,application/pdf';
const RECEIPT_MAX_BYTES = 10 * 1024 * 1024;
const NO_HISTORY: HistoryEntry[] = [];
/* The Select's value for no category, which it can't hold as null. */
const NONE = 'none';

function CategoryChoice({ category }: { category?: ExpenseCategory }) {
    return (
        <span className="flex min-w-0 items-center gap-2.5">
            <LinkableIcon
                name={category?.icon ?? NO_CATEGORY_ICON}
                size={18}
                aria-hidden="true"
                strokeWidth={1.5}
            />
            <span className="truncate">{category?.label ?? 'None'}</span>
        </span>
    );
}
const SHOWN_FIELDS = [
    'title',
    'category',
    'amount',
    'spent_on',
    'paid_by_id',
    'participant_ids',
    'shares',
    'weights',
    'receipt',
];

function isWeighted(mode: SplitMode): mode is WeightedMode {
    return mode === 'shares' || mode === 'percent';
}

const percentText = (hundredths: number) => `${hundredths / 100}%`;

function errorFor(
    errors: Partial<Record<string, string>>,
    field: string,
): string | undefined {
    // A list's errors arrive per item: shares.0.amount.
    return Object.entries(errors).find(
        ([key]) => key === field || key.startsWith(`${field}.`),
    )?.[1];
}

export default function ExpenseSheet({
    open,
    onOpenChange,
    groupId,
    members: onTheBooks,
    viewerId,
    expense,
    categories,
    categoryHistory = NO_HISTORY,
}: Props) {
    const { today } = usePage().props;
    // A former member can't go on anything new, but stays on an expense they were already on.
    const members = onTheBooks.filter(
        (member) =>
            !member.former ||
            member.id === expense?.paid_by_id ||
            expense?.shares.some((share) => share.user_id === member.id),
    );
    const hintId = useId();
    const receiptInput = useRef<HTMLInputElement>(null);
    const splitLabelId = useId();
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const form = useForm<FormShape>({
        title: expense?.title ?? '',
        amount: expense ? moneyInput(expense.amount) : '',
        spent_on: expense?.spent_on ?? today,
        paid_by_id:
            expense?.paid_by_id ??
            (members.some((member) => member.id === viewerId)
                ? viewerId
                : members[0].id),
        split_mode: expense?.split_mode ?? 'equal',
        category: expense?.category ?? null,
        notes: expense?.notes ?? '',
        participant_ids:
            expense?.shares.map((share) => share.user_id) ??
            members.map((member) => member.id),
        shares: Object.fromEntries(
            (expense?.shares ?? []).map((share) => [
                String(share.user_id),
                moneyInput(share.amount),
            ]),
        ),
        weights: Object.fromEntries(
            (expense?.shares ?? []).flatMap((share) =>
                share.weight !== null &&
                expense &&
                isWeighted(expense.split_mode)
                    ? [
                          [
                              String(share.user_id),
                              weightInput(share.weight, expense.split_mode),
                          ],
                      ]
                    : [],
            ),
        ),
        receipt: null,
        remove_receipt: false,
    });
    const { data, setData, processing, errors } = form;

    // Only a new expense follows its title, until someone picks a category, "None" included.
    const [picked, setPicked] = useState(Boolean(expense));
    const suggested = useSuggestedCategory(
        data.title,
        categories,
        categoryHistory,
        !picked,
    );
    const categoryKey = picked ? data.category : suggested;
    const category = categories.find((item) => item.key === categoryKey);
    const total = parseMoney(data.amount);
    const exact = data.split_mode === 'exact';
    const typed = members.map((member) => data.shares[member.id] ?? '');
    const shares = typed.map(parseMoney);
    const left = leftToAssign(total, shares);
    const weighted = isWeighted(data.split_mode);
    const weights = weighted
        ? members.map((member) =>
              parseWeight(
                  data.weights[member.id] ?? '',
                  data.split_mode as WeightedMode,
              ),
          )
        : [];
    const badWeight = weights.some((weight) => weight === null);
    const weightSum = weights.reduce<number>(
        (sum, weight) => sum + (weight ?? 0),
        0,
    );
    const preview = total
        ? weightedPreview(
              total,
              weights.map((weight) => weight ?? 0),
          )
        : null;
    // An unreadable share steps from 0.
    const step = (userId: number, current: number | null, by: 1 | -1) =>
        setData('weights', {
            ...data.weights,
            [userId]: String(
                Math.min(MAX_SHARES, Math.max(0, (current ?? 0) + by)),
            ),
        });
    const percentLeft =
        data.split_mode === 'percent' ? WHOLE_PERCENT - weightSum : null;
    const unreadable = typed.some(
        (text, index) => text.trim() !== '' && shares[index] === null,
    );

    // The server's split hands the odd minor units out one by one, so an uneven share is "about".
    const sharers = data.participant_ids.length;
    const eachText =
        total && sharers > 1
            ? `${total % sharers === 0 ? '' : 'About '}${formatMoney(Math.floor(total / sharers))} each.`
            : null;

    const leftText =
        left === null
            ? null
            : left === 0
              ? 'Adds up to the total.'
              : left > 0
                ? `${formatMoney(left)} left to assign.`
                : `${formatMoney(-left)} over the total.`;

    const receiptTooBig = (data.receipt?.size ?? 0) > RECEIPT_MAX_BYTES;
    const hasReceipt =
        data.receipt !== null ||
        (Boolean(expense?.receipt) && !data.remove_receipt);

    const hint = receiptTooBig
        ? 'That receipt is too big. Keep it under 10 MB.'
        : !total
          ? 'Enter the amount.'
          : data.title.trim() === ''
            ? 'Say what it was for.'
            : weighted
              ? badWeight
                  ? data.split_mode === 'percent'
                      ? 'Check each percentage.'
                      : 'Use whole shares, up to 1000.'
                  : weightSum === 0
                    ? 'Give at least one person a share.'
                    : percentLeft !== null && percentLeft !== 0
                      ? 'Make the percentages add up to 100%.'
                      : null
              : !exact
                ? data.participant_ids.length === 0
                    ? 'Choose who shares it.'
                    : null
                : unreadable
                  ? 'Check what each person owes.'
                  : left !== 0
                    ? 'Make the amounts add up to the total.'
                    : null;
    const busy = processing || deleting;
    const disabled = busy || hint !== null;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (disabled) {
            return;
        }

        form.transform((values) => ({
            title: values.title.trim(),
            amount: total,
            spent_on: values.spent_on,
            paid_by_id: values.paid_by_id,
            split_mode: values.split_mode,
            category: categoryKey,
            notes: values.notes.trim() || null,
            ...(values.receipt ? { receipt: values.receipt } : {}),
            ...(expense && values.remove_receipt && !values.receipt
                ? { remove_receipt: true }
                : {}),
            // A file can't travel in a PATCH, so an edit with one is a POST that says it's a PATCH.
            ...(expense && values.receipt ? { _method: 'patch' } : {}),
            ...(weighted
                ? {
                      weights: members.flatMap((member, index) =>
                          weights[index]
                              ? [{ user_id: member.id, weight: weights[index] }]
                              : [],
                      ),
                  }
                : exact
                  ? {
                        shares: members.flatMap((member, index) =>
                            shares[index]
                                ? [
                                      {
                                          user_id: member.id,
                                          amount: shares[index],
                                      },
                                  ]
                                : [],
                        ),
                    }
                  : { participant_ids: values.participant_ids }),
        }));

        const options = {
            preserveScroll: true,
            ...formSubmitOptions({
                component: 'Mailbox/ExpenseSheet',
                action: expense ? 'expense.update' : 'expense.create',
                isShownField: (key) =>
                    SHOWN_FIELDS.some(
                        (field) => key === field || key.startsWith(`${field}.`),
                    ),
                onSuccess: () => onOpenChange(false),
            }),
        };

        if (expense && data.receipt) {
            form.post(update.url(expense.id), options);
        } else if (expense) {
            form.patch(update.url(expense.id), options);
        } else {
            form.post(store.url(groupId), options);
        }
    };

    const sharesError = errorFor(errors, 'shares');

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={expense ? 'Edit expense' : 'Add an expense'}
            description="Say how much, what for, who paid, and who shares it."
            isDirty={form.isDirty}
            discardTitle="Discard this expense?"
            discardDescription="The details you entered will be lost."
            onSubmit={handleSubmit}
            hint={busy ? null : hint}
            hintId={hintId}
            footer={
                <>
                    {expense && (
                        <SubmitButton
                            type="button"
                            variant="outline"
                            processing={deleting}
                            disabled={busy}
                            busyText="Deleting…"
                            onClick={() => setConfirmingDelete(true)}
                            className="mailbox-btn-neutral mailbox-btn-danger"
                        >
                            Delete
                        </SubmitButton>
                    )}
                    <SubmitButton
                        processing={processing}
                        disabled={disabled}
                        busyText="Saving…"
                        aria-describedby={hint ? hintId : undefined}
                    >
                        {expense ? 'Save' : 'Add expense'}
                    </SubmitButton>
                </>
            }
        >
            <MoneyField
                id="expense-amount"
                label="How much"
                value={data.amount}
                onChange={(value) => setData('amount', value)}
                amount={total}
                error={errors.amount}
            />

            <div>
                <FormField
                    label="What was it for"
                    name="expense-title"
                    error={errors.title}
                    required
                    className="mailbox-form-field"
                >
                    <Input
                        id="expense-title"
                        type="text"
                        maxLength={TITLE_MAX}
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        aria-required="true"
                        placeholder="e.g. Groceries"
                        className="mailbox-field"
                    />
                </FormField>
                <CharCount length={data.title.length} max={TITLE_MAX} />
            </div>

            <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-3">
                <FormField
                    label="Category"
                    name="expense-category"
                    error={errors.category}
                    className="mailbox-form-field"
                >
                    <Select
                        value={category?.key ?? NONE}
                        onValueChange={(key) => {
                            setPicked(true);
                            setData(
                                'category',
                                key === NONE || key === null ? null : key,
                            );
                        }}
                    >
                        <SelectTrigger
                            id="expense-category"
                            className="mailbox-field w-full"
                            aria-invalid={errors.category ? true : undefined}
                        >
                            <CategoryChoice category={category} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE}>
                                <CategoryChoice />
                            </SelectItem>
                            {categories.map((item) => (
                                <SelectItem key={item.key} value={item.key}>
                                    <CategoryChoice category={item} />
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField
                    label="Date"
                    name="expense-date"
                    error={errors.spent_on}
                    className="mailbox-form-field"
                >
                    <Input
                        id="expense-date"
                        type="date"
                        max={today}
                        value={data.spent_on}
                        onChange={(e) => setData('spent_on', e.target.value)}
                        className="mailbox-field"
                    />
                </FormField>
            </div>

            <PersonChoice
                legend="Who paid"
                name="expense-paid-by"
                people={members}
                value={data.paid_by_id}
                onChange={(id) => setData('paid_by_id', id)}
                viewerId={viewerId}
                error={errors.paid_by_id}
            />

            <div>
                <p id={splitLabelId} className="mailbox-field-label">
                    How to split it
                </p>
                <RadioGroup
                    aria-labelledby={splitLabelId}
                    value={data.split_mode}
                    onValueChange={(value) => {
                        const mode = value as SplitMode;

                        // A share typed as "2" means something else as a percent: start over.
                        setData({
                            ...data,
                            split_mode: mode,
                            weights:
                                mode === 'shares'
                                    ? Object.fromEntries(
                                          members.map((member) => [
                                              String(member.id),
                                              '1',
                                          ]),
                                      )
                                    : {},
                        });
                    }}
                    className="flex flex-wrap gap-x-6 gap-y-0"
                >
                    <label className="mailbox-check-label">
                        <RadioGroupItem value="equal" />
                        Equally
                    </label>
                    <label className="mailbox-check-label">
                        <RadioGroupItem value="exact" />
                        By exact amounts
                    </label>
                    <label className="mailbox-check-label">
                        <RadioGroupItem value="shares" />
                        By shares
                    </label>
                    <label className="mailbox-check-label">
                        <RadioGroupItem value="percent" />
                        By percentage
                    </label>
                </RadioGroup>
            </div>

            {weighted ? (
                <fieldset className="mailbox-recipients">
                    <legend className="mailbox-recipients-legend">
                        {data.split_mode === 'percent'
                            ? 'What percentage each person pays'
                            : 'How many shares each person pays'}
                    </legend>
                    <div className="mailbox-expense-shares">
                        {members.map((member, index) => (
                            // A div, not a label: a label would lend its name to the − button.
                            <div
                                key={member.id}
                                className="mailbox-expense-share"
                            >
                                <span className="mailbox-expense-share-who">
                                    <PersonAvatar person={member} size={24} />
                                    {member.id === viewerId
                                        ? 'You'
                                        : member.name}
                                    {preview && weights[index] ? (
                                        <span className="mailbox-field-helper tabular-nums">
                                            {formatMoney(preview[index])}
                                        </span>
                                    ) : null}
                                </span>
                                {data.split_mode === 'shares' ? (
                                    <div className="mailbox-expense-stepper">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="mailbox-btn-neutral"
                                            aria-label={`One share fewer for ${member.id === viewerId ? 'you' : member.name}`}
                                            disabled={
                                                (weights[index] ?? 0) <= 0
                                            }
                                            onClick={() =>
                                                step(
                                                    member.id,
                                                    weights[index],
                                                    -1,
                                                )
                                            }
                                        >
                                            <Minus
                                                size={16}
                                                aria-hidden="true"
                                            />
                                        </Button>
                                        <Input
                                            type="text"
                                            inputMode="numeric"
                                            autoComplete="off"
                                            aria-label={`${member.id === viewerId ? 'Your' : `${member.name}'s`} shares`}
                                            value={
                                                data.weights[member.id] ?? ''
                                            }
                                            onChange={(e) =>
                                                setData('weights', {
                                                    ...data.weights,
                                                    [member.id]: e.target.value,
                                                })
                                            }
                                            placeholder="0"
                                            className="mailbox-field tabular-nums"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="mailbox-btn-neutral"
                                            aria-label={`One share more for ${member.id === viewerId ? 'you' : member.name}`}
                                            disabled={
                                                (weights[index] ?? 0) >=
                                                MAX_SHARES
                                            }
                                            onClick={() =>
                                                step(
                                                    member.id,
                                                    weights[index],
                                                    1,
                                                )
                                            }
                                        >
                                            <Plus
                                                size={16}
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </div>
                                ) : (
                                    <Input
                                        type="text"
                                        inputMode={
                                            data.split_mode === 'percent'
                                                ? 'decimal'
                                                : 'numeric'
                                        }
                                        autoComplete="off"
                                        aria-label={`${member.id === viewerId ? 'Your' : `${member.name}'s`} ${data.split_mode === 'percent' ? 'percentage' : 'shares'}`}
                                        value={data.weights[member.id] ?? ''}
                                        onChange={(e) =>
                                            setData('weights', {
                                                ...data.weights,
                                                [member.id]: e.target.value,
                                            })
                                        }
                                        placeholder="0"
                                        className="mailbox-field tabular-nums"
                                    />
                                )}
                            </div>
                        ))}
                    </div>
                    {percentLeft !== null && !badWeight && (
                        <p className="mailbox-field-helper" aria-live="polite">
                            {percentLeft === 0
                                ? 'Adds up to 100%.'
                                : percentLeft > 0
                                  ? `${percentText(percentLeft)} left to assign.`
                                  : `${percentText(-percentLeft)} over 100%.`}
                        </p>
                    )}
                    {errorFor(errors, 'weights') && (
                        <FieldError className="mailbox-field-error">
                            {errorFor(errors, 'weights')}
                        </FieldError>
                    )}
                </fieldset>
            ) : exact ? (
                <fieldset className="mailbox-recipients">
                    <legend className="mailbox-recipients-legend">
                        What each person owes
                    </legend>
                    <div className="mailbox-expense-shares">
                        {members.map((member) => (
                            <label
                                key={member.id}
                                className="mailbox-expense-share"
                            >
                                <span className="mailbox-expense-share-who">
                                    <PersonAvatar person={member} size={24} />
                                    {member.id === viewerId
                                        ? 'You'
                                        : member.name}
                                </span>
                                <Input
                                    type="text"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    value={data.shares[member.id] ?? ''}
                                    onChange={(e) =>
                                        setData('shares', {
                                            ...data.shares,
                                            [member.id]: e.target.value,
                                        })
                                    }
                                    placeholder="0"
                                    className="mailbox-field tabular-nums"
                                />
                            </label>
                        ))}
                    </div>
                    {leftText && (
                        <p className="mailbox-field-helper" aria-live="polite">
                            {leftText}
                        </p>
                    )}
                    {sharesError && (
                        <FieldError className="mailbox-field-error">
                            {sharesError}
                        </FieldError>
                    )}
                </fieldset>
            ) : (
                <div>
                    <RecipientPicker
                        legend="Split between"
                        members={members}
                        viewerId={viewerId}
                        value={data.participant_ids}
                        onChange={(ids) => setData('participant_ids', ids)}
                        errors={{
                            recipient_ids: errorFor(errors, 'participant_ids'),
                        }}
                    />
                    {eachText && (
                        <p className="mailbox-field-helper" aria-live="polite">
                            {eachText}
                        </p>
                    )}
                </div>
            )}

            <div>
                <FormField
                    label="Notes"
                    name="expense-notes"
                    error={errors.notes}
                    className="mailbox-form-field"
                >
                    <Textarea
                        id="expense-notes"
                        className="mailbox-field"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        rows={3}
                        maxLength={NOTES_MAX}
                        placeholder="Anything worth remembering about it"
                    />
                </FormField>
                <CharCount length={data.notes.length} max={NOTES_MAX} />
            </div>

            <div className="mailbox-form-field">
                <p className="mailbox-field-label">Receipt</p>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="mailbox-btn-neutral"
                        onClick={() => receiptInput.current?.click()}
                    >
                        {hasReceipt ? 'Replace receipt' : 'Add a receipt'}
                    </Button>
                    {hasReceipt && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                setData({
                                    ...data,
                                    receipt: null,
                                    remove_receipt: Boolean(expense?.receipt),
                                })
                            }
                        >
                            Remove
                        </Button>
                    )}
                </div>
                <p className="mailbox-field-helper" aria-live="polite">
                    {data.receipt
                        ? data.receipt.name
                        : hasReceipt
                          ? 'This expense has a receipt.'
                          : 'A photo or a PDF, up to 10 MB.'}
                </p>
                {errors.receipt && (
                    <FieldError className="mailbox-field-error">
                        {errors.receipt}
                    </FieldError>
                )}
                <input
                    ref={receiptInput}
                    type="file"
                    accept={RECEIPT_ACCEPT}
                    className="sr-only"
                    tabIndex={-1}
                    aria-hidden="true"
                    onChange={(e) => {
                        const file = e.target.files?.[0];
                        e.target.value = '';

                        if (file) {
                            setData({
                                ...data,
                                receipt: file,
                                remove_receipt: false,
                            });
                        }
                    }}
                    data-test="expense-receipt-input"
                />
            </div>

            {expense && (
                <ExpenseDeleteDialog
                    expense={expense}
                    open={confirmingDelete}
                    onOpenChange={setConfirmingDelete}
                    onPendingChange={setDeleting}
                    onDeleted={() => onOpenChange(false)}
                />
            )}
        </FormSheet>
    );
}
