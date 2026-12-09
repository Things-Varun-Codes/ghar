<?php

namespace App\MiniApps\Mailbox\Support;

/**
 * The arithmetic of shared expenses, on whole minor units and with no database, so every rule
 * about who owes what can be tested on its own.
 */
final class ExpenseMath
{
    /**
     * Everyone gets the floor; the units left over go one each, starting at ($expenseId mod n)
     * among the participants in id order, so the same person isn't always the one paying more.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int> user id => share
     */
    public static function equalShares(int $amount, array $userIds, int $expenseId): array
    {
        $ids = array_values(array_unique($userIds));
        sort($ids);
        $n = count($ids);

        if ($n === 0) {
            return [];
        }

        $shares = array_fill_keys($ids, intdiv($amount, $n));

        for ($k = 0; $k < $amount % $n; $k++) {
            $shares[$ids[($expenseId + $k) % $n]]++;
        }

        return $shares;
    }

    /**
     * Shares in proportion to whole-number weights: everyone gets the floor of their part, and
     * the units left over go one each to the largest remainders, ties taken from ($expenseId mod
     * n) on among the weighted people in id order, as in equalShares.
     *
     * @param  array<int, int>  $weights  user id => weight, each at least 1
     * @return array<int, int> user id => share
     */
    public static function weightedShares(int $amount, array $weights, int $expenseId): array
    {
        ksort($weights);
        $total = array_sum($weights);

        if ($total <= 0) {
            return [];
        }

        $ids = array_keys($weights);
        $n = count($ids);
        $shares = [];
        $remainders = [];

        foreach ($weights as $userId => $weight) {
            $shares[$userId] = intdiv($amount * $weight, $total);
            $remainders[$userId] = ($amount * $weight) % $total;
        }

        // Rotated so the tie-break starts at the expense id, then a stable sort by remainder.
        $start = $expenseId % $n;
        $order = [...array_slice($ids, $start), ...array_slice($ids, 0, $start)];
        usort($order, fn (int $a, int $b): int => $remainders[$b] <=> $remainders[$a]);

        $left = $amount - array_sum($shares);

        for ($k = 0; $k < $left; $k++) {
            $shares[$order[$k]]++;
        }

        return $shares;
    }

    /**
     * A short list of payments that clears the nets. Debtors and creditors each stand in user id
     * order and are paired off down the two lines, moving on from whoever reaches zero, so there
     * are at most n - 1 payments and the same nets always give the same ones. Each payment is where
     * a debtor's stretch of one line overlaps a creditor's stretch of the other, which is why
     * making one of them, in full or in part, leaves every other payment as it was.
     *
     * @param  array<int, int>  $nets
     * @return list<array{from: int, to: int, amount: int}>
     */
    public static function simplify(array $nets): array
    {
        ksort($nets);
        $debtors = array_filter($nets, fn (int $net): bool => $net < 0);
        $creditors = array_filter($nets, fn (int $net): bool => $net > 0);
        $payments = [];

        while ($debtors !== [] && $creditors !== []) {
            $debtor = array_key_first($debtors);
            $creditor = array_key_first($creditors);
            $amount = min(-$debtors[$debtor], $creditors[$creditor]);
            $payments[] = ['from' => $debtor, 'to' => $creditor, 'amount' => $amount];

            if (($debtors[$debtor] += $amount) === 0) {
                unset($debtors[$debtor]);
            }

            if (($creditors[$creditor] -= $amount) === 0) {
                unset($creditors[$creditor]);
            }
        }

        return $payments;
    }
}
