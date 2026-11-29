<?php

namespace App\Http\Controllers\Concerns;

/**
 * Shared weekly-plan presentation helpers: period metadata and grouping
 * items into period buckets with an "unassigned" tail group.
 */
trait GroupsPlanItems
{
    /**
     * @return array<int, array{key: ?string, label: string, icon: string, color: string, items: \Illuminate\Support\Collection}>
     */
    protected function groupItemsByPeriod($dayItems): array
    {
        $meta = $this->planPeriodMeta();
        $byPeriod = $dayItems->groupBy(fn ($item) => $item->period ?: '__none');
        $groups = [];

        foreach ($this->planPeriodOrder() as $key) {
            if ($key === '__none' || ! $byPeriod->has($key)) {
                continue;
            }
            $groups[] = [
                'key' => $key,
                'label' => $meta[$key]['label'],
                'icon' => $meta[$key]['icon'],
                'color' => $meta[$key]['color'],
                'items' => $byPeriod->get($key)->values(),
            ];
        }

        if ($byPeriod->has('__none')) {
            $groups[] = [
                'key' => null,
                'label' => $meta['__none']['label'],
                'icon' => $meta['__none']['icon'],
                'color' => $meta['__none']['color'],
                'items' => $byPeriod->get('__none')->values(),
            ];
        }

        return $groups;
    }

    protected function planPeriodMeta(): array
    {
        $meta = collect(config('routines.periods', []))
            ->mapWithKeys(fn ($p, $k) => [$k => [
                'label' => __($p['label'] ?? $k),
                'icon' => $p['icon'] ?? 'bi-clock',
                'color' => $p['color'] ?? '#64748b',
            ]])->all();
        $meta['__none'] = ['label' => __('Anytime'), 'icon' => 'bi-inbox', 'color' => '#64748b'];

        return $meta;
    }

    protected function planPeriodOrder(): array
    {
        return array_values(array_merge(array_keys(config('routines.periods', [])), ['__none']));
    }
}
