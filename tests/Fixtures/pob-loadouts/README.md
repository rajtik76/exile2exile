# Loadouts as Path of Building reads them

`cases.json` holds exports made by Path of Building itself and, for each, the loadouts its own
`GetLoadouts` (`src/Modules/BuildExportPoE2.lua`) reads back from the export. The import has to
find the same ones. Cases named "differs: ..." are where it does not on purpose.

Generated with Path of Building 2 `v0.28.0-5-gcce19dded`. To regenerate, in a checkout of
[PathOfBuilding-PoE2](https://github.com/PathOfBuildingCommunity/PathOfBuilding-PoE2), with
`FIXTURES` the path to this folder:

```sh
cp "$FIXTURES/generate_spec.lua" spec/System/TestExileFixtures_spec.lua
docker compose run --rm busted-tests busted --lua=luajit ../spec/System/TestExileFixtures_spec.lua \
  | python3 "$FIXTURES/collect.py"
```

`app-exports.json` holds five codes of real builds, their loadouts made by hand in the Path of
Building window and exported by its Generate button. `tests/Contract/PlannerImportTest.php`
imports and saves them.
