<?php

namespace App\MiniApps\Mailbox\Support;

/**
 * What an expense was for. The page draws each with its lucide icon and suggests one from the
 * title through whatcategory, which matches each matcher's emoji and words against its open data.
 * They were measured on labelled household titles: change them only with a before-and-after run,
 * since a word that reads better can match worse.
 * A key is stored on the expense, so never rename one. Retiring one takes a migration that moves
 * its rows, and a retired key is never reused: old activity still names it.
 */
enum ExpenseCategory: string
{
    case EatingOut = 'eating-out';
    case Groceries = 'groceries';
    case Drinks = 'drinks';
    case Shopping = 'shopping';
    case Rent = 'rent';
    case Bills = 'bills';
    case Subscriptions = 'subscriptions';
    case Home = 'home';
    case Travel = 'travel';
    case Fuel = 'fuel';
    case Stays = 'stays';
    case Entertainment = 'entertainment';
    case Experiences = 'experiences';
    case Medicine = 'medicine';
    case School = 'school';
    case Gifts = 'gifts';

    public function label(): string
    {
        return match ($this) {
            self::EatingOut => 'Eating out',
            self::Medicine => 'Health',
            self::School => 'Education',
            default => ucfirst($this->value),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::EatingOut => 'utensils-crossed',
            self::Groceries => 'shopping-basket',
            self::Drinks => 'beer',
            self::Shopping => 'shopping-bag',
            self::Rent => 'house',
            // Not the receipt, which is what an expense with no category shows.
            self::Bills => 'file-text',
            self::Subscriptions => 'tv',
            self::Home => 'sofa',
            self::Travel => 'luggage',
            self::Fuel => 'fuel',
            self::Stays => 'bed-double',
            self::Entertainment => 'ticket',
            self::Experiences => 'ferris-wheel',
            self::Medicine => 'heart-pulse',
            self::School => 'graduation-cap',
            self::Gifts => 'gift',
        };
    }

    /**
     * whatcategory takes one emoji per matcher, so a category merged from several keeps each
     * one's measured emoji and word as its own matcher.
     *
     * @return non-empty-list<array{emoji: string, words: list<string>}>
     */
    private function matchers(): array
    {
        $matcher = fn (string $emoji, string ...$words): array => ['emoji' => $emoji, 'words' => array_values($words)];

        return match ($this) {
            self::EatingOut => [$matcher('🍴', 'Restaurant', 'Cafe')],
            // 🥕, not 🛒: the cart shares its words with Shopping.
            self::Groceries => [$matcher('🥕', 'Groceries')],
            self::Drinks => [$matcher('🍺', 'Drinks')],
            self::Shopping => [$matcher('🛍️', 'Shopping')],
            self::Rent => [$matcher('🏠', 'Rent')],
            // 🧾 keeps "Electricity bill" and "Restaurant bill" from being pulled elsewhere.
            self::Bills => [$matcher('🧾', 'Bills'), $matcher('🔌', 'Electricity'), $matcher('🔥', 'Gas'), $matcher('🛜', 'Internet'), $matcher('📱', 'Recharge')],
            self::Subscriptions => [$matcher('📺', 'Subscriptions')],
            self::Home => [$matcher('🔧', 'Repairs'), $matcher('🛋️', 'Furniture')],
            self::Travel => [$matcher('🚕', 'Taxis'), $matcher('🚌', 'Buses'), $matcher('🚆', 'Train'), $matcher('✈️', 'Flights')],
            self::Fuel => [$matcher('⛽', 'Petrol')],
            self::Stays => [$matcher('🛏️', 'Stays')],
            self::Entertainment => [$matcher('🎟️', 'Entertainment'), $matcher('🎬', 'Cinema')],
            self::Experiences => [$matcher('🎡', 'Outing'), $matcher('🤿')],
            // The emoji alone: a word here pulled in more wrong matches than right ones.
            self::Medicine => [$matcher('💊')],
            self::School => [$matcher('🏫', 'School')],
            self::Gifts => [$matcher('🎁', 'Gifts')],
        };
    }

    /** @return list<array{key: string, label: string, icon: string, matchers: non-empty-list<array{emoji: string, words: list<string>}>}> */
    public static function forPage(): array
    {
        return array_map(
            fn (self $category): array => ['key' => $category->value, 'label' => $category->label(), 'icon' => $category->icon(), 'matchers' => $category->matchers()],
            self::cases(),
        );
    }
}
