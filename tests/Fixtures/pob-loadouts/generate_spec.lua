-- Writes cases.json: exports made by Path of Building itself, each with the loadouts its own
-- GetLoadouts reads back from it. See README.md for how to run it.
local dkjson = require "dkjson"
local export = LoadModule("Modules/BuildExportPoE2")
local t_insert = table.insert

-- trees, items, skills, configs: titles, `false` for a set without one. active: tree, item set, skill set.
local cases = {
	{ name = "one of each", trees = { false }, items = { false }, skills = { false } },
	{ name = "same titles", trees = { "Act 1", "Act 2", "Mapping" }, items = { "Act 1", "Act 2", "Mapping" }, skills = { "Act 1", "Act 2", "Mapping" }, configs = { "Act 1", "Act 2", "Mapping" }, active = { 3, 3, 3 } },
	{ name = "same titles, sets in another order", trees = { "A", "B", "C" }, items = { "C", "A", "B" }, skills = { "B", "C", "A" }, active = { 1, 2, 3 } },
	{ name = "one item and one skill set for all trees", trees = { "A", "B", "C" }, items = { "Gear" }, skills = { "Gems" } },
	{ name = "one item set, a skill set each", trees = { "A", "B" }, items = { false }, skills = { "A", "B" } },
	{ name = "an identifier each", trees = { "Early {1}", "Late {2}" }, items = { "Cheap {1}", "Good {2}" }, skills = { "Few {1}", "All {2}" } },
	{ name = "sets of more identifiers", trees = { "Early {1}", "Mid {2}", "Late {3}" }, items = { "Cheap {1,2}", "Good {3}" }, skills = { "Few {1}", "All {2,3}" } },
	{ name = "a tree of more identifiers", trees = { "Tree {a,b}", "Other {c}" }, items = { "I {a}", "J {b,c}" }, skills = { "S {a,b}", "T {c}" } },
	{ name = "an identifier on more sets", trees = { "A {1}", "B {2}" }, items = { "Old {1}", "New {1}", "X {2}" }, skills = { "S {1}", "T {1,2}" } },
	{ name = "an identifier on more sets, the first titled as the tree", trees = { "A {1}", "B {2}" }, items = { "A {1}", "New {1}", "X {2}" }, skills = { "S {1,2}" } },
	{ name = "titles and identifiers mixed", trees = { "Linked {1}", "Plain", "Also {2}", "Last" }, items = { "Plain", "Gear {1,2}", "Last" }, skills = { "Last", "Plain", "Gems {1,2}" } },
	{ name = "a title is not an identifier", trees = { "A", "A {1}" }, items = { "A", "B {1}" }, skills = { "A", "C {1}" } },
	{ name = "titles differing in case and spaces", trees = { "Map", "map", "Map " }, items = { "Map", "map" }, skills = { false } },
	{ name = "braces that hold no identifier", trees = { "A {x y}", "B {}" }, items = { "A {x y}", "B {}" }, skills = { false } },
	{ name = "an identifier without a name", trees = { "{1}", "{2} Later" }, items = { "{1}", "{2}" }, skills = { false } },
	{ name = "untitled sets beside titled", trees = { false, "Named" }, items = { false, "Named" }, skills = { "Named", false }, active = { 1, 1, 2 } },
	{ name = "colours and markup in titles", trees = { "^2Green", "^xFF0000Red & <b>\"x\"" }, items = { "^2Green", "^xFF0000Red & <b>\"x\"" }, skills = { false } },
	{ name = "trees and sets without a pair", trees = { "Paired", "No items", "No skills" }, items = { "Paired", "No skills", "Spare" }, skills = { "Paired", "No items" } },
	-- Where the import differs on purpose.
	{ name = "differs: the active tree without a pair", trees = { "Alone", "Paired" }, items = { "X", "Paired" }, skills = { false }, active = { 1, 1, 1 } },
	{ name = "differs: no config set belongs", trees = { "A", "B" }, items = { "A", "B" }, skills = { "A", "B" }, configs = { "A", "C" } },
	{ name = "differs: trees of one title", trees = { "A", "A" }, items = { false }, skills = { false } },
	{ name = "differs: an old league's tree", trees = { "Now", "Old" }, items = { "Now", "Old" }, skills = { false }, versions = { [2] = "0_5" } },
}

local function orNil(title) return title or nil end

-- Tree n takes the first passive n steps from the start, so that no two trees are alike.
local function tree(n, title, version)
	local spec = new("PassiveSpec"):PassiveSpec(build, version or latestTreeVersion)
	spec.title = orNil(title)
	spec:SelectClass(spec.tree.classNameMap["Witch"])
	spec:BuildAllDependsAndPaths()
	local ids = {}
	for id, node in pairs(spec.nodes) do
		if node.path and #node.path == n and not node.ascendancyName then t_insert(ids, id) end
	end
	table.sort(ids)
	spec:AllocNode(spec.nodes[ids[1]])
	return spec
end

local function make(case)
	newBuild()
	local itemsTab, skillsTab, configTab, treeTab = build.itemsTab, build.skillsTab, build.configTab, build.treeTab
	wipeTable(itemsTab.itemSets) wipeTable(itemsTab.itemSetOrderList)
	wipeTable(skillsTab.skillSets) wipeTable(skillsTab.skillSetOrderList)
	wipeTable(configTab.configSets) wipeTable(configTab.configSetOrderList)
	wipeTable(treeTab.specList)

	for n, title in ipairs(case.trees) do
		t_insert(treeTab.specList, tree(n, title, case.versions and case.versions[n]))
	end
	for n, title in ipairs(case.items) do
		local item = new("Item"):Item("Rarity: RARE\nRing " .. n .. "\nIron Ring\nImplicits: 0\n+15 to Strength")
		itemsTab:AddItem(item, true)
		itemsTab:CreateItemSet(n, orNil(title))["Ring 1"].selItemId = item.id
		t_insert(itemsTab.itemSetOrderList, n)
	end
	for n, title in ipairs(case.skills) do
		local set = skillsTab:CreateSkillSet(n, orNil(title))
		t_insert(skillsTab.skillSetOrderList, n)
		skillsTab:SetActiveSkillSet(n, true)
		skillsTab:PasteSocketGroup("Label: Skills " .. n .. "\nSpark 1/0  1\n")
	end
	for n, title in ipairs(case.configs or { false }) do
		configTab:CreateConfigSet(n, orNil(title))
		t_insert(configTab.configSetOrderList, n)
	end

	local active = case.active or { 1, 1, 1 }
	configTab:SetActiveConfigSet(1, true, true)
	treeTab:SetActiveSpec(active[1], true)
	itemsTab:SetActiveItemSet(active[2], true)
	skillsTab:SetActiveSkillSet(active[3], true)

	return build:SaveDB("code")
end

describe("loadout fixtures", function()
	it("are written", function()
		local out = {}
		for _, case in ipairs(cases) do
			local xml = make(case)
			-- Read back from the export, as another user's Path of Building would.
			loadBuildFromXML(xml, case.name)
			local loadouts = {}
			for _, loadout in ipairs(export.GetLoadouts(build)) do
				local spec, skillSet, itemSet = export.ResolveSelection(build, loadout)
				local ring = build.itemsTab.items[itemSet["Ring 1"].selItemId]
				local nodes = {}
				for id in pairs(spec.allocNodes) do t_insert(nodes, id) end
				table.sort(nodes)
				t_insert(loadouts, {
					name = loadout.name,
					tree = loadout.specIndex,
					itemSet = loadout.itemSetId,
					skillSet = loadout.skillSetId,
					passives = nodes,
					ring = ring.title,
					skills = skillSet.socketGroupList[1].label,
				})
			end
			t_insert(out, { name = case.name, xml = xml, loadouts = setmetatable(loadouts, { __jsontype = "array" }) })
		end
		print("@@CASES " .. dkjson.encode(out, { keyorder = { "name", "xml", "loadouts", "tree", "itemSet", "skillSet", "passives", "ring", "skills" } }))
	end)
end)
