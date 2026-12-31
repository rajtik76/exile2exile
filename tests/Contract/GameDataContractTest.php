<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\PobName;
use App\Support\GameEra;
use App\Support\TreeDataVersion;
use App\Tree\ClassCatalog;
use App\Tree\TreeIndex;
use Illuminate\Support\Facades\Storage;

/**
 * Runs against REAL extracted GGPK-derived data (no Storage mock). Guards the data
 * contract the app depends on - structure, non-emptiness and that referenced icons exist
 * on disk - so the passive tree and item/gem resolution actually work. CI downloads the
 * served or freshly staged release for this suite (see data-contract.yml).
 */
function gameData(string $path): array
{
    $raw = Storage::disk('game-data')->get($path);

    expect($raw)->not->toBeNull("missing extracted data file: {$path}");

    return json_decode((string) $raw, true);
}

it('serves data that belongs to a configured game era', function () {
    // Every build saved on this data is stamped with its era, so a patch whose
    // prefix is missing from poe.eras must not go live. Map it by hand first.
    $patch = app(TreeDataVersion::class)->current();

    expect(app(GameEra::class)->forPatch($patch))
        ->not->toBeNull("patch {$patch} belongs to no game era; add its prefix to poe.eras");
});

it('publishes a passive tree with nodes and classes', function () {
    $data = gameData('public/tree/current/data.json');

    expect($data['nodes'] ?? [])->toBeArray()->not->toBeEmpty()
        ->and($data['classes'] ?? [])->toBeArray()->not->toBeEmpty();
});

it('publishes the skill atlas frame map with its sheet size', function () {
    $skills = gameData('public/tree/current/assets/skills.json');

    expect($skills['frames'] ?? [])->toBeArray()->not->toBeEmpty()
        ->and($skills['sheet']['w'] ?? 0)->toBeGreaterThan(0)
        ->and($skills['sheet']['h'] ?? 0)->toBeGreaterThan(0);
});

/**
 * The class catalog (classes.json) names every class and ascendancy portrait, and the
 * hub adds the two ring sprites. The extractor skips art it cannot fetch, so an
 * extraction against a half-propagated patch CDN can stage a release with these files
 * silently missing - and a release without classes.json breaks every class label and
 * PoB import. This test is the promotion gate that catches both.
 */
it('ships the class catalog with centre art for every class, every ascendancy and both hub ring sprites', function () {
    $classes = app(ClassCatalog::class)->classes();
    $disk = Storage::disk('game-data');

    $expected = ['ring-static', 'ring-active'];

    foreach ($classes as $class) {
        $expected[] = $class['portrait'];

        // Every playable class carries at least one ascendancy; an empty list here
        // means the loop below would silently check nothing for it.
        expect($class['ascendancies'])->not->toBeEmpty();

        foreach ($class['ascendancies'] as $ascendancy) {
            $expected[] = $ascendancy['portrait'];
        }
    }

    foreach ($expected as $name) {
        $path = "public/tree/current/assets/centre/{$name}.webp";

        expect($disk->exists($path))->toBeTrue("missing centre art: {$path}")
            ->and($disk->size($path))->toBeGreaterThan(0, "empty centre art file: {$path}");
    }
});

it('builds the tree index from the real data', function () {
    $index = app(TreeIndex::class);

    expect($index->nodes())->not->toBeEmpty()
        ->and($index->classes())->not->toBeEmpty();
});

it('ships gem data whose first icon exists on disk', function () {
    $gems = gameData('resources/poe2/ggpk/gems.json');

    expect($gems)->not->toBeEmpty();

    // The extract must have written the icon file the data points at, or the resolver
    // would return null (webPathIfPresent's on-disk check).
    expect((new IconResolver)->gemIcon((string) array_key_first($gems)))
        ->toStartWith('/icons/poe2/')->toEndWith('.png');
});

it('ships item data whose first base icon exists on disk', function () {
    $items = gameData('resources/poe2/ggpk/items.json');

    expect($items)->not->toBeEmpty();
    expect((new IconResolver)->itemIcon((string) array_key_first($items)))
        ->toStartWith('/icons/poe2/')->toEndWith('.png');
});

/**
 * Fixed logical asset paths the frontend references as string literals (the
 * rune/soul-core socket art) - not looked up through any per-entity JSON, so nothing
 * else in this suite would catch one going missing from a release.
 *
 * @see resources/js/components/build/ItemDisplay.tsx
 * @see @poe2-toolkit/rune-extractor's buildSockets.js
 */
it('ships every fixed socket asset the frontend hardcodes', function () {
    $paths = ['ui/rune-socket.png', 'ui/soul-core-socket.png', 'ui/socket-empty.png'];

    $disk = Storage::disk('game-data');

    foreach ($paths as $path) {
        expect($disk->exists("public/icons/poe2/{$path}"))
            ->toBeTrue("missing fixed UI asset: {$path}");
    }
});

/**
 * The tooltip data (tooltip-extractor) and every image it names: the passive and
 * gem tooltip art, the pin button and the anointment items' icons, each written under its
 * `iconFile` name (a DDS path's extension swapped, a sprite name's added).
 *
 * @see resources/js/lib/tooltipData.ts
 */
it('ships the tree tooltip data with every image it names', function () {
    $tooltips = gameData('public/tree/current/tooltips.json');

    expect($tooltips['keywords'] ?? [])->toBeArray()->not->toBeEmpty()
        ->and($tooltips['colours'] ?? [])->toBeArray()->not->toBeEmpty()
        ->and($tooltips['anointments'] ?? [])->toBeArray()->not->toBeEmpty();

    $references = [...array_column($tooltips['anointments'], 'icon')];

    array_walk_recursive($tooltips['art'], function (mixed $sprite) use (&$references): void {
        $references[] = $sprite;
    });

    $disk = Storage::disk('game-data');

    foreach ($references as $reference) {
        $png = preg_replace('/\.dds$/i', '', $reference).'.png';

        expect($disk->exists("public/icons/poe2/{$png}"))
            ->toBeTrue("missing tree tooltip image: {$png}");
    }
});

/**
 * The equipment panel the planner draws its paper doll on (paperdoll-extractor): every
 * slot the planner maps its items to, and every piece of art it names on disk. Without
 * it no planned item shows.
 *
 * @see resources/js/lib/paperdoll.ts
 */
it('ships the paper doll panel with every slot the planner fills and every image it names', function () {
    $panel = gameData('public/tree/current/paperdoll.json');

    expect(array_column($panel['slots'] ?? [], 'id'))->toContain(
        'Weapon1', 'Offhand1', 'Weapon2', 'Offhand2', 'Weapon3', 'Offhand3', 'Helm1', 'BodyArmour1', 'Gloves1', 'Boots1',
        'Belt1', 'Amulet1', 'Ring1', 'Ring2', 'Ring3', 'LifeFlask', 'ManaFlask', 'Charm1', 'Charm2', 'Charm3',
    );

    $references = [$panel['sockets']['ring'] ?? 'missing socket ring'];

    array_walk_recursive($panel, function (mixed $value, string|int $key) use (&$references): void {
        if (in_array($key, ['image', 'image4k'], true)) {
            $references[] = $value;
        }
    });

    $disk = Storage::disk('game-data');

    foreach ($references as $reference) {
        $png = preg_replace('/\.dds$/i', '', (string) $reference).'.png';

        expect($disk->exists("public/icons/poe2/{$png}"))
            ->toBeTrue("missing paper doll image: {$png}");
    }
});

it('gives every base what item-core and the paper doll read, every rune its socket art', function () {
    $items = collect(gameData('resources/poe2/ggpk/items.json'));
    $runes = collect(gameData('resources/poe2/ggpk/runes.json'));
    $bases = $items->filter(fn (array $item): bool => ($item['rarity'] ?? null) !== 'unique' && ($item['inventoryType'] ?? null) !== null);

    expect($bases)->not->toBeEmpty()
        ->and($bases->reject(fn (array $item): bool => is_int($item['socketCap'] ?? null) && is_int($item['qualityCap'] ?? null) && is_array($item['rarities'] ?? null) && is_int($item['width'] ?? null))->keys()->all())->toBe([])
        ->and($items['Metadata/Items/Armours/BodyArmours/FourBodyStr8']['inventoryType'] ?? null)->toBe('BodyArmour')
        ->and($runes->reject(fn (array $rune): bool => array_key_exists('socketArtShown', $rune) && is_array($rune['slotFlags'] ?? null))->keys()->all())->toBe([]);
});

it('names the stats of the passives that change what a character equips', function () {
    $statIds = collect(gameData('public/tree/current/data.json')['nodes'])->flatMap(fn (array $node): array => $node['statIds'] ?? []);

    expect($statIds)->toContain('keystone_giants_blood', 'enable_ring_slot_3', 'enable_third_weapon_set');
});

/**
 * Every gem whose data claims a hoverImage must have the actual file on disk -
 * checked directly against the disk rather than through IconResolver::gemHoverImage,
 * since that method silently falls back to the game's generic art when the specific
 * file is missing, which would mask exactly the regression this test exists to catch.
 */
it('ships every gem hoverImage path the data points at', function () {
    $gems = gameData('resources/poe2/ggpk/gems.json');
    $disk = Storage::disk('game-data');

    $withHoverImage = 0;

    foreach ($gems as $id => $gem) {
        $hoverImage = $gem['hoverImage'] ?? null;

        if ($hoverImage === null) {
            continue;
        }

        $withHoverImage++;

        expect($disk->exists("public/icons/poe2/{$hoverImage}"))
            ->toBeTrue("gem {$id} points at a hoverImage that does not exist on disk: {$hoverImage}");
    }

    // Coverage is genuinely sparse (see IconResolver::gemHoverImage's own doc), but
    // some gems on the current patch do carry one - if this hits zero, the check
    // above is vacuous and the extractor likely stopped populating the field.
    expect($withHoverImage)->toBeGreaterThan(0);
});

it('ships an image for every gem, its item art where it has no skill icon', function () {
    $gems = gameData('resources/poe2/ggpk/gems.json');
    $resolver = new IconResolver;

    $withoutIcon = 0;

    foreach ($gems as $id => $gem) {
        if (($gem['icon'] ?? null) === null) {
            $withoutIcon++;
        }

        expect($resolver->gemIcon((string) $id))->not->toBeNull("gem {$id} has no image on disk");
    }

    // Some lineage supports have no skill icon; if none are left the item-art
    // fallback above is no longer exercised by the real data.
    expect($withoutIcon)->toBeGreaterThan(0);
});

it('passes a gem reference the extractor entries tooltip-core draws it from', function () {
    $gems = gameData('resources/poe2/ggpk/gems.json');
    $requirements = gameData('resources/poe2/ggpk/gem_requirements.json')['Metadata/Items/Gems/SkillGemIceNova']['levels'];
    $iceNova = (new IconResolver)->resolveReference('gem', 'Metadata/Items/Gems/SkillGemIceNova');

    expect($iceNova['gem']['name'] ?? null)->toBe($gems['Metadata/Items/Gems/SkillGemIceNova']['name'])
        ->and($iceNova['gem']['kind'] ?? null)->toBe('active')
        ->and($iceNova['requirement']['levels'][20] ?? null)->toBe($requirements['20'])
        ->and($iceNova['scaling']['range']['to'] ?? null)->toBe(20);
});

it('gives every gem a natural max level, 1 for a support', function () {
    $gems = gameData('resources/poe2/ggpk/gems.json');

    foreach ($gems as $id => $gem) {
        expect($gem['maxLevel'] ?? null)->toBeInt("gem {$id} has no maxLevel")->toBeGreaterThanOrEqual(1);

        if ($gem['kind'] === 'support') {
            expect($gem['maxLevel'])->toBe(1, "support {$id} reaches past level 1");
        }
    }

    expect($gems['Metadata/Items/Gems/SkillGemIceNova']['maxLevel'])->toBe(20);
});

it('ranges a multi-level gem across its levels and leaves a support at one level', function () {
    $resolver = new IconResolver;

    $iceNova = $resolver->gemScaling('Metadata/Items/Gems/SkillGemIceNova');
    $fireball = $resolver->gemScaling('Metadata/Items/Gem/SkillGemFireball');

    expect($iceNova['range']['to'] ?? null)->toBe(20)
        ->and($iceNova['range']['stats'] ?? [])->toContain('Deals (6-131) to (8-196) Cold Damage')
        ->and(array_column($iceNova['range']['additionalStatSets'] ?? [], 'label'))->toBe(['Cold-Infused'])
        ->and($resolver->gemScaling('Metadata/Items/Gems/SkillGemArc')['range']['stats'] ?? [])->toContain('Deals (1-31) to (20-585) Lightning Damage')
        ->and(array_column($fireball['range']['additionalStatSets'] ?? [], 'label'))->toBe(['Explosion', 'Firebolts'])
        ->and($resolver->gemScaling('Metadata/Items/Gem/SupportGemArbitersReach'))->not->toHaveKey('range');
});

it('writes gem costs, support multipliers and quality ranges the way the game does', function () {
    $resolver = new IconResolver;

    $volcano = $resolver->gemScaling('Metadata/Items/Gems/SkillGemVolcano')['levels'][0]['costs'] ?? [];
    $acceleration = $resolver->gemScaling('Metadata/Items/Gems/SupportGemAcceleration')['levels'][0] ?? [];

    expect(array_column($volcano, 'resource'))->toBe(['Mana', 'ManaPerMinute'])
        ->and($volcano[1]['text'] ?? null)->toEndWith('Mana per second')
        ->and($acceleration['costMultiplier'] ?? null)->toBe(120)
        ->and($acceleration)->toHaveKey('reservationMultiplier', null)
        ->and($resolver->gemScaling('Metadata/Items/Gems/SkillGemArc')['qualityRange'] ?? [])->toBe(['Chains +(0-2) times']);
});

it('keeps a curse level limit at the level it is shown on, in its place', function () {
    expect((new IconResolver)->gemScaling('Metadata/Items/Gems/SkillGemTemporalChains')['range']['stats'][1] ?? null)
        ->toBe('Curse does not apply to enemies above level 20');
});

it('names support families and skill weapon requirements', function () {
    $resolver = new IconResolver;

    expect(array_column($resolver->resolveReference('gem', 'Metadata/Items/Gems/SupportGemExpand')['gem']['families'] ?? [], 'name'))->toBe(['Seal', 'Increased Area of Effect'])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemLeapSlam')['gem']['weaponRequirement']['text'] ?? null)->toBe('One Hand Mace, Two Hand Mace');
});

it('carries the skill types and support rules the support boxes read', function () {
    $resolver = new IconResolver;

    $chargedMarkTrigger = $resolver->gemScaling('Metadata/Items/Gems/SupportGemChargedMark')['grantedSkills'][0]['skillTypes']['types'] ?? [];

    expect($resolver->resolveReference('gem', 'Metadata/Items/Gem/SupportGemStripAway')['gem']['supportRule']['requires'] ?? null)->toBe(['Hit', 'Spell', 'DamageOverTime', 'Attack'])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gem/SkillGemFreezingMark')['gem']['skillTypes']['types'] ?? [])->toContain('Mark')->not->toContain('Hit')
        ->and($chargedMarkTrigger)->toContain('Hit');
});

it('carries the attribute a support gem takes from the support requirements', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'Metadata/Items/Gems/SupportGemIceBite')['gem']['supportRequirement'] ?? null)->toBe(['str' => 0, 'dex' => 0, 'int' => 5])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemIceNova')['gem'])->toHaveKey('supportRequirement', null);
});

/**
 * The skills window (skillpanel-extractor) with every image it names, how many Kalguuran
 * supports a character may socket, and what gem-core reads of a gem.
 *
 * @see resources/js/lib/skillSlots.ts
 */
it('ships the skills window with every image it names and what its rules read of a gem', function () {
    $window = gameData('public/tree/current/skillpanel.json');
    $references = [];

    array_walk_recursive($window, function (mixed $value) use (&$references): void {
        if (is_string($value) && str_starts_with($value, 'Art/')) {
            $references[] = $value;
        }
    });

    expect($references)->not->toBeEmpty();

    foreach ($references as $reference) {
        expect(Storage::disk('game-data')->exists("public/icons/poe2/{$reference}.png"))
            ->toBeTrue("missing skills window image: {$reference}");
    }

    $limits = gameData('public/tree/current/kalguuran-support-limits.json');
    $resolver = new IconResolver;
    $lineage = $resolver->resolveReference('gem', 'Metadata/Items/Gem/SupportGemDiallasDesire')['gem'];

    expect(array_column($limits, 'count', 'level')[80] ?? 0)->toBeGreaterThan(0)
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemIceNova')['gem'])->toMatchArray(['type' => 'active', 'maxSupportSockets' => 5, 'socketArt' => null])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemIceNova')['gem']['origins'])->toContain('uncut')
        ->and($lineage['socketArt']['item'] ?? null)->toStartWith('/icons/poe2/');
});

it('tells which ascendancy grants a skill, and its sockets by the level of the skill', function () {
    $resolver = new IconResolver;

    expect(array_column(gameData('public/tree/current/granted-skill-sockets.json'), 'count', 'level'))->toBe([1 => 2, 10 => 3, 15 => 4, 20 => 5])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemExsanguinate')['gem']['ascendancies'])->toBe([['id' => 'Witch2', 'name' => 'Blood Mage']])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gem/SkillGemAscendancyLifeRemnants')['gem']['ascendancies'])->toBe([['id' => 'Witch2', 'name' => 'Blood Mage']])
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemIceNova')['gem']['ascendancies'])->toBe([]);
});

it('names the gem each ascendancy passive grants', function () {
    $resolver = new IconResolver;
    $skills = gameData('public/tree/current/ascendancy-skills.json');
    $gems = array_filter(array_merge(...array_map(
        static fn (array $skill): array => isset($skill['options']) ? array_column($skill['options'], 'gem') : [$skill['gem']],
        $skills,
    )));

    expect(array_column($skills, 'gem', 'node'))->toMatchArray([8415 => 'Metadata/Items/Gem/SkillGemAscendancyLifeRemnants', 26282 => 'Metadata/Items/Gems/SkillGemExsanguinate']);

    foreach (array_unique($gems) as $gem) {
        expect($resolver->resolveReference('gem', $gem))->not->toBeNull("unknown gem: {$gem}");
    }
});

it('offers no gem the game no longer hands out, yet still resolves it for a plan', function () {
    $resolver = new IconResolver;
    $offered = static fn (string $query): array => array_column($resolver->searchReferences($query, ['gem']), 'id');

    expect($offered('Ballistics'))->not->toContain('Metadata/Items/Gems/SupportGemAccelerationThree')
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SupportGemAccelerationThree'))->not->toBeNull()
        ->and($offered('Ice Nova'))->toContain('Metadata/Items/Gems/SkillGemIceNova');
});

it('tells apart the weapon default attacks sharing a name', function () {
    $variants = array_column((new IconResolver)->searchReferences('Axe Slash', ['gem']), 'variant', 'id');

    expect($variants)->toMatchArray([
        'Metadata/Items/Gem/SkillGemPlayerDefault1HAxe' => 'One Hand Axe',
        'Metadata/Items/Gem/SkillGemPlayerDefaultAxeAxe' => 'Dual wield',
        'Metadata/Items/Gem/SkillGemPlayerDefault2HAxe' => 'Two Hand Axe',
    ]);
});

it('carries the level a lineage support requires', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'Metadata/Items/Gem/SupportGemSeraphsHeart')['gem']['req']['level'] ?? null)->toBe(65);
});

it('lists the skills a gem grants in the order the game shows them', function () {
    $resolver = new IconResolver;
    $names = static function (string $gemId) use ($resolver): array {
        $scaling = $resolver->gemScaling($gemId);
        $granted = $scaling['grantedSkills'] ?? [];

        return array_map(
            static fn (int $index): ?string => $index === 0 ? 'main' : ($granted[$index - 1]['name'] ?? null),
            $scaling['displayOrder'] ?? [],
        );
    };

    expect($names('Metadata/Items/Gem/SkillGemArcaneParry'))->toBe(['main', 'Arcane Wave'])
        ->and($names('Metadata/Items/Gems/SkillGemWolfPounce'))->toBe(['main', "Predator's Mark", 'Summon Wolf', null])
        ->and($names('Metadata/Items/Gem/SkillGemBlackPowderBlitz'))->toBe(['Black Powder Blitz', 'main']);
});

it('scales attack speed, time and damage per level, a stat set its own damage', function () {
    $resolver = new IconResolver;

    $leapSlam = $resolver->gemScaling('Metadata/Items/Gems/SkillGemLeapSlam')['levels'][8];
    $shieldCharge = $resolver->gemScaling('Metadata/Items/Gems/SkillGemShieldCharge')['levels'][8];

    expect($leapSlam['attackDamage'] ?? null)->toEqual(212)
        ->and($shieldCharge['attackDamage'] ?? null)->toEqual(55)
        ->and($shieldCharge['attackTime'] ?? null)->toEqual(0.6)
        ->and(array_column($shieldCharge['additionalStatSets'] ?? [], 'attackDamage', 'label'))->toEqual(['Collision' => 131]);
});

it('shows gem tiers, stored uses and flavour text the way the game does', function () {
    $resolver = new IconResolver;

    $grenade = $resolver->gemScaling('Metadata/Items/Gem/SkillGemExplosiveGrenade')['levels'][0];

    expect($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemArc')['gem']['tier'] ?? null)->toBe(5)
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gems/SkillGemBladeVortex')['gem']['tier'] ?? null)->toBe(11)
        ->and($grenade['cooldown'] ?? null)->toEqual(5)
        ->and($grenade['storedUses'] ?? null)->toBe(3)
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gem/SupportGemArbitersReach')['gem']['flavourText'] ?? null)
        ->toStartWith('"They designed our salvation.')
        ->and($resolver->resolveReference('gem', 'Metadata/Items/Gem/SupportGemAhuanasAid')['gem']['flavourText'] ?? null)
        ->toStartWith('There is no battle you must face alone.');
});

it("ranges a skill's header values across its levels, granted skills and stat sets included", function () {
    $resolver = new IconResolver;

    $shieldCharge = $resolver->gemScaling('Metadata/Items/Gems/SkillGemShieldCharge')['range'];
    $grenade = $resolver->gemScaling('Metadata/Items/Gem/SkillGemExplosiveGrenade')['range'];

    expect(array_column($resolver->gemScaling('Metadata/Items/Gems/SkillGemArc')['range']['costs'] ?? [], 'text'))->toBe(['(8-81) Mana'])
        ->and($shieldCharge['attackDamage'] ?? null)->toEqual(['from' => 30, 'to' => 94])
        ->and($shieldCharge['attackTime'] ?? null)->toEqual(['from' => 0.6, 'to' => 0.6])
        ->and($shieldCharge['additionalStatSets'][0]['attackDamage'] ?? null)->toEqual(['from' => 70, 'to' => 254])
        ->and($resolver->gemScaling('Metadata/Items/Gem/SkillGemArcaneParry')['grantedSkills'][0]['range']['attackDamage'] ?? null)->toEqual(['from' => 110, 'to' => 398])
        ->and($grenade['cooldown'] ?? null)->toEqual(['from' => 5, 'to' => 5])
        ->and($grenade['storedUses'] ?? null)->toEqual(['from' => 3, 'to' => 3]);
});

it('converts stat values the game shows converted', function () {
    $blades = collect((new IconResolver)->gemScaling('Metadata/Items/Gems/SkillGemBladeVortex')['range']['additionalStatSets'] ?? [])->firstWhere('label', 'Blades');

    expect($blades['stats'] ?? [])->toContain('Blades orbit you every 0.67 seconds');
});

it('adds one to a tree stat the game shows that way', function () {
    $mhachasGift = gameData('public/tree/current/data.json')['nodes']['4367'] ?? [];

    expect($mhachasGift['stats'][0] ?? '')->toStartWith('Dodging can expend up to 3 Owl Feathers');
});

it('breaks multi-line mod and implicit text with real line breaks, never a literal \n', function () {
    $literal = '\\n';

    $modLines = collect(gameData('resources/poe2/ggpk/mods.json'))->flatMap(fn (array $mod): array => $mod['stats'] ?? []);
    $implicitLines = collect(gameData('resources/poe2/ggpk/implicit_mods.json'))->flatMap(fn (array $mod): array => $mod['stats'] ?? []);

    expect($modLines->filter(fn (string $line): bool => str_contains($line, $literal))->all())->toBe([])
        ->and($implicitLines->filter(fn (string $line): bool => str_contains($line, $literal))->all())->toBe([])
        ->and($modLines->contains(fn (string $line): bool => str_contains($line, "\n")))->toBeTrue();
});

it('files every item under the gear category the app\'s slots filter on', function () {
    $items = collect(gameData('resources/poe2/ggpk/items.json'));
    $gearClasses = ['Body Armour', 'Helmet', 'Gloves', 'Boots', 'Amulet', 'Ring', 'Belt', 'One Hand Mace', 'Two Hand Sword', 'Bow', 'Sceptre', 'LifeFlask', 'UtilityFlask'];

    expect($items->reject(fn (array $item): bool => array_key_exists('gearCategory', $item))->keys()->all())->toBe([])
        ->and($items->filter(fn (array $item): bool => in_array($item['itemClass'] ?? null, $gearClasses, true) && ! is_string($item['gearCategory']))->keys()->all())->toBe([])
        ->and($items->filter(fn (array $item): bool => ($item['rarity'] ?? null) === 'unique' && $item['gearCategory'] !== ($item['category'] ?? null))->keys()->all())->toBe([]);
});

it("ships the mod of every base's implicit and the descriptions mods and augments are written through", function () {
    $implicitMods = gameData('resources/poe2/ggpk/implicit_mods.json');
    $implicitIds = collect(gameData('resources/poe2/ggpk/items.json'))->flatMap(fn (array $item): array => $item['implicits'] ?? [])->unique();
    $descriptions = gameData('public/tree/current/stat-descriptions.json');

    expect($implicitIds->reject(fn (string $id): bool => isset($implicitMods[$id]))->all())->toBe([])
        ->and(collect($implicitMods)->reject(fn (array $mod): bool => count($mod['statsMarkup'] ?? []) === count($mod['stats']))->keys()->all())->toBe([])
        ->and($descriptions)->toHaveCount(2)
        ->and($descriptions[0]['stats']['base_maximum_life'] ?? null)->toBeInt()
        ->and($descriptions[1]['stats']['base_fire_damage_resistance_%'] ?? null)->toBeInt();
});

it('ships the tier ladders the advanced item view counts an affix\'s tier over', function () {
    $ladders = gameData('public/tree/current/mod-ladders.json');

    expect($ladders)->not->toBeEmpty()
        ->and($ladders['IncreasedMana1'] ?? null)->toHaveKeys(['domain', 'generationType', 'group', 'level', 'spawnWeights']);
});

it('ships the bones the server and the browser check a desecrated mod by', function () {
    $bones = gameData('resources/poe2/ggpk/bones.json');
    $classes = collect(gameData('resources/poe2/ggpk/items.json'))->pluck('itemClass')->unique();

    expect($bones)->not->toBeEmpty()
        ->and($bones[0])->toHaveKeys(['itemClasses', 'maxItemLevel', 'minModLevel', 'tag'])
        ->and(gameData('public/tree/current/bones.json'))->toBe($bones)
        ->and(collect($bones)->firstWhere('name', 'Altered Collarbone')['tag'] ?? null)->toBe('breach_desecration')
        ->and(collect($bones)->flatMap(fn (array $bone): array => $bone['itemClasses'])->unique()->diff($classes)->all())->toBe([]);
});

it("writes a skill's quality bonus per level with the skill's own values in it", function () {
    $resolver = new IconResolver;

    $arcticArmour = $resolver->gemScaling('Metadata/Items/Gems/SkillGemArcticArmour');
    $predatorsMark = collect($resolver->gemScaling('Metadata/Items/Gems/SkillGemWolfPounce')['grantedSkills'] ?? [])->firstWhere('name', "Predator's Mark");

    expect($arcticArmour['qualityRange'] ?? [])->toBe(['Gains a Stage every 0.73 seconds, up to a maximum of (0-1) Stages'])
        ->and($arcticArmour['levels'][0]['qualityRange'] ?? [])->toBe(['Gains a Stage every 1.25 seconds, up to a maximum of (0-1) Stages'])
        ->and($resolver->gemScaling('Metadata/Items/Gems/SkillGemLiguriumSelfSacrificePlayer')['qualityRange'][0] ?? '')->toEndWith('over 4 seconds')
        ->and($predatorsMark['qualityRange'] ?? [])->toBe(['Marked target takes (0-1)% increased damage for each of its enemies within 6 metres of it, up to (0-15)%']);
});

it('has no two names Path of Building would write alike', function () {
    foreach (['items', 'runes'] as $file) {
        // Several bases share a name.
        $names = array_unique(array_column(gameData("resources/poe2/ggpk/{$file}.json"), 'name'));

        expect(count(array_unique(array_map(PobName::of(...), $names))))->toBe(count($names), "names of {$file} differ in diacritics alone");
    }
});

it('ships the unique list and the mods unique definitions name', function () {
    $uniques = gameData('resources/poe2/ggpk/uniques.json');
    $mods = gameData('resources/poe2/ggpk/unique_mods.json');

    expect($uniques)->not->toBeEmpty()
        ->and($uniques[0])->toHaveKeys(['id', 'name'])
        ->and($mods)->not->toBeEmpty()
        ->and(reset($mods))->toHaveKeys(['domain', 'generationType', 'stats', 'rolls']);
});
