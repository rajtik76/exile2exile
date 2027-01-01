<?php

declare(strict_types=1);

use App\Economy\PriceBook;
use App\Economy\PricedItem;
use App\Filter\Action;
use App\Filter\Actions;
use App\Filter\Custom\CustomFilterResult;
use App\Filter\Economy\EconomyFilterBuilder;
use App\Filter\Economy\PriceTierPolicy;
use App\Filter\StyleTheme;
use App\Pob\IconResolver;
use Illuminate\Support\Facades\Storage;

/**
 * Seed just the GGPK base types the economy blocks may name onto the mocked `game-data`
 * disk. The builder gates every emitted `BaseType` through {@see IconResolver::knowsBaseType},
 * so only names present here can leak into a filter - which is exactly what the guard tests
 * below assert. Deliberately absent: poe2scout labels like "Precursor Tablet" that are not
 * real bases.
 */
beforeEach(function () {
    $bases = [
        'Omen of Light', 'Body Rune', 'Mind Rune', 'Stone Rune', 'Iron Rune',
        'Silk Robe', 'Sapphire', 'Verisium Cuffs',
    ];

    fakeGameData([
        'resources/poe2/ggpk/items.json' => array_fill_keys($bases, ['rarity' => 'normal']),
    ]);
});

/** A trivial theme: the economy tests assert block structure, not styling. */
function stubStyleTheme(): StyleTheme
{
    return new class implements StyleTheme
    {
        /** @return list<Action> */
        public function styleFor(int $tier): array
        {
            return [Actions::fontSize(40)];
        }
    };
}

/**
 * At 100ex a Divine, so a highlight starts at 25ex and the loudest at 100ex.
 *
 * @param  list<PricedItem>  $items
 */
function economyFilter(array $items, ?CustomFilterResult $custom = null): string
{
    $book = new PriceBook('Runes of Aldur', [new PricedItem('Divine Orb', 'Divine Orb', 'currency', 'currency', 100.0), ...$items]);
    $blocks = new EconomyFilterBuilder(PriceTierPolicy::default(), new IconResolver)->blocks($book, stubStyleTheme(), null, $custom);

    return implode("\n\n", array_map(static fn ($block): string => $block->render(), $blocks));
}

test('valuable currency and uniques are surfaced and tiered by price', function () {
    $filter = economyFilter([
        new PricedItem('Omen of Light', 'Omen of Light', 'currency', 'runes', 600.0),
        new PricedItem('Body Rune', 'Body Rune', 'currency', 'runes', 30.0),
        new PricedItem('Iron Rune', 'Iron Rune', 'currency', 'runes', 24.0),
        new PricedItem('Temporalis', 'Silk Robe', 'unique', 'armour', 700.0),
    ]);

    expect($filter)
        ->toContain('Show # currency T1')
        ->toContain('BaseType == "Omen of Light"')
        ->toContain('Show # currency T2')
        ->toContain('BaseType == "Body Rune"')
        ->toContain('Show # unique T1')
        ->toContain('BaseType == "Silk Robe"');

    // Below the floor: never surfaced.
    expect($filter)->not->toContain('Iron Rune');
});

test('the same price in Exalted is dear or cheap by what a Divine costs', function () {
    $blocks = static fn (?float $divine): array => new EconomyFilterBuilder(PriceTierPolicy::default(), new IconResolver)->blocks(
        new PriceBook('Runes of Aldur', [
            new PricedItem('Body Rune', 'Body Rune', 'currency', 'runes', 50.0),
            ...($divine === null ? [] : [new PricedItem('Divine Orb', 'Divine Orb', 'currency', 'currency', $divine)]),
        ]),
        stubStyleTheme(),
    );

    expect($blocks(50.0)[0]->render())->toContain('currency T1')
        ->and($blocks(150.0)[0]->render())->toContain('currency T2')
        ->and($blocks(330.0))->toBe([])
        // With no Divine price nothing tells what is dear.
        ->and($blocks(null))->toBe([]);
});

test('a stacking currency is promoted by StackSize to a dearer tier', function () {
    // A 30ex rune stacking to 20: a single one shows at its own tier, a stack of four is
    // promoted to tier 1 (>= 100ex total).
    $items = [
        new PricedItem('Mind Rune', 'Mind Rune', 'currency', 'runes', 30.0, null, 20),
    ];

    expect(economyFilter($items))
        ->toContain('# currency T1 stack x4')
        ->toContain('StackSize >= 4')
        ->toContain('BaseType == "Mind Rune"')
        // The plain per-unit block is still emitted for a single one.
        ->toContain('# currency T2');
});

test('excluded base types are dropped from every block, unique and stack promotion included', function () {
    // The base types of a Custom-hidden category must not resurface anywhere in the
    // overlay: not as a per-unit currency block, not as a StackSize promotion, and not
    // as a unique highlight. Untouched items keep their blocks.
    $items = [
        new PricedItem('Mind Rune', 'Mind Rune', 'currency', 'runes', 30.0, null, 20),
        new PricedItem('Temporalis', 'Silk Robe', 'unique', 'armour', 700.0),
        new PricedItem('Body Rune', 'Body Rune', 'currency', 'runes', 30.0),
    ];

    $filter = economyFilter($items, new CustomFilterResult('', [], ['Mind Rune', 'Silk Robe'], []));

    expect($filter)
        ->not->toContain('Mind Rune')
        ->not->toContain('StackSize')
        ->not->toContain('Silk Robe')
        ->toContain('BaseType == "Body Rune"');
});

test('a substring name from a bare BaseType line hides every per-level variant', function () {
    // poe2scout prices uncut gems per level ("Uncut Support Gem (Level 5)"), while the muted
    // NeverSink block matches them all with one bare `BaseType "Uncut Support Gem"` line.
    // The exclusion mirrors that substring semantic, so the priced variant stays hidden.
    fakeGameData([
        'resources/poe2/ggpk/items.json' => array_fill_keys(
            ['Uncut Support Gem (Level 5)', 'Body Rune'],
            ['rarity' => 'normal'],
        ),
    ]);

    $items = [
        new PricedItem('Uncut Support Gem (Level 5)', 'Uncut Support Gem (Level 5)', 'currency', 'runes', 30.0),
        new PricedItem('Body Rune', 'Body Rune', 'currency', 'runes', 30.0),
    ];

    $filter = economyFilter($items, new CustomFilterResult('', [], [], ['Uncut Support Gem']));

    expect($filter)
        ->not->toContain('Uncut Support Gem (Level 5)')
        ->toContain('BaseType == "Body Rune"');
});

test('orbs and their like are left to NeverSink, alone and in a stack', function () {
    fakeGameData([
        'resources/poe2/ggpk/items.json' => array_fill_keys(
            ['Divine Orb', 'Orb of Transmutation', "Architect's Orb", 'Core Destabiliser', "Vaal Armourer's Infuser", 'Body Rune'],
            ['rarity' => 'normal'],
        ),
    ]);

    $filter = economyFilter([
        new PricedItem('Divine Orb', 'Divine Orb', 'currency', 'currency', 350.0, null, 20),
        new PricedItem('Orb of Transmutation', 'Orb of Transmutation', 'currency', 'currency', 0.2, null, 40),
        // An orb poe2scout files under another category than the basic currency.
        new PricedItem("Architect's Orb", "Architect's Orb", 'currency', 'incursion', 7000.0),
        new PricedItem('Core Destabiliser', 'Core Destabiliser', 'currency', 'incursion', 340.0),
        new PricedItem("Vaal Armourer's Infuser", "Vaal Armourer's Infuser", 'currency', 'vaal', 54.0, null, 20),
        new PricedItem('Body Rune', 'Body Rune', 'currency', 'runes', 350.0),
    ]);

    expect($filter)
        ->not->toContain('Orb')
        ->not->toContain('Core Destabiliser')
        ->not->toContain('Infuser')
        ->toContain('BaseType == "Body Rune"');
});

test('a non-stacking currency gets no StackSize promotion', function () {
    $items = [
        new PricedItem('Mind Rune', 'Mind Rune', 'currency', 'runes', 30.0, null, null),
    ];

    expect(economyFilter($items))->not->toContain('StackSize');
});

test('a unique base is valued at its dearest unique and gated to Rarity Unique', function () {
    $filter = economyFilter([
        new PricedItem('Cheap Jewel', 'Sapphire', 'unique', 'jewel', 2.0),
        new PricedItem('Voices', 'Sapphire', 'unique', 'jewel', 600.0),
    ]);

    // One shared base, valued at its dearest unique (600ex -> T1), gated to Rarity Unique.
    expect($filter)->toMatch('/Show # unique T1\n\tRarity Unique\n\tBaseType == "Sapphire"/');
});

/**
 * Independent oracle: raw GGPK base-type names read straight from the seeded data file, not
 * through {@see IconResolver}, so the guard below isn't just checking the gate against itself.
 *
 * @return array<string, int>
 */
function knownGgpkBaseTypes(): array
{
    $items = json_decode((string) Storage::disk('game-data')->get('resources/poe2/ggpk/items.json'), true);

    return array_flip(array_keys(is_array($items) ? $items : []));
}

test('every emitted BaseType is a real GGPK base, whatever poe2scout labels leak in', function () {
    // A mix of poe2scout labels that are NOT real bases and genuine bases. The guard is
    // generic: it parses every emitted BaseType token and rejects any the GGPK doesn't know,
    // so a future junk label leaking through the sync is caught here, not in-game.
    $filter = economyFilter([
        new PricedItem('Precursor Tablet', 'Precursor Tablet', 'currency', 'runes', 300.0),
        new PricedItem('Abyss Precursor Tablet', 'Abyss Precursor Tablet', 'unique', 'tablet', 300.0),
        new PricedItem('Verisium Cuffs', 'Verisium Cuffs', 'unique', 'armour', 300.0),
        new PricedItem('Body Rune', 'Body Rune', 'currency', 'runes', 30.0),
        new PricedItem('Temporalis', 'Silk Robe', 'unique', 'armour', 700.0),
    ]);

    preg_match_all('/^\tBaseType == (.+)$/m', $filter, $matches);

    $emitted = [];
    foreach ($matches[1] as $line) {
        preg_match_all('/"([^"]+)"/', $line, $names);
        $emitted = [...$emitted, ...$names[1]];
    }

    // Sanity: the real bases did come through, so an empty list can't pass vacuously.
    expect($emitted)->toContain('Body Rune', 'Silk Robe');

    $known = knownGgpkBaseTypes();
    foreach ($emitted as $base) {
        expect(array_key_exists($base, $known))->toBeTrue("emitted a base the game doesn't know: {$base}");
    }
});

test('a base the game does not know is never emitted, so the filter stays loadable', function () {
    // "Precursor Tablet" is a poe2scout economy label, not a real GGPK base type: the game
    // rejects a whole filter that names an unknown base, so it must be dropped entirely.
    $filter = economyFilter([
        new PricedItem('Precursor Tablet', 'Precursor Tablet', 'currency', 'runes', 300.0),
        new PricedItem('Precursor Tablet', 'Precursor Tablet', 'unique', 'tablet', 300.0),
        new PricedItem('Omen of Light', 'Omen of Light', 'currency', 'runes', 600.0),
    ]);

    expect($filter)
        ->not->toContain('Precursor Tablet')
        ->toContain('BaseType == "Omen of Light"');
});
