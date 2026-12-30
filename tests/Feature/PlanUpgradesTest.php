<?php

use App\Support\Planner\PlanSchema;

beforeEach(fn () => fakeGameData());

test('normalize gives a v5 plan no character level', function () {
    $data = PlanSchema::normalize(['sections' => [PlanSchema::SINGLE_KEY => ['gems' => ['groups' => [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'SkillGemArc']]]]]]]], 5);

    expect($data['sections'][PlanSchema::SINGLE_KEY]['gems'])
        ->characterLevel->toBeNull()
        ->groups->toHaveCount(1);
});
