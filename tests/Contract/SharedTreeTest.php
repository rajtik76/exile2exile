<?php

use App\Models\SharedTree;
use App\Rules\LiveGameEra;
use App\Services\TreeSnapshots;
use App\Support\GameEra;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * A valid allocation payload. Node ids are real entries in the current tree, so
 * the integrity check in ShareTreeRequest passes.
 */
function shareableBuild(array $overrides = []): array
{
    return array_merge([
        'className' => 'Witch',
        'ascendId' => 'Witch1',
        'allocated' => [4, 16, 30],
        'attributeChoices' => [4 => 'int'],
        'jewels' => [],
        'treeVersion' => '0_5',
    ], $overrides);
}

/** A saved tree with its edit token minted, as the store action creates them. */
function makeSharedTree(array $overrides = []): SharedTree
{
    return SharedTree::create(array_merge([
        'slug' => Str::random(12),
        'edit_token' => Str::random(64),
        'build' => shareableBuild(),
    ], $overrides));
}

/** A share from before the edit flow existed: no token, read-only forever. */
function makeLegacyBuild(array $overrides = []): SharedTree
{
    return makeSharedTree(array_merge(['edit_token' => null], $overrides));
}

/*
 * Saving - every save mints its own row, edit token and unlocked session.
 */

test('saving a tree stores it, unlocks the session and redirects to the editor without a token in the url', function () {
    $response = $this->post(route('shared.store'), shareableBuild());

    $shared = SharedTree::sole();

    $response->assertRedirect(route('shared.edit', ['sharedTree' => $shared->slug]));

    expect($shared->build->className)->toBe('Witch')
        ->and($shared->build->ascendId)->toBe('Witch1')
        ->and($shared->build->allocation->allocated)->toBe([4, 16, 30])
        ->and($shared->edit_token)->not->toBeNull()
        ->and(strlen((string) $shared->edit_token))->toBe(64)
        // The author lands straight in the editor: the session already holds
        // the verified token, and the redirect URL never carries it.
        ->and(session($shared->unlockSessionKey()))->toBe($shared->edit_token);
});

test('the editor is told of the first save once, not of the visits after it', function () {
    $this->post(route('shared.store'), shareableBuild());
    $editor = route('shared.edit', ['sharedTree' => SharedTree::sole()->slug]);

    $this->get($editor)->assertInertia(fn (AssertableInertia $page) => $page->hasFlash('firstSave', true));
    $this->get($editor)->assertInertia(fn (AssertableInertia $page) => $page->missingFlash('firstSave'));
});

test('identical trees no longer collapse to one row - each save owns its link and token', function () {
    // Shares used to be content-addressed, but an editable row belongs to whoever
    // holds its token: two authors saving the same tree must never converge on
    // the same link (the second would inherit the first author's edit rights).
    $this->post(route('shared.store'), shareableBuild());
    $this->post(route('shared.store'), shareableBuild());

    $builds = SharedTree::all();

    expect($builds)->toHaveCount(2)
        ->and($builds[0]->slug)->not->toBe($builds[1]->slug)
        ->and($builds[0]->edit_token)->not->toBe($builds[1]->edit_token);
});

test('saving stores weapon-set assignments', function () {
    $this->post(route('shared.store'), shareableBuild([
        'weaponSets' => [4 => 3, 16 => 1, 30 => 2],
    ]));

    expect(SharedTree::sole()->build->allocation->weaponSets)->toBe([4 => 3, 16 => 1, 30 => 2]);
});

test('a weapon set on an unallocated node is dropped', function () {
    // 999 is not in `allocated`, so its assignment must not be stored.
    $this->post(route('shared.store'), shareableBuild([
        'allocated' => [4, 16, 30],
        'weaponSets' => [30 => 1, 999 => 2],
    ]));

    expect(SharedTree::sole()->build->allocation->weaponSets)->toBe([30 => 1]);
});

test('an invalid weapon set value is rejected', function () {
    $this->postJson(route('shared.store'), shareableBuild(['weaponSets' => [30 => 4]]))
        ->assertInvalid(['weaponSets.30']);

    expect(SharedTree::count())->toBe(0);
});

test('saving keeps variant picks of allocated nodes only', function () {
    $this->post(route('shared.store'), shareableBuild([
        'allocated' => [4, 16, 30],
        'variantChoices' => [16 => 57253, 999 => 12795],
    ]));

    expect(SharedTree::sole()->build->allocation->variantChoices)->toBe([16 => 57253]);
});

test('a non-positive variant pick is rejected', function () {
    $this->postJson(route('shared.store'), shareableBuild(['variantChoices' => [16 => 0]]))
        ->assertInvalid(['variantChoices.16']);

    expect(SharedTree::count())->toBe(0);
});

test('a build allocating a node outside the tree is rejected', function () {
    $this->postJson(route('shared.store'), shareableBuild(['allocated' => [999999999]]))
        ->assertInvalid(['allocated']);

    expect(SharedTree::count())->toBe(0);
});

test('a save without a class is rejected', function () {
    $this->postJson(route('shared.store'), shareableBuild(['className' => '']))
        ->assertInvalid(['className']);
});

/*
 * The read-only viewer - and what it must never leak.
 */

test('the viewer renders a shared build by its slug and never exposes the edit token', function () {
    $shared = makeSharedTree(['slug' => 'abc123XYZ789']);

    $this->get(route('shared.show', $shared))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree/shared')
            ->where('slug', 'abc123XYZ789')
            ->where('build.className', 'Witch')
            ->where('build.ascendId', 'Witch1')
            ->missing('editToken')
        )
        // The secret must not appear anywhere in the page payload.
        ->assertDontSee($shared->edit_token);
});

test('a legacy pre-token share still renders in the viewer', function () {
    $shared = makeLegacyBuild();

    $this->get(route('shared.show', $shared))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree/shared')
            ->where('build.className', 'Witch')
        );
});

test('the json document never exposes the edit token', function () {
    $shared = makeSharedTree();

    $this->get(route('shared.json', ['slug' => $shared->slug]))
        ->assertOk()
        ->assertDontSee($shared->edit_token);
});

test('viewing a shared build records the visit', function () {
    $shared = makeSharedTree();

    expect($shared->last_viewed_at)->toBeNull();

    $this->get(route('shared.show', $shared))->assertOk();

    expect($shared->fresh()->last_viewed_at)->not->toBeNull();
});

test('an unknown slug 404s', function () {
    $this->get('/t/does-not-exist')->assertNotFound();
});

/*
 * The editor gate - the unlock form guards the edit page.
 */

test('the editor shows the unlock form until the session is unlocked', function () {
    $shared = makeSharedTree();

    $this->get(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree/unlock')
            ->where('slug', $shared->slug)
            ->where('className', 'Witch')
            ->missing('editToken')
        )
        // The locked gate must not carry the secret anywhere in its payload.
        ->assertDontSee($shared->edit_token);
});

test('the editor renders once the session is unlocked, with the token exposed only to its author', function () {
    $shared = makeSharedTree();

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->get(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree')
            ->where('mode', 'edit')
            ->where('slug', $shared->slug)
            ->where('editToken', $shared->edit_token)
            ->where('initialBuild.className', 'Witch')
            ->where('initialBuild.allocated', [4, 16, 30])
        );
});

test('a stale unlock does not open the editor after the token rotated', function () {
    $shared = makeSharedTree();

    $this->withSession([$shared->unlockSessionKey() => 'stale-token'])
        ->get(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('tree/unlock'));
});

test('a legacy share has no editor and bounces to the viewer', function () {
    $shared = makeLegacyBuild();

    $this->get(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->assertRedirect(route('shared.show', ['sharedTree' => $shared->slug]));
});

test('an unknown slug has no editor', function () {
    $this->get('/t/doesnotexist/edit')->assertNotFound();
});

/*
 * Unlocking - the token travels once, in the POST body.
 */

test('unlock verifies the token in the body and opens the editor', function () {
    $shared = makeSharedTree();

    $this->post(route('shared.unlock', ['sharedTree' => $shared->slug]), ['token' => $shared->edit_token])
        ->assertRedirect(route('shared.edit', ['sharedTree' => $shared->slug]));

    expect(session($shared->unlockSessionKey()))->toBe($shared->edit_token);
});

test('unlock requires a token', function () {
    $shared = makeSharedTree();

    $this->from(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->post(route('shared.unlock', ['sharedTree' => $shared->slug]), [])
        ->assertSessionHasErrors('token');

    expect(session($shared->unlockSessionKey()))->toBeNull();
});

test('unlock rejects a wrong token without unlocking', function () {
    $shared = makeSharedTree();

    $this->from(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->post(route('shared.unlock', ['sharedTree' => $shared->slug]), ['token' => 'wrong'])
        ->assertSessionHasErrors('token');

    expect(session($shared->unlockSessionKey()))->toBeNull();
});

test('unlock hard-locks after three wrong tokens', function () {
    $shared = makeSharedTree();

    foreach (range(1, 3) as $attempt) {
        $this->from(route('shared.edit', ['sharedTree' => $shared->slug]))
            ->post(route('shared.unlock', ['sharedTree' => $shared->slug]), ['token' => 'wrong'])
            ->assertSessionHasErrors('token');
    }

    // Even the right token bounces during the cool-off.
    $this->from(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->post(route('shared.unlock', ['sharedTree' => $shared->slug]), ['token' => $shared->edit_token])
        ->assertSessionHasErrors('token');

    expect(session($shared->unlockSessionKey()))->toBeNull();
});

test('a legacy share cannot be unlocked - there is no token to match', function () {
    $shared = makeLegacyBuild();

    // Any guess must 404, so a legacy row can never be edited into.
    $this->post(route('shared.unlock', ['sharedTree' => $shared->slug]), ['token' => ''])
        ->assertNotFound();
});

/*
 * Updating - only through the unlocked session.
 */

test('an edit is saved once the session is unlocked', function () {
    $shared = makeSharedTree();

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->put(route('shared.update', ['sharedTree' => $shared->slug]), shareableBuild(['allocated' => [4, 16]]))
        ->assertRedirect(route('shared.edit', ['sharedTree' => $shared->slug]));

    expect($shared->fresh()->build->allocation->allocated)->toBe([4, 16]);
});

test('an edit without an unlocked session is forbidden even with the token in the body', function () {
    $shared = makeSharedTree();

    // The token has no business in an update payload - authorization rides only
    // on the unlocked session, so a leaked token pasted into a raw PUT does nothing.
    $this->put(
        route('shared.update', ['sharedTree' => $shared->slug]),
        shareableBuild(['allocated' => [4, 16]]) + ['token' => $shared->edit_token],
    )->assertForbidden();

    expect($shared->fresh()->build->allocation->allocated)->toBe([4, 16, 30]);
});

test('a stale unlock cannot save an edit after the token rotated', function () {
    $shared = makeSharedTree();

    $this->withSession([$shared->unlockSessionKey() => 'stale-token'])
        ->put(route('shared.update', ['sharedTree' => $shared->slug]), shareableBuild(['allocated' => [4, 16]]))
        ->assertForbidden();
});

test('an unlocked but invalid edit fails validation without saving', function () {
    $shared = makeSharedTree();

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->putJson(route('shared.update', ['sharedTree' => $shared->slug]), shareableBuild(['allocated' => [999999999]]))
        ->assertInvalid(['allocated']);

    expect($shared->fresh()->build->allocation->allocated)->toBe([4, 16, 30]);
});

test('an edit refreshes the cached build document', function () {
    $shared = makeSharedTree();

    // Prime the forever-cache with the original document.
    $this->get(route('shared.json', ['slug' => $shared->slug]))
        ->assertOk()
        ->assertJsonPath('passives.pointsAllocated', 3);

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->put(route('shared.update', ['sharedTree' => $shared->slug]), shareableBuild(['allocated' => [4, 16]]));

    // The stale entry was dropped on update: the document reflects the edit.
    $this->get(route('shared.json', ['slug' => $shared->slug]))
        ->assertOk()
        ->assertJsonPath('passives.pointsAllocated', 2);
});

/*
 * Deleting - double-gated by the unlocked session AND the re-typed token.
 */

test('deleting a build verifies the re-typed token and removes it for good', function () {
    $shared = makeSharedTree();

    // Prime the document cache, so the delete provably clears it too.
    $this->get(route('shared.json', ['slug' => $shared->slug]))->assertOk();

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->delete(route('shared.destroy', ['sharedTree' => $shared->slug]), ['token' => $shared->edit_token])
        ->assertRedirect(route('tree'));

    expect(SharedTree::count())->toBe(0)
        // The unlock is gone with the build - nothing secret lingers in the session.
        ->and(session($shared->unlockSessionKey()))->toBeNull();

    // The public page and the document are gone with it - nothing serves from cache.
    $this->get(route('shared.show', ['sharedTree' => $shared->slug]))->assertNotFound();
    $this->get(route('shared.json', ['slug' => $shared->slug]))->assertNotFound();
});

test('deleting without an unlocked session is forbidden even with the right token', function () {
    $shared = makeSharedTree();

    // The public slug plus a stolen token alone must not destroy anything: the
    // delete form only exists inside the unlocked editor.
    $this->delete(route('shared.destroy', ['sharedTree' => $shared->slug]), ['token' => $shared->edit_token])
        ->assertForbidden();

    expect(SharedTree::count())->toBe(1);
});

test('deleting with a wrong token keeps the build and never flashes the secret', function () {
    $shared = makeSharedTree();

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->from(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->delete(route('shared.destroy', ['sharedTree' => $shared->slug]), ['token' => 'wrong'])
        ->assertRedirect(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->assertSessionHasErrors('token');

    expect(SharedTree::count())->toBe(1);
});

test('a missing token never lands in the old-input session flash', function () {
    $shared = makeSharedTree();

    // A validation failure flashes old input for the redirect back - the token field
    // is excluded, so the secret is never persisted in the session flash.
    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->from(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->delete(route('shared.destroy', ['sharedTree' => $shared->slug]), [])
        ->assertSessionHasErrors('token')
        ->assertSessionMissing('_old_input.token');

    expect(SharedTree::count())->toBe(1);
});

test('deleting hard-locks after three wrong tokens', function () {
    $shared = makeSharedTree();

    foreach (range(1, 3) as $attempt) {
        $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
            ->from(route('shared.edit', ['sharedTree' => $shared->slug]))
            ->delete(route('shared.destroy', ['sharedTree' => $shared->slug]), ['token' => 'wrong'])
            ->assertSessionHasErrors('token');
    }

    // Even the right token bounces during the cool-off.
    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->from(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->delete(route('shared.destroy', ['sharedTree' => $shared->slug]), ['token' => $shared->edit_token])
        ->assertSessionHasErrors('token');

    expect(SharedTree::count())->toBe(1);
});

/*
 * Seeding the /tree planner from a shared build.
 */

test('the planner opens seeded from a shared build via ?from', function () {
    $shared = makeSharedTree(['slug' => 'seedme12345A']);

    $this->get(route('tree', ['from' => $shared->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree')
            ->where('mode', 'create')
            ->where('initialBuild.className', 'Witch')
            ->where('initialBuild.allocated', [4, 16, 30])
            // A snapshot seed is not an edit session: no token comes with it.
            ->where('editToken', null)
        )
        ->assertDontSee($shared->edit_token);
});

test('the planner opens empty without a from slug', function () {
    $this->get(route('tree'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree')
            ->where('mode', 'create')
            ->where('initialBuild', null)
        );
});

test('an unknown from slug opens the planner empty', function () {
    $this->get(route('tree', ['from' => 'nope']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree')
            ->where('initialBuild', null)
        );
});

test('a from slug of a tree from an older game era opens it for conversion on its own snapshot', function () {
    fakeGameDataRoot();
    $shared = makeSharedTree(['slug' => 'oldEraSeed01', 'game_patch' => olderEraPatch()]);
    fakeTreeSnapshot('4.4.3.1');

    $this->get(route('tree', ['from' => $shared->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree')
            ->where('mode', 'create')
            ->where('initialBuild.className', 'Witch')
            ->where('conversion', [
                'slug' => 'oldEraSeed01',
                'gameEra' => '0.4',
                'eraName' => null,
                'treePatch' => '4.4.3.1',
                'treeVersion' => app(TreeSnapshots::class)->version('4.4.3.1'),
            ])
        );
});

test('a jewel the live data no longer allows is converted as text', function () {
    fakeGameDataRoot();
    $shared = makeSharedTree(['slug' => 'oldEraSeed02', 'game_patch' => olderEraPatch(), 'build' => shareableBuild(['jewels' => [
        4 => ['name' => 'Old Jewel', 'mods' => ['A line'], 'item' => ['rarity' => 'magic', 'base' => ['type' => 'base', 'id' => 'Gone Base']]],
    ]])]);
    fakeTreeSnapshot('4.4.3.1');

    $this->get(route('tree', ['from' => $shared->slug]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('initialBuild.jewels.4.name', 'Old Jewel')
        ->missing('initialBuild.jewels.4.item')
    );
});

test('a from slug of a tree from an older game era with no snapshot opens the planner empty', function () {
    // Its nodes belong to a tree that is no longer on disk, so nothing can map them.
    fakeGameDataRoot();
    $shared = makeSharedTree(['slug' => 'oldEraSeed01', 'game_patch' => olderEraPatch()]);

    $this->get(route('tree', ['from' => $shared->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree')
            ->where('initialBuild', null)
            ->where('conversion', null)
        );
});

/*
 * Game eras - a tree stores the live patch it was last saved on, its era is derived
 * from that patch, and one from another era is read-only and never drawn or
 * summarised over the live era's tree.
 */

test('saving a tree stamps it with the live patch read on the server', function () {
    $livePatch = app(GameEra::class)->livePatch();

    $this->post(route('shared.store'), shareableBuild(['gamePatch' => $livePatch]))->assertRedirect();

    expect(SharedTree::sole()->game_patch)->toBe($livePatch);
});

test('an edit re-stamps the tree with the live patch, never one the client sent', function () {
    $shared = makeSharedTree(['game_patch' => sameEraPatch()]);

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->put(route('shared.update', ['sharedTree' => $shared->slug]), shareableBuild(['allocated' => [4, 16], 'gamePatch' => sameEraPatch()]))
        ->assertRedirect();

    expect($shared->fresh()->game_patch)->toBe(app(GameEra::class)->livePatch());
});

test('a save from an editor loaded on an older game era is rejected without saving', function () {
    $this->post(route('shared.store'), shareableBuild(['gamePatch' => olderEraPatch()]))
        ->assertSessionHasErrors('gamePatch');

    expect(SharedTree::count())->toBe(0);
});

test('a tree from an older game era is drawn read-only on the snapshot of the tree it was made on', function () {
    fakeGameDataRoot();
    $shared = makeSharedTree(['game_patch' => olderEraPatch()]);
    fakeTreeSnapshot('4.4.0.2');

    $this->get(route('shared.show', $shared))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('tree/shared')
            ->where('slug', $shared->slug)
            ->where('build.className', 'Witch')
            ->where('archive', [
                'gameEra' => '0.4',
                'eraName' => null,
                'gamePatch' => '4.4.3.1',
                'treePatch' => '4.4.0.2',
                'treeVersion' => app(TreeSnapshots::class)->version('4.4.0.2'),
            ])
            ->where('meta.title', 'Witch passive tree (PoE2 0.4)')
            ->missing('meta.alternateJson')
            ->missing('summary')
        );
});

test('a tree from an older game era with no snapshot renders the archived stand-in and an archived json document', function () {
    fakeGameDataRoot();
    $shared = makeSharedTree(['game_patch' => olderEraPatch()]);

    $this->get(route('shared.show', $shared))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('archived-build')
            ->where('kind', 'tree')
            ->where('className', 'Witch')
            ->where('gameEra', '0.4')
            ->missing('build')
        );

    $this->get(route('shared.json', ['slug' => $shared->slug]))
        ->assertOk()
        ->assertExactJson([
            'schemaVersion' => 1,
            'game' => 'poe2',
            'gameEra' => '0.4',
            'gamePatch' => '4.4.3.1',
            'archived' => true,
            'class' => 'Witch',
        ]);
});

test('a tree whose patch belongs to no game era shows an error page and json instead', function () {
    fakeGameDataRoot();
    $shared = makeSharedTree(['game_patch' => '9.9.0.1']);

    $this->get(route('shared.show', $shared))
        ->assertStatus(500)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('archived-build')
            ->where('gameEra', null)
            ->where('gamePatch', '9.9.0.1')
        );

    $this->get(route('shared.json', ['slug' => $shared->slug]))
        ->assertStatus(500)
        ->assertJson(['gameEra' => null, 'gamePatch' => '9.9.0.1']);
});

test('a tree from an older game era has no editor, even for an unlocked session', function () {
    $shared = makeSharedTree(['game_patch' => olderEraPatch()]);

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->get(route('shared.edit', ['sharedTree' => $shared->slug]))
        ->assertRedirect(route('shared.show', ['sharedTree' => $shared->slug]));

    $this->post(route('shared.unlock', ['sharedTree' => $shared->slug]), ['token' => $shared->edit_token])
        ->assertNotFound();
});

test('an editor left open across a swap to a new era cannot save, and is told to reload', function () {
    $shared = makeSharedTree(['game_patch' => olderEraPatch()]);

    $this->withSession([$shared->unlockSessionKey() => $shared->edit_token])
        ->put(route('shared.update', ['sharedTree' => $shared->slug]), shareableBuild(['allocated' => [4, 16]]))
        ->assertSessionHasErrors(['gamePatch' => LiveGameEra::MESSAGE]);

    expect($shared->fresh()->build->allocation->allocated)->toBe([4, 16, 30]);
});

test('a tree keeps its quest rewards and names them to readers', function () {
    $this->post(route('shared.store'), shareableBuild(['questRewards' => [34570, 59392]]))->assertSessionHasNoErrors();
    $shared = SharedTree::sole();

    expect($shared->build->questRewards)->toBe([34570, 59392]);
    $this->getJson(route('shared.json', $shared->slug))->assertJsonPath('passives.questRewards', [
        ['id' => 34570, 'name' => 'Head of the Winter Wolf'],
        ['id' => 59392, 'name' => 'Kabala Clan Relic'],
    ])->assertJsonPath('passives.pointsAllocated', 3);
    $this->get(route('shared.markdown', $shared->slug))->assertSee('Head of the Winter Wolf: +10% to Cold Resistance');
});

test('a tree of quest rewards alone can be saved, an empty one or one with an unknown reward cannot', function () {
    $this->post(route('shared.store'), shareableBuild(['allocated' => [], 'questRewards' => [34570]]))->assertSessionHasNoErrors();
    $this->post(route('shared.store'), shareableBuild(['allocated' => [], 'questRewards' => []]))->assertSessionHasErrors('allocated');
    $this->post(route('shared.store'), shareableBuild(['questRewards' => [4]]))->assertSessionHasErrors('questRewards');
});

test('a tree saved before quest rewards opens without any', function () {
    $shared = makeSharedTree();

    $this->get(route('shared.show', $shared))->assertInertia(fn (AssertableInertia $page) => $page->where('build.questRewards', []));
});
