<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * An upgrade that changes the equipped items alone, each by itself.
 */
abstract class ItemUpgrade implements PlanUpgrade
{
    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    abstract protected function item(array $item): array;

    public function upgrade(array $data): array
    {
        $sections = is_array($data['sections'] ?? null) ? $data['sections'] : [];

        foreach ($sections as $sectionKey => $section) {
            foreach (is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [] as $slotKey => $item) {
                if (is_array($item)) {
                    $sections[$sectionKey]['items']['slots'][$slotKey] = $this->item($item);
                }
            }
        }

        $data['sections'] = $sections;

        return $data;
    }
}
